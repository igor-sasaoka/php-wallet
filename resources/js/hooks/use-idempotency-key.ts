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
                    // Store success message in sessionStorage
                    const successMessage = action === 'deposit'
                        ? 'Deposito realizado com sucesso.'
                        : 'Transferência realizada com sucesso.'
                    sessionStorage.setItem('successMessage', successMessage);
                    
                    // Clear key on successful response
                    clearKey(action);
                    onSuccess?.();
                    options.onSuccess?.(page);
                },
                onError: (errors) => {
                    // Look for the first error message in the errors object
                    let errorMessage = 'Algo deu errado. Verifique seu histórico de transações para mais detalhes.';
                    if (typeof errors === 'string') {
                        errorMessage = errors;
                    } else if (errors && typeof errors === 'object') {
                        const errorKeys = Object.keys(errors);
                        if (errorKeys.length > 0) {
                            errorMessage = errors[errorKeys[0]];
                        }
                    }
                    sessionStorage.setItem('errorMessage', errorMessage);
                    
                    // Clear key and redirect to main page on any error
                    clearKey(action);
                    router.visit('/wallet');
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

    // Check if it's a general error (like 'error' key in errors object)
    if (errors.error) return false;

    // If it has a message but no errors, it might be a network error
    return !errors.errors;
}