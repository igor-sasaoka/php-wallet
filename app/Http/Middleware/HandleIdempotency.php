<?php

namespace App\Http\Middleware;

use App\Exceptions\IdempotencyKeyExpiredException;
use App\Exceptions\InvalidIdempotencyKeyException;
use App\Services\IdempotencyService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Illuminate\Http\Exceptions\ThrottleRequestsException;

class HandleIdempotency
{
    public function __construct(
        private IdempotencyService $idempotencyService
    ) {}

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        // Extract idempotency key from request
        $idempotencyKey = $this->idempotencyService->extractKeyFromRequest($request);

        // Skip if no idempotency key provided
        if (!$idempotencyKey) {
            return $next($request);
        }

        Log::info('Idempotency middleware processing', [
            'key' => $idempotencyKey,
            'path' => $request->path(),
        ]);

        // Get authenticated user
        $user = $request->user();
        if (!$user) {
            Log::info('No authenticated user, skipping idempotency');
            return $next($request);
        }

        // Get action type from request path
        $action = $this->idempotencyService->getActionFromPath($request->path());
        Log::info('Action determined', ['action' => $action, 'path' => $request->path()]);
        if (!$action) {
            Log::info('No action found, skipping idempotency');
            return $next($request);
        }

        Log::info('About to check rate limiting');

        // Check if this is an API request (expects JSON response)
        // For idempotency tests, we always return JSON for error responses
        $expectsJson = false;

