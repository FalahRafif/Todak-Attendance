<?php

namespace App\Support;

/**
 * Nama dan logo aplikasi menurut bendera merek di config/branding.php (APP_NAME=toktok memilih merek Toktok).
 */
class Branding
{
    public const DEFAULT_BRAND = 'todak';

    /** Kunci merek yang dipakai: "toktok" bila bendera cocok, selain itu merek bawaan. */
    public static function key(): string
    {
        $flag = strtolower(trim((string) config('branding.flag')));

        return $flag !== '' && array_key_exists($flag, config('branding.brands', [])) ? $flag : self::DEFAULT_BRAND;
    }

    public static function name(): string
    {
        return (string) self::setting('name');
    }

    /** URL logo untuk latar terang. */
    public static function logo(): string
    {
        return asset((string) self::setting('logo'));
    }

    /** URL logo putih untuk latar gelap. */
    public static function logoWhite(): string
    {
        return asset((string) self::setting('logo_white'));
    }

    public static function favicon(): string
    {
        return asset((string) self::setting('favicon'));
    }

    private static function setting(string $key): mixed
    {
        return config('branding.brands.'.self::key().'.'.$key);
    }
}
