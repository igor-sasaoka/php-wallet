/**
 * Idempotency utilities for client-side UUID v4 generation
 * and idempotency key management
 */

/**
 * Generate a cryptographically secure UUID v4
 * Uses crypto.randomUUID() when available, falls back to crypto.getRandomValues()
 *
 * @returns {string} A valid UUID v4 string
 */
export function generateIdempotencyKey(): string {
    // Use native crypto.randomUUID() if available (modern browsers)
    if (typeof crypto !== 'undefined' && crypto.randomUUID) {
        return crypto.randomUUID();
    }

    // Fallback for older browsers using crypto.getRandomValues()
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const randomByte = crypto.getRandomValues(new Uint8Array(1))[0];
        const r = (randomByte % 16) | 0;
        const v = c === 'x' ? r : (r & 0x3) | 0x8;
        return v.toString(16);
    });
}

/**
 * Validate UUID v4 format
 *
 * @param {string} key - The UUID to validate
 * @returns {boolean} True if valid UUID v4 format
 */
export function isValidUuidV4(key: string): boolean {
    const pattern =
        /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
    return pattern.test(key);
}

/**
 * Check if a response indicates it was replayed from cache
 *
 * @param {Response} response - The HTTP response object
 * @returns {boolean} True if response has X-Idempotency-Replay header
 */
export function isIdempotencyReplay(response: Response): boolean {
    return response.headers.get('X-Idempotency-Replay') === 'true';
}

/**
 * Extract idempotency key from response headers
 *
 * @param {Response} response - The HTTP response object
 * @returns {string | null} The idempotency key if present
 */
export function getIdempotencyKeyFromResponse(response: Response): string | null {
    return response.headers.get('Idempotency-Key');
}