<?php

namespace App\Domain\Shipping\Services;

/**
 * Districts and police stations (resources/data/bd_geo.php). Lookups are
 * case-insensitive and always return the canonical spelling.
 */
final class BangladeshGeo
{
    /** @var array<string, list<string>>|null */
    private static ?array $data = null;

    /** @return array<string, list<string>> district => police stations */
    public static function all(): array
    {
        return self::$data ??= require resource_path('data/bd_geo.php');
    }

    /** @return list<string> */
    public static function districts(): array
    {
        return array_keys(self::all());
    }

    public static function district(?string $name): ?string
    {
        $key = self::key($name);
        foreach (self::districts() as $district) {
            if (self::key($district) === $key) {
                return $district;
            }
        }

        return null;
    }

    public static function policeStation(string $district, ?string $name): ?string
    {
        $key = self::key($name);
        foreach (self::all()[$district] ?? [] as $station) {
            if (self::key($station) === $key) {
                return $station;
            }
        }

        return null;
    }

    private static function key(?string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $value) ?? ''));
    }
}
