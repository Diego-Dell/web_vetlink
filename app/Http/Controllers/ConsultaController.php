<?php

namespace App\Http\Controllers;

use App\Services\Consulta;
use App\Support\Reportes;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

// 1. Pantallas de consulta: Inicio, Gestionar ganado, Ficha del animal, Generar reportes y Perfil.
class ConsultaController extends Controller
{
    public function __construct(private Consulta $consulta) {}

    // 2. Cambiar de granja solo cambia qué se muestra.
    public function elegirGranja(Request $request, string $id)
    {
        abort_unless($this->consulta->granjas()->contains('id', $id), 404);
        $request->session()->put('granja', $id);

        return redirect()->route('inicio');
    }

    public function inicio()
    {
        $granja = $this->consulta->granjaActual();
        if (! $granja) {
            return view('consulta.sin-granja');
        }
        $fichas = $this->consulta->fichas($granja['id']);
        $activas = $fichas->whereNull('fecha_baja')->values();
        $tratamientos = $this->consulta->tratamientos($activas);

        return view('consulta.inicio', [
            'granja' => $granja,
            'activos' => $activas->count(),
            'enTratamiento' => $tratamientos->pluck('ficha_id')->unique()->count(),
            'tratamientos' => $tratamientos,
            'faltantes' => $tratamientos->sum(fn ($t) => $t['avance']['faltan'] ?? 0),
            'nombres' => $fichas->keyBy('id'),
        ]);
    }

