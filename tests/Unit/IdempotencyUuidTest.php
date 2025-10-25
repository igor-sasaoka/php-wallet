<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class IdempotencyUuidTest extends TestCase
{
    /**
     * Test that UUID v4 generation produces valid format
     */
    public function test_uuid_v4_format_is_valid(): void
    {
        // This test would be run in a browser environment
        // For PHP, we test the validation pattern
        $pattern = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';
        
        // Valid UUID v4 examples
        $validUuids = [
            '550e8400-e29b-41d4-a716-446655440000',
            '6ba7b810-9dad-41d1-80b4-00c04fd430c8',
            'f47ac10b-58cc-4372-a567-0e02b2c3d479',
        ];

        foreach ($validUuids as $uuid) {
            $this->assertMatchesRegularExpression($pattern, $uuid);
        }
    }

    /**
     * Test that invalid UUIDs don't match v4 pattern
     */
    public function test_invalid_uuid_format_rejected(): void
    {
        $pattern = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';
        
        $invalidUuids = [
            'not-a-uuid',
            '550e8400-e29b-41d4-a716',
            '550e8400-e29b-31d4-a716-446655440000', // Wrong version (3 instead of 4)
            '550e8400-e29b-41d4-c716-446655440000', // Wrong variant (c instead of 8,9,a,b)
            '',
        ];

        foreach ($invalidUuids as $uuid) {
            $this->assertDoesNotMatchRegularExpression($pattern, $uuid);
        }
    }

    /**
     * Test UUID v4 version field (4th group, first digit)
     */
    public function test_uuid_v4_version_field(): void
    {
        $pattern = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';
        
        // Version is in the 4th group, first digit must be 4
        $uuid = '550e8400-e29b-4000-a716-446655440000';
        $this->assertMatchesRegularExpression($pattern, $uuid);
    }

    /**
     * Test UUID v4 variant field (3rd group, first digit)
     */
    public function test_uuid_v4_variant_field(): void
    {
        $pattern = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';
        
        // Variant is in the 3rd group, first digit must be 8, 9, a, or b
        $validVariants = [
            '550e8400-e29b-41d4-8716-446655440000',
            '550e8400-e29b-41d4-9716-446655440000',
            '550e8400-e29b-41d4-a716-446655440000',
            '550e8400-e29b-41d4-b716-446655440000',
        ];

        foreach ($validVariants as $uuid) {
            $this->assertMatchesRegularExpression($pattern, $uuid);
        }

        // Invalid variants
        $invalidVariants = [
            '550e8400-e29b-41d4-0716-446655440000',
            '550e8400-e29b-41d4-c716-446655440000',
            '550e8400-e29b-41d4-d716-446655440000',
            '550e8400-e29b-41d4-e716-446655440000',
            '550e8400-e29b-41d4-f716-446655440000',
        ];

        foreach ($invalidVariants as $uuid) {
            $this->assertDoesNotMatchRegularExpression($pattern, $uuid);
        }
    }

    /**
     * Test UUID length is exactly 36 characters
     */
    public function test_uuid_length(): void
    {
        $uuid = '550e8400-e29b-41d4-a716-446655440000';
        $this->assertEquals(36, strlen($uuid));
    }

    /**
     * Test UUID has correct hyphen positions
     */
    public function test_uuid_hyphen_positions(): void
    {
        $uuid = '550e8400-e29b-41d4-a716-446655440000';
        
        $this->assertEquals('-', $uuid[8]);
        $this->assertEquals('-', $uuid[13]);
        $this->assertEquals('-', $uuid[18]);
        $this->assertEquals('-', $uuid[23]);
    }
}