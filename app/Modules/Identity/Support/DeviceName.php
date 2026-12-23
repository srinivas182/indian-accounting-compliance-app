<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use Illuminate\Support\Str;

/** "Chrome on Android" is easier to recognise than a long technical line. */
final class DeviceName
{
    private const BROWSERS = ['Edg/' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung browser', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'CriOS' => 'Chrome', 'Safari' => 'Safari'];

    private const SYSTEMS = ['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Mac OS' => 'Mac', 'Linux' => 'Linux'];

    public static function from(string $agent): string
    {
        return self::pick(self::BROWSERS, $agent, 'Browser').' on '.self::pick(self::SYSTEMS, $agent, 'a device');
    }

    /** @param array<string, string> $names */
    private static function pick(array $names, string $agent, string $other): string
    {
        foreach ($names as $sign => $name) {
            if (Str::contains($agent, $sign)) {
                return $name;
            }
        }

        return $other;
    }
}
