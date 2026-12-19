<?php

namespace App\Services\ReservationRequest;

class PhilippineMobileNumber
{
    /**
     * Normalizes common Philippine mobile representations to the stored
     * domestic form. Existing legacy requests that do not contain a valid
     * Philippine mobile continue to support Customer Access Code access.
     */
    public function normalize(string $number): ?string
    {
        $value = preg_replace('/[\s\-()]/', '', trim($number));
        if (! is_string($value) || $value === '') {
            return null;
        }

        if (str_starts_with($value, '+63')) {
            $value = '0'.substr($value, 3);
        } elseif (str_starts_with($value, '63') && strlen($value) === 12) {
            $value = '0'.substr($value, 2);
        }

        return preg_match('/^09\d{9}$/', $value) === 1 ? $value : null;
    }

    public function matches(string $stored, string $provided): bool
    {
        $expected = $this->normalize($stored);
        $actual = $this->normalize($provided);

        return $expected !== null && $actual !== null && hash_equals($expected, $actual);
    }

    public function mask(string $number): string
    {
        $normalized = $this->normalize($number);
        if ($normalized === null) {
            return 'the registered mobile number';
        }

        return substr($normalized, 0, 4).'â€¢â€¢â€¢'.substr($normalized, -4);
    }
}
