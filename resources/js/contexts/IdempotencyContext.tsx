import React, { createContext, useContext, useState, PropsWithChildren } from 'react';
import { generateIdempotencyKey } from '@/lib/idempotency';

interface IdempotencyContextValue {
    keys: Map<string, string>;
    generateKey: (action: string) => string;
    getKey: (action: string) => string | undefined;
    clearKey: (action: string) => void;
    clearAllKeys: () => void;
}

const IdempotencyContext = createContext<IdempotencyContextValue | undefined>(
    undefined
);

/**
 * Provider component for idempotency key management
 * Stores keys in React state (lost on page refresh, persists during navigation)
 */
export function IdempotencyProvider({ children }: PropsWithChildren) {
    const [keys, setKeys] = useState<Map<string, string>>(new Map());

    const generateKey = (action: string): string => {
        const newKey = generateIdempotencyKey();
        setKeys((prevKeys) => new Map(prevKeys).set(action, newKey));
        return newKey;
    };

    const getKey = (action: string): string | undefined => {
        return keys.get(action);
    };

    const clearKey = (action: string): void => {
        setKeys((prevKeys) => {
            const newKeys = new Map(prevKeys);
            newKeys.delete(action);
            return newKeys;
        });
    };

    const clearAllKeys = (): void => {
        setKeys(new Map());
    };

    const value: IdempotencyContextValue = {
        keys,
        generateKey,
        getKey,
        clearKey,
        clearAllKeys,
    };

    return (
        <IdempotencyContext.Provider value={value}>
            {children}
        </IdempotencyContext.Provider>
    );
}

/**
 * Hook to access idempotency context
 */
export function useIdempotency(): IdempotencyContextValue {
    const context = useContext(IdempotencyContext);
    if (!context) {
        throw new Error(
            'useIdempotency must be used within an IdempotencyProvider'
        );
    }
    return context;
}