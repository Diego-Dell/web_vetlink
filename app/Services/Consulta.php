<?php

namespace App\Services;

use App\Support\Dosis;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;

// 1. Datos de la granja elegida consultados mediante Render; las políticas RLS deciden qué ve cada cuenta.
class Consulta
{
    public function __construct(private DatosRender $api) {}

    private function leer(string $tabla, array $filtros = []): Collection
    {
        return collect($this->api->leer(session('vetlink.token'), $tabla, $filtros));
    }

    private static function en(Collection $ids): string
    {
        return 'in.('.$ids->implode(',').')';
    }

    // 2. Granjas confirmadas de la cuenta con su rol; el administrador ve las que RLS le permite.
    public function granjas(): Collection
    {
        $pedido = request()->attributes;
        if (! $pedido->has('vetlink.granjas')) {
            $cuenta = $this->leer('cuentas', [
                'select' => 'administrador_tecnico,activa',
                'id' => 'eq.'.session('vetlink.cuenta'),
            ])->first();
            if (! ($cuenta['activa'] ?? false)) {
                return collect();
            }
            $granjas = $this->leer('vinculaciones', [
                'select' => 'rol,granjas(id,nombre,confirmada)',
                'cuenta_id' => 'eq.'.session('vetlink.cuenta'),
                'activa' => 'eq.true',
            ])->filter(fn ($v) => $v['granjas']['confirmada'] ?? false)
                ->map(fn ($v) => $v['granjas'] + ['rol' => $v['rol'] === 'dueno' ? 'dueño' : $v['rol']]);
            if ($cuenta['administrador_tecnico'] ?? false) {
                $granjas = $this->leer('granjas', ['select' => 'id,nombre,confirmada', 'confirmada' => 'eq.true'])
                    ->map(fn ($g) => $g + ['rol' => 'administrador']);
            }
            $pedido->set('vetlink.granjas', $granjas->sortBy('nombre')->values());
        }

        return $pedido->get('vetlink.granjas');
    }

    public function granjaActual(): ?array
    {
        $granjas = $this->granjas();

        return $granjas->firstWhere('id', session('granja')) ?? $granjas->first();
    }

    public function fichas(string $granjaId): Collection
    {
        return $this->leer('fichas_bovinas', ['granja_id' => 'eq.'.$granjaId, 'order' => 'identificacion']);
    }

    public function ficha(string $id): ?array
    {
        $granja = $this->granjaActual();
        if (! $granja) {
            return null;
        }
        return $this->leer('fichas_bovinas', ['id' => 'eq.'.$id, 'granja_id' => 'eq.'.$granja['id']])
            ->first(fn ($ficha) => $ficha['id'] === $id && $ficha['granja_id'] === $granja['id']);
    }

    // 3. Tratamientos con su avance: aplicaciones vigentes sobre el total de dosis.
    public function tratamientos(Collection $fichas, bool $soloVigentes = true): Collection
    {
        if ($fichas->isEmpty()) {
            return collect();
        }
        $ids = $fichas->pluck('id');
        $filtros = ['ficha_id' => self::en($ids), 'anulado' => 'eq.false', 'order' => 'inicio.desc'];
        if ($soloVigentes) {
            $filtros['fecha_fin'] = 'is.null';
        }
        // 3.1. El total de dosis lo calcula la base (total_dosis); sin ese script todavía, se calcula acá.
        try {
            $tratamientos = $this->leer('tratamientos', $filtros + ['select' => '*,total_dosis,veterinario:cuentas!prescrito_por(nombre)']);
        } catch (RequestException $e) {
            if ($e->response->status() !== 400) {
                throw $e;
            }
            $tratamientos = $this->leer('tratamientos', $filtros + ['select' => '*,veterinario:cuentas!prescrito_por(nombre)']);
        }
        if ($tratamientos->isEmpty()) {
            return $tratamientos;
        }
        $aplicadas = $this->leer('aplicaciones', [
            'select' => 'tratamiento_id',
            'tratamiento_id' => self::en($tratamientos->pluck('id')),
            'anulado' => 'eq.false',
        ])->countBy('tratamiento_id');
        $nombres = $fichas->keyBy('id');

        return $tratamientos->map(function ($t) use ($aplicadas, $nombres) {
            $ficha = $nombres[$t['ficha_id']] ?? [];
            $t['animal'] = trim(($ficha['identificacion'] ?? '').' · '.($ficha['nombre'] ?? ''), ' ·');
            $total = array_key_exists('total_dosis', $t) ? $t['total_dosis'] : Dosis::total($t['frecuencia'], $t['duracion'], $t['inicio'] ?? null);
            $t['avance'] = Dosis::avance($aplicadas[$t['id']] ?? 0, $total === null ? null : (int) $total);

            return $t;
        })->values();
    }