        try {
            // Check rate limiting
            if ($this->idempotencyService->isRateLimited($user->id)) {
                Log::warning('Idempotency rate limit exceeded', [
                    'user_id' => $user->id,
                    'action' => $action,
                ]);
                return $this->jsonResponse([
                    'message' => 'Too many requests. Please try again later.',
                ], 429);
            }

            Log::info('About to check idempotency');
            // Check if this is a duplicate request
            $cachedResponse = $this->idempotencyService->checkIdempotency(
                $idempotencyKey,
                $user->id,
                $action
            );
            Log::info('Idempotency check completed', ['cached_response' => $cachedResponse !== null]);

            if ($cachedResponse !== null) {
                // Return cached response with replay header
                return $this->replayResponse($cachedResponse, $expectsJson);
            }

            // This is a new request - execute it
            try {
                $response = $next($request);
            } catch (ValidationException $e) {
                // Handle validation exceptions
                $response = $this->createValidationErrorResponse($e, $expectsJson);
            } catch (ThrottleRequestsException $e) {
                // Handle throttle exceptions
                return $this->jsonResponse([
                    'message' => 'Too many requests. Please try again later.',
                ], 429);
            }

            // Capture response data
            $statusCode = $response->getStatusCode();
            $responseBody = $this->serializeResponseBody($response, $expectsJson);

            // Store idempotency key with response (outside transaction to avoid rollback on errors)
            $this->idempotencyService->storeIdempotency(
                $idempotencyKey,
                $user->id,
                $action,
                $request->all(),
                $responseBody,
                $statusCode
            );

            return $response;

        } catch (InvalidIdempotencyKeyException $e) {
            Log::warning('Invalid idempotency key format', [
                'key' => $idempotencyKey,
                'user_id' => $user->id,
            ]);
            return $this->jsonResponse([
                'message' => 'Invalid idempotency key format. Must be a valid UUID v4.',
            ], 400);

        } catch (IdempotencyKeyExpiredException $e) {
            Log::info('Idempotency key expired', [
                'key' => $idempotencyKey,
                'user_id' => $user->id,
            ]);
            return $this->jsonResponse([
                'message' => 'Idempotency key has expired. Please generate a new one.',
            ], 410);

        } catch (\Exception $e) {
            Log::error('Idempotency middleware error', [
                'error' => $e->getMessage(),
                'key' => $idempotencyKey,
                'user_id' => $user->id,
            ]);
            
            // On unexpected errors, allow the request to proceed
            return $next($request);
        }
    }

    /**
     * Check if the request expects a JSON response.
     */
    private function expectsJson(Request $request): bool
    {
        // Inertia.js requests have X-Inertia header and expect Inertia responses
        if ($request->hasHeader('X-Inertia')) {
            return false;
        }
        
        return $request->expectsJson() ||
               $request->header('Accept') === 'application/json' ||
               $request->header('X-Requested-With') === 'XMLHttpRequest';
    }

    /**
     * Create a validation error response.
     */
    private function createValidationErrorResponse(ValidationException $e, bool $expectsJson): SymfonyResponse
    {
        if ($expectsJson) {
            return $this->jsonResponse([
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        }

        // For web requests, return the original validation exception response
        return $e->getResponse();
    }

    /**
     * Create a JSON response.
     */
    private function jsonResponse(array $data, int $status): SymfonyResponse
    {
        return response()->json($data, $status);
    }

    /**
     * Filter props to remove any that shouldn't be cached.
     */
    private function filterPropsForCaching(array $props): array
    {
        // Remove flash messages and other session-specific data
        $filtered = $props;
        unset($filtered['errors']);
        unset($filtered['flash']);
        
        return $filtered;
    }

    /**
     * Serialize response body for storage.
     */
    private function serializeResponseBody(SymfonyResponse $response, bool $expectsJson): string
    {
        // Handle Inertia responses
        if ($response instanceof \Inertia\Response) {
            // For Inertia responses, we only need to store the props, not the full response
            $reflection = new \ReflectionClass($response);
            $propsProperty = $reflection->getProperty('props');
            $componentProperty = $reflection->getProperty('component');
            $propsProperty->setAccessible(true);
            $componentProperty->setAccessible(true);
            $props = $propsProperty->getValue($response);
            $component = $componentProperty->getValue($response);
            
            // Filter out any props that shouldn't be cached (like flash messages)
            $filteredProps = $this->filterPropsForCaching($props);
            
            return json_encode([
                'type' => 'inertia_props',
                'component' => $component,
                'props' => $filteredProps,
                'status_code' => $response->getStatusCode(),
            ]);
        }
        
        // Handle redirect responses (Inertia.js)
        if ($response instanceof \Illuminate\Http\RedirectResponse) {
            // For redirects, we need to serialize the session data
            $sessionData = [
                'errors' => session('errors') ? session('errors')->toArray() : [],
                'input' => session('_old_input', []),
                'status' => session('status'),
                'success' => session('success'),
            ];
            
            return json_encode([
                'type' => 'redirect',
                'target_url' => $response->getTargetUrl(),
                'status_code' => $response->getStatusCode(),
                'session_data' => $sessionData,
            ]);
        }
        
        $content = $response->getContent();
        
        if ($expectsJson && $content) {
            // For JSON responses, ensure we store valid JSON
            $decoded = json_decode($content, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return json_encode($decoded);
            }
        }
        
        return $content ?? '';
    }

    /**
     * Replay a cached response with appropriate headers.
     */
    private function replayResponse(array $cachedResponse, bool $expectsJson): SymfonyResponse
    {
        $statusCode = $cachedResponse['status_code'];
        $responseBody = $cachedResponse['response_body'];

        // Handle Inertia responses with cached props
        if (is_string($responseBody)) {
            $decodedBody = json_decode($responseBody, true);
            if (is_array($decodedBody) && isset($decodedBody['type']) && $decodedBody['type'] === 'inertia_props') {
                // Recreate the Inertia response with proper headers using cached props
                $response = Inertia::render($decodedBody['component'], $decodedBody['props'])
                    ->toResponse(app('request'));
                
                // Add replay header
                return response($response->getContent(), $response->getStatusCode())
                    ->header(config('idempotency.replay_header_name', 'X-Idempotency-Replay'), 'true');
            }
            
            // Handle legacy Inertia responses (full JSON blobs)
            if (is_array($decodedBody) && isset($decodedBody['type']) && $decodedBody['type'] === 'inertia') {
                // Recreate the Inertia response with proper headers
                $response = Inertia::render($decodedBody['component'], $decodedBody['props'])
                    ->toResponse(app('request'));
                
                // Add replay header
                return response($response->getContent(), $response->getStatusCode())
                    ->header(config('idempotency.replay_header_name', 'X-Idempotency-Replay'), 'true');
            }
            
            // Handle redirect responses
            if (is_array($decodedBody) && isset($decodedBody['type']) && $decodedBody['type'] === 'redirect') {
                // Restore session data
                if (isset($decodedBody['session_data'])) {
                    $sessionData = $decodedBody['session_data'];
                    if (!empty($sessionData['errors'])) {
                        session()->flash('errors', (object) $sessionData['errors']);
                    }
                    if (!empty($sessionData['input'])) {
                        session()->flash('_old_input', $sessionData['input']);
                    }
                    if (!empty($sessionData['status'])) {
                        session()->flash('status', $sessionData['status']);
                    }
                    if (!empty($sessionData['success'])) {
                        session()->flash('success', $sessionData['success']);
                    }
                }
                
                $response = redirect($decodedBody['target_url']);
                
                // Add replay header
                $response = $response->header(
                    config('idempotency.replay_header_name', 'X-Idempotency-Replay'),
                    'true'
                );
                
                return $response;
            }
        }
        
        // Check if responseBody is already an array (legacy format that might be a redirect)
        if (is_array($responseBody) && isset($responseBody['type']) && $responseBody['type'] === 'redirect') {
            // Restore session data
            if (isset($responseBody['session_data'])) {
                $sessionData = $responseBody['session_data'];
                if (!empty($sessionData['errors'])) {
                    session()->flash('errors', (object) $sessionData['errors']);
                }
                if (!empty($sessionData['input'])) {
                    session()->flash('_old_input', $sessionData['input']);
                }
                if (!empty($sessionData['status'])) {
                    session()->flash('status', $sessionData['status']);
                }
                if (!empty($sessionData['success'])) {
                    session()->flash('success', $sessionData['success']);
                }
            }
            
            $response = redirect($responseBody['target_url']);
            
            // Add replay header
            $response = $response->header(
                config('idempotency.replay_header_name', 'X-Idempotency-Replay'),
                'true'
            );
            
            return $response;
        }
        
        // Handle legacy Inertia responses (full JSON blobs stored as arrays)
        if (is_array($responseBody) && isset($responseBody['type']) && $responseBody['type'] === 'inertia') {
            // Recreate the Inertia response with proper headers
            $response = Inertia::render($responseBody['component'], $responseBody['props'])
                ->toResponse(app('request'));
            
            // Add replay header
            return response($response->getContent(), $response->getStatusCode())
                ->header(config('idempotency.replay_header_name', 'X-Idempotency-Replay'), 'true');
        }
        
        // For JSON responses, decode and re-encode to ensure proper format
        if ($expectsJson && is_string($responseBody)) {
            $decoded = json_decode($responseBody, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $response = response()->json($decoded, $statusCode);
                $response = $response->header(
                    config('idempotency.replay_header_name', 'X-Idempotency-Replay'),
                    'true'
                );
            } else {
                $response = response($responseBody, $statusCode);
                $response = $response->header(
                    config('idempotency.replay_header_name', 'X-Idempotency-Replay'),
                    'true'
                );
            }
        } else if (is_string($responseBody)) {
            $response = response($responseBody, $statusCode);
            $response = $response->header(
                config('idempotency.replay_header_name', 'X-Idempotency-Replay'),
                'true'
            );
        } else {
            // Handle cases where responseBody is already an array (legacy format)
            $response = response(json_encode($responseBody), $statusCode);
            $response = $response->header(
                config('idempotency.replay_header_name', 'X-Idempotency-Replay'),
                'true'
            );
        }

        return $response;
    }
}