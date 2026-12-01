<?php

namespace App\Pixelforge\DTO;

use Carbon\CarbonImmutable;
use UnexpectedValueException;

final class Payload
{
    public static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        if (! is_string($value)) {
            throw new UnexpectedValueException("Pixelforge payload: '{$key}' must be a string.");
        }

        return $value;
    }

    public static function nullableString(array $data, string $key): ?string
    {
        return ($data[$key] ?? null) === null ? null : self::string($data, $key);
    }

    public static function int(array $data, string $key): int
    {
        $value = $data[$key] ?? null;

        if (! is_int($value)) {
            throw new UnexpectedValueException("Pixelforge payload: '{$key}' must be an integer.");
        }

        return $value;
    }

    public static function array(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        if (! is_array($value)) {
            throw new UnexpectedValueException("Pixelforge payload: '{$key}' must be an object or array.");
        }

        return $value;
    }

    public static function nullableArray(array $data, string $key): ?array
    {
        return ($data[$key] ?? null) === null ? null : self::array($data, $key);
    }

    public static function time(array $data, string $key): ?CarbonImmutable
    {
        $value = self::nullableString($data, $key);

        return $value === null ? null : CarbonImmutable::parse($value)->utc();
    }
}
