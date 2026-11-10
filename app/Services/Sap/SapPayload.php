<?php

namespace App\Services\Sap;

/**
 * Helpers for reading SAP JSON payloads, whose keys change case between
 * the sample files and the SAP field names (e.g. MaterialNumber / MATNR).
 */
class SapPayload
{
    /** Unwrap the operation envelope (case-insensitive) or return the body as-is. */
    public static function unwrap(array $body, string $wrapper): array
    {
        foreach ($body as $key => $value) {
            if (is_array($value) && strcasecmp((string) $key, $wrapper) === 0) {
                return $value;
            }
        }

        return $body;
    }

    /** First non-null value matching any of the supplied keys (case-insensitive). */
    public static function get(array $data, array $keys, mixed $default = null): mixed
    {
        foreach ($keys as $key) {
            foreach ($data as $k => $v) {
                if (strcasecmp((string) $k, $key) === 0 && $v !== null && $v !== '') {
                    return $v;
                }
            }
        }

        return $default;
    }

    /** Whether any of the supplied keys is present in the payload. */
    public static function has(array $data, array $keys): bool
    {
        foreach ($keys as $key) {
            foreach ($data as $k => $v) {
                if (strcasecmp((string) $k, $key) === 0) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Normalise "Items"/"Item" into a list of associative arrays. */
    public static function items(array $data): array
    {
        $raw = self::get($data, ['Items', 'Item'], []);
        if (! is_array($raw) || $raw === []) {
            return [];
        }

        // A single object (associative) is wrapped as one item.
        if (array_keys($raw) !== range(0, count($raw) - 1)) {
            return [$raw];
        }

        return array_values(array_filter($raw, 'is_array'));
    }

    public static function string(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $s = trim((string) $value);

        return $s === '' ? null : $s;
    }

    public static function decimal(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        $clean = str_replace(',', '', (string) $value);

        return is_numeric($clean) ? (float) $clean : null;
    }

    /** Normalise SAP dates ("20261102" or ISO) to Y-m-d. */
    public static function date(mixed $value): ?string
    {
        $s = self::string($value);
        if ($s === null) {
            return null;
        }

        if (preg_match('/^\d{8}$/', $s)) {
            $d = \DateTime::createFromFormat('Ymd', $s);

            return $d ? $d->format('Y-m-d') : null;
        }

        try {
            return \Carbon\Carbon::parse($s)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
