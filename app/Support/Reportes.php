<?php

namespace App\Support;

class Reportes
{
    public static function deGranja(?array $granja): bool
    {
        return in_array($granja['rol'] ?? null, ['dueño', 'administrador', 'veterinario'], true);
    }

    public static function deAnimal(?array $granja): bool
    {
        return self::deGranja($granja) || ($granja['rol'] ?? null) === 'veterinario';
    }
}
