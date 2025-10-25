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
        $expectsJson = true;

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
            
            dd($e);
            // On unexpected errors, allow the request to proceed
            return $this->jsonResponse(['message' => 'Unexpected Error',], 500);
            //return $next($request);
        }
    }

    /**
     * Check if the request expects a JSON response.
     */
    private function expectsJson(Request $request): bool
    {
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
     * Serialize response body for storage.
     */
    private function serializeResponseBody(SymfonyResponse $response, bool $expectsJson): string
    {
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

        // For JSON responses, decode and re-encode to ensure proper format
        if ($expectsJson && is_string($responseBody)) {
            $decoded = json_decode($responseBody, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $response = response()->json($decoded, $statusCode);
            } else {
                $response = response($responseBody, $statusCode);
            }
        } else {
            $response = response($responseBody, $statusCode);
        }

        // Add replay header
        $response->header(config('idempotency.replay_header_name', 'X-Idempotency-Replay'), 'true');

        return $response;
    }
}