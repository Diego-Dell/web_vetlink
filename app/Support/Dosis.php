<?php

namespace App\Support;

use Illuminate\Support\Carbon;

// 1. Avance de un tratamiento: dosis aplicadas, total y faltantes.
class Dosis
{
    // 2. Total a partir de "Cada" y "Duración" (horas, días o meses, igual que la app y la API). Null si no se puede calcular.
    public static function total(?string $frecuencia, ?string $duracion, ?string $inicio = null): ?int
    {
        if ($frecuencia !== null && preg_match('/única|unica/i', $frecuencia)) {
            return 1;
        }
        $desde = $inicio ? Carbon::parse($inicio)->startOfDay() : null;
        $dura = self::horas($duracion, 24);
        if (self::esMeses($duracion)) {
            $meses = self::cantidad($duracion);
            if (! $desde || ! $meses) {
                return null;
            }
            $dura = $desde->diffInDays($desde->copy()->addMonthsNoOverflow($meses)) * 24;
        }
        if (self::esMeses($frecuencia)) {
            $paso = self::cantidad($frecuencia);
            $dias = $dura ? (int) floor($dura / 24) : 0;
            if (! $desde || ! $paso || $dias < 1) {
                return null;
            }
            $fin = $desde->copy()->addDays($dias);
            $total = 1;
            while ($desde->copy()->addMonthsNoOverflow($paso * $total)->lt($fin)) {
                $total++;
            }

            return $total;
        }
        $cada = self::horas($frecuencia);
        if (! $cada || ! $dura) {
            return null;
        }

        return max(1, (int) ceil($dura / $cada));
    }

    private static function esMeses(?string $texto): bool
    {
        return $texto !== null && str_contains(mb_strtolower($texto), 'mes');
    }

    private static function cantidad(?string $texto): ?int
    {
        return preg_match('/^\s*([1-9]\d{0,2})\s*mes(es)?\s*$/iu', $texto ?? '', $m) ? (int) $m[1] : null;
    }

    // 3. Dosis sin ceros de más: 5 → "5", 2.5 → "2,5".
    public static function numero(float|int|string|null $valor): string
    {
        return $valor === null ? '' : rtrim(rtrim(number_format((float) $valor, 3, ',', ''), '0'), ',');
    }

    public static function avance(int $aplicadas, ?int $total): array
    {
        $faltan = $total === null ? null : max(0, $total - $aplicadas);

        return [
            'aplicadas' => $aplicadas,
            'total' => $total,
            'faltan' => $faltan,
            'porcentaje' => $total ? min(100, (int) round($aplicadas * 100 / $total)) : 0,
        ];
    }

    private static function horas(?string $texto, int $porDefecto = 1): ?float
    {
        if ($texto === null || ! preg_match('/(\d+(?:[.,]\d+)?)\s*([a-záéíóú]*)/iu', $texto, $m)) {
            return null;
        }
        $n = (float) str_replace(',', '.', $m[1]);
        $u = mb_strtolower($m[2]);

        return match (true) {
            str_starts_with($u, 'h') => $n,
            str_starts_with($u, 'd') => $n * 24,
            str_starts_with($u, 's') => $n * 24 * 7,
            default => $n * $porDefecto,
        };
    }
}
