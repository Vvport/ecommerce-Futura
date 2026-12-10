<?php

namespace App\Support;

class Fmt
{
    public static function duration(?int $seconds): string
    {
        if ($seconds === null) {
            return '-';
        }
        $s = max(0, $seconds);
        $d = intdiv($s, 86400);
        $h = intdiv($s % 86400, 3600);
        $m = intdiv($s % 3600, 60);
        $parts = [];
        if ($d) {
            $parts[] = "{$d}d";
        }
        if ($h) {
            $parts[] = "{$h}h";
        }
        if ($m) {
            $parts[] = "{$m}min";
        }
        if (! $parts) {
            $parts[] = ($s % 60).'s';
        }

        return implode(' ', $parts);
    }

    /** Período dos gráficos: 24h, 7d, 30d */
    public static function range(?string $key): array
    {
        return match ($key) {
            '7d' => ['key' => '7d', 'hours' => 168, 'bucket' => '6 hours'],
            '30d' => ['key' => '30d', 'hours' => 720, 'bucket' => '1 day'],
            default => ['key' => '24h', 'hours' => 24, 'bucket' => '1 hour'],
        };
    }
}
