<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

final class DatosRender
{
    // La web es de solo lectura. Render valida el JWT y conserva los permisos del usuario.
    public function leer(string $token, string $tabla, array $filtros = []): array
    {
        $respuesta = Http::acceptJson()
            ->withHeaders(['apikey' => config('vetlink.supabase_key')])
            ->withToken($token)
            ->withoutRedirecting()
            ->timeout(75)
            ->get(config('vetlink.api_url').'/api/datos/rest/v1/'.$tabla, $filtros);

        if ($respuesta->status() === 401) {
            throw new SesionVencida;
        }
        $respuesta->throw();

        return $respuesta->json() ?? [];
    }
}
