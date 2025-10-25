import { useIdempotency } from '@/contexts/IdempotencyContext';
import { router } from '@inertiajs/react';
import { useCallback } from 'react';

interface UseIdempotencyOptions {
    action: 'deposit' | 'transfer';
    onSuccess?: () => void;
    onError?: (errors: any) => void;
}

/**
 * Hook for managing idempotent requests with automatic header injection
 * Handles key generation, storage, and cleanup
 */
export function useIdempotencyKey(options: UseIdempotencyOptions) {
    const { action, onSuccess, onError } = options;
    const { generateKey, getKey, clearKey } = useIdempotency();

    // Get or create idempotency key for this action
    const idempotencyKey = getKey(action) || generateKey(action);

    /**
     * Wrapper for Inertia.post that injects idempotency header
     */
    const post = useCallback(
        (url: string, data: any = {}, options: any = {}) => {
            return router.post(url, data, {
                ...options,
                headers: {
                    ...options.headers,
                    'Idempotency-Key': idempotencyKey,
                },
                onSuccess: (page) => {
                    // Clear key on successful response
                    clearKey(action);
                    onSuccess?.();
                    options.onSuccess?.(page);
                },
                onError: (errors) => {
                    // Keep key for retry on network errors
                    // Clear key on validation/business logic errors
                    if (!isNetworkError(errors)) {
                        clearKey(action);
                    }
                    onError?.(errors);
                    options.onError?.(errors);
                },
            });
        },
        [idempotencyKey, action, clearKey, onSuccess, onError]
    );

    return {
        post,
        idempotencyKey,
        clearKey: () => clearKey(action),
    };
}

/**
 * Determine if an error is a network error (retriable)
 */
function isNetworkError(errors: any): boolean {
    // Network errors typically don't have a response structure
    // or have specific error indicators
    if (!errors) return true;

    // If it's a string, it's likely a network error
    if (typeof errors === 'string') return true;

    // If it has validation errors, it's not a network error
    if (errors.errors) return false;

    // If it has a message but no errors, it might be a network error
    return !errors.errors;
}