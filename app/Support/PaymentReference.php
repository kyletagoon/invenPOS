<?php

namespace App\Support;

class PaymentReference
{
    public static function clean(string $reference): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim($reference)));
    }

    public static function canonical(string $method, string $storedReference): string
    {
        $parts = $method === 'other' ? explode('·', $storedReference, 2) : [$storedReference];

        return implode('|', array_map(fn ($part) => preg_replace('/[^A-Z0-9]/', '', strtoupper($part)), $parts));
    }

    public static function key(string $method, string $storedReference): string
    {
        return hash('sha256', $method.'|'.self::canonical($method, $storedReference));
    }

    public static function otherType(string $value): string
    {
        return mb_convert_case(trim(preg_replace('/\s+/', ' ', $value)), MB_CASE_TITLE);
    }
}