    public function prevenciones(Collection $fichas): Collection
    {
        if ($fichas->isEmpty()) {
            return collect();
        }

        return $this->leer('prevenciones', ['ficha_id' => self::en($fichas->pluck('id')), 'order' => 'fecha_programada']);
    }

    // 4. Fechas de aplicación desde una fecha, para el gráfico por semana.
    public function aplicacionesDesde(Collection $fichas, string $desde): Collection
    {
        if ($fichas->isEmpty()) {
            return collect();
        }

        return $this->leer('aplicaciones', [
            'select' => 'fecha_hora_real',
            'ficha_id' => self::en($fichas->pluck('id')),
            'anulado' => 'eq.false',
            'fecha_hora_real' => 'gte.'.$desde,
        ]);
    }

    // RF-06: última valoración no nula de cada campo, siempre dentro de la granja.
    public function valoraciones(Collection $fichas): Collection
    {
        if ($fichas->isEmpty()) return collect();
        $eventos = $this->leer('eventos_reproductivos', [
            'ficha_id' => self::en($fichas->pluck('id')), 'anulado' => 'eq.false', 'order' => 'fecha.desc,id.desc',
        ]);
        return $fichas->mapWithKeys(function ($ficha) use ($eventos) {
            $historial = $eventos->where('ficha_id', $ficha['id']);
            $aptitud = $historial->first(fn ($e) => isset($e['aptitud']));
            $prenez = $historial->first(fn ($e) => isset($e['prenez']));
            return [$ficha['id'] => [
                'aptitud' => $aptitud['aptitud'] ?? 'sin_evaluar',
                'prenez' => $prenez['prenez'] ?? 'no_evaluada',
                'fecha_aptitud' => $aptitud['fecha'] ?? null,
                'fecha_prenez' => $prenez['fecha'] ?? null,
            ]];
        });
    }

    public function atenciones(string $fichaId): Collection
    {
        return $this->leer('atenciones_clinicas', ['ficha_id' => 'eq.'.$fichaId, 'anulado' => 'eq.false', 'order' => 'fecha.desc']);
    }

    public function reproduccion(string $fichaId): Collection
    {
        $etiquetas = [
            'noapta' => 'Todavía no apta', 'apta' => 'Apta', 'enobservacion' => 'En observación',
            'pendiente' => 'Sin evaluar', 'noevaluada' => 'No determinada',
            'vacia' => 'No gestante', 'prenada' => 'Confirmada',
        ];

        return $this->leer('eventos_reproductivos', ['ficha_id' => 'eq.'.$fichaId, 'anulado' => 'eq.false', 'order' => 'fecha.desc,id.desc'])
            ->map(function ($evento) use ($etiquetas) {
                foreach (['aptitud', 'prenez'] as $campo) {
                    if (isset($evento[$campo])) {
                        $clave = strtolower(str_replace('_', '', $evento[$campo]));
                        $evento[$campo] = $etiquetas[$clave] ?? $evento[$campo];
                    }
                }
                return $evento;
            });
    }

    public function observaciones(string $fichaId): Collection
    {
        return $this->leer('observaciones_cuidados', ['ficha_id' => 'eq.'.$fichaId, 'anulado' => 'eq.false', 'order' => 'fecha_hora.desc']);
    }

    public function aplicaciones(string $fichaId): Collection
    {
        return $this->leer('aplicaciones', ['ficha_id' => 'eq.'.$fichaId, 'anulado' => 'eq.false', 'order' => 'fecha_hora_real.desc']);
    }
}