    public function ganado(Request $request)
    {
        $granja = $this->consulta->granjaActual();
        if (! $granja) {
            return view('consulta.sin-granja');
        }
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:60'],
            'estado' => ['nullable', 'in:activos,baja,todos'],
            'etapa' => ['nullable', 'in:ternera,vaquilla,vaca'],
            'aptitud' => ['nullable', 'in:sin_evaluar,no_apta,apta,en_observacion'],
            'prenez' => ['nullable', 'in:no_evaluada,vacia,prenada'],
        ]);
        $buscar = mb_strtolower(trim($filtros['buscar'] ?? ''));
        $estado = $filtros['estado'] ?? 'activos';
        $etapa = $filtros['etapa'] ?? '';
        $aptitud = $filtros['aptitud'] ?? '';
        $prenez = $filtros['prenez'] ?? '';
        $todas = $this->consulta->fichas($granja['id']);
        $valoraciones = $this->consulta->valoraciones($todas);
        $fichas = $todas
            ->filter(fn ($f) => $etapa === '' || $f['etapa'] === $etapa)
            ->filter(fn ($f) => $aptitud === '' || $valoraciones[$f['id']]['aptitud'] === $aptitud)
            ->filter(fn ($f) => $prenez === '' || $valoraciones[$f['id']]['prenez'] === $prenez)
            ->filter(fn ($f) => $estado === 'todos' || ($estado === 'baja') === ($f['fecha_baja'] !== null))
            ->filter(fn ($f) => $buscar === '' || str_contains(mb_strtolower($f['identificacion'].' '.($f['nombre'] ?? '')), $buscar))
            ->values();
        $tratamientos = $this->consulta->tratamientos($fichas)->groupBy('ficha_id');

        return view('consulta.ganado', compact('granja', 'fichas', 'tratamientos', 'buscar', 'estado', 'etapa', 'aptitud', 'prenez', 'valoraciones'));
    }

    public function ficha(Request $request, string $id)
    {
        $ficha = $this->consulta->ficha($id);
        abort_if(! $ficha, 404, 'La ficha no existe o no pertenece a tus granjas.');
        $granja = $this->consulta->granjaActual();
        abort_if($request->query('formato') === 'pdf' && ! Reportes::deAnimal($granja), 403);
        $una = collect([$ficha]);
        $seccionesFicha = [
            'clinico' => 'Historial clínico',
            'reproductivo' => 'Historial reproductivo',
            'cuidados' => 'Observaciones y cuidados',
            'prevencion' => 'Prevención',
            'tratamientos' => 'Tratamientos',
            'aplicaciones' => 'Aplicaciones',
            'datos' => 'Datos de la ficha',
        ];
        $seleccion = $request->query('seccion', 'clinico');
        abort_unless(is_string($seleccion) && isset($seccionesFicha[$seleccion]), 404);
        $completo = $request->query('formato') === 'pdf';
        $datos = compact('ficha', 'seleccion', 'seccionesFicha');
        $datos['granja'] = $granja;
        $consultas = [
            'tratamientos' => fn () => $this->consulta->tratamientos($una, false),
            'clinico' => fn () => $this->consulta->atenciones($id),
            'reproductivo' => fn () => $this->consulta->reproduccion($id),
            'cuidados' => fn () => $this->consulta->observaciones($id),
            'aplicaciones' => fn () => $this->consulta->aplicaciones($id),
            'prevencion' => fn () => $this->consulta->prevenciones($una),
        ];
        foreach ($consultas as $clave => $consultar) {
            if ($completo || $seleccion === $clave || ($seleccion === 'datos' && $clave === 'reproductivo')) {
                $datos['registros'][$clave] = $consultar();
            }
        }

        return $this->mostrarReporte($request, 'consulta.ficha', 'historial-'.$id, $datos);
    }

    public function reportes(Request $request)
    {
        $granja = $this->consulta->granjaActual();
        if (! $granja) {
            return view('consulta.sin-granja');
        }
        abort_unless(Reportes::deAnimal($granja), 403);
        if (! Reportes::deGranja($granja)) {
            abort_if($request->query('formato') === 'pdf', 403);
            return view('consulta.reporte-animal', compact('granja'));
        }

        $periodo = $request->validate(['periodo' => ['nullable', 'in:semana,mes,trimestre']])['periodo'] ?? 'mes';
        $hoy = now('America/La_Paz')->startOfDay();
        $dias = ['semana' => 7, 'mes' => 30, 'trimestre' => 90][$periodo];
        $desde = $hoy->copy()->addDay()->subDays($dias)->toDateString();
        // 1. El período anterior, de la misma cantidad de días, para comparar.
        $desdeAnterior = Carbon::parse($desde)->subDays($dias)->toDateString();
        $entre = fn (string $fecha, string $inicio, string $fin) => substr($fecha, 0, 10) >= $inicio && substr($fecha, 0, 10) < $fin;
        $fichas = $this->consulta->fichas($granja['id']);
        $todos = $this->consulta->tratamientos($fichas, false);
        $tratamientos = $todos->filter(fn ($t) => $t['inicio'] >= $desde && substr($t['inicio'], 0, 10) <= $hoy->toDateString())->values();
        $todasPrevenciones = $this->consulta->prevenciones($fichas);
        // Aplicaciones agrupadas por semana (lunes) para el gráfico.
        $semanas = [];
        for ($s = Carbon::parse($desde, 'America/La_Paz')->startOfWeek(); $s <= $hoy; $s = $s->copy()->addWeek()) {
            $semanas[$s->toDateString()] = 0;
        }
        $aplicadasAntes = 0;
        foreach ($this->consulta->aplicacionesDesde($fichas, Carbon::parse($desdeAnterior, 'America/La_Paz')->toIso8601String()) as $a) {
            $local = Carbon::parse($a['fecha_hora_real'])->timezone('America/La_Paz');
            if ($local->toDateString() < $desde) {
                $aplicadasAntes++;

                continue;
            }
            $lunes = $local->startOfWeek()->toDateString();
            if (isset($semanas[$lunes])) {
                $semanas[$lunes]++;
            }
        }
        $prevenciones = $todasPrevenciones->filter(fn ($p) => $p['fecha_programada'] >= $desde && $p['fecha_programada'] <= $hoy->toDateString())->values();
        $prevencionesAntes = $todasPrevenciones->filter(fn ($p) => $entre($p['fecha_programada'], $desdeAnterior, $desde));
        $anterior = [
            'tratamientos' => $todos->filter(fn ($t) => $entre($t['inicio'], $desdeAnterior, $desde))->count(),
            'aplicaciones' => $aplicadasAntes,
            'prevenciones' => $prevencionesAntes->count(),
            'realizadas' => $prevencionesAntes->where('estado', 'realizada')->count(),
        ];
        $actual = [
            'tratamientos' => $tratamientos->count(),
            'aplicaciones' => array_sum($semanas),
            'prevenciones' => $prevenciones->count(),
            'realizadas' => $prevenciones->where('estado', 'realizada')->count(),
        ];
        // 2. Descarga para Excel (CSV con separador ";" y acentos en UTF-8).
        if ($request->query('formato') === 'excel') {
            return $this->excelReporte($granja, $periodo, $desde, $actual, $anterior, $tratamientos);
        }

        return $this->mostrarReporte($request, 'consulta.reportes', 'resumen-'.$periodo, [
            'granja' => $granja,
            'periodo' => $periodo,
            'totalAnimales' => $fichas->count(),
            'totalAtenciones' => $fichas->sum(fn ($f) => $this->consulta->atenciones($f['id'])->count()),
            'desde' => $desde,
            'semanas' => collect($semanas),
            'tratamientos' => $tratamientos,
            'aplicadas' => array_sum($semanas),
            'prevenciones' => $prevenciones,
            'anterior' => $anterior,
        ]);
    }

    private function excelReporte(array $granja, string $periodo, string $desde, array $actual, array $anterior, $tratamientos)
    {
        $nombres = ['tratamientos' => 'Tratamientos', 'aplicaciones' => 'Aplicaciones', 'prevenciones' => 'Prevenciones', 'realizadas' => 'Prevenciones realizadas'];
        $filas = [['Granja', $granja['nombre']], ['Desde', Carbon::parse($desde)->format('d/m/Y')], [], ['Indicador', 'Período', 'Período anterior', 'Diferencia']];
        foreach ($nombres as $clave => $nombre) {
            $filas[] = [$nombre, $actual[$clave], $anterior[$clave], $actual[$clave] - $anterior[$clave]];
        }
        $filas[] = [];
        $filas[] = ['Animal', 'Medicamento', 'Inicio', 'Aplicaciones', 'Total de dosis', 'Estado'];
        foreach ($tratamientos as $t) {
            $estado = $t['fecha_fin'] ? 'Finalizado' : (($t['avance']['total'] && ! $t['avance']['faltan']) ? 'Completo' : 'En curso');
            $filas[] = [$t['animal'], $t['medicamento'], Carbon::parse($t['inicio'])->format('d/m/Y'), $t['avance']['aplicadas'], $t['avance']['total'] ?? '', $estado];
        }
        $salida = fopen('php://temp', 'r+');
        fwrite($salida, "\xEF\xBB\xBF");
        foreach ($filas as $fila) {
            fputcsv($salida, $fila, ';', '"', '');
        }
        rewind($salida);
        $contenido = stream_get_contents($salida);
        fclose($salida);

        return response($contenido, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="resumen-'.$periodo.'.csv"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function mostrarReporte(Request $request, string $vista, string $archivo, array $datos)
    {
        $exportar = $request->query('formato') === 'pdf';
        $html = view($vista, $datos + ['pdf' => $exportar]);
        if (! $exportar) {
            return $html;
        }

        $documento = new \Dompdf\Dompdf();
        $documento->setPaper('A4');
        $documento->loadHtml($html->render(), 'UTF-8');
        $documento->render();

        return response($documento->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$archivo.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function perfil()
    {
        return view('consulta.perfil', ['granja' => $this->consulta->granjaActual(), 'granjas' => $this->consulta->granjas()]);
    }
}
