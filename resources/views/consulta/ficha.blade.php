@extends($pdf ? 'layouts.pdf' : 'layouts.app')
@section('titulo', $ficha['identificacion'].($ficha['nombre'] ? ' · '.$ficha['nombre'] : ''))
@section('subtitulo', ucfirst($ficha['etapa']).($ficha['raza'] ? ' · '.$ficha['raza'] : '').($ficha['nacimiento'] ? ' · nacida el '.\Illuminate\Support\Carbon::parse($ficha['nacimiento'])->format('d/m/Y') : ''))
@section('volver', route('ganado'))
@section('contenido')
    @unless ($pdf)
        @if (\App\Support\Reportes::deAnimal($granja))
        <div class="ficha-acciones">
            <a class="boton" href="{{ route('ficha', ['id' => $ficha['id'], 'formato' => 'pdf']) }}">Descargar historial sanitario en PDF</a>
        </div>
        @endif
        <nav class="ficha-filtros" aria-label="Secciones de la ficha">
            @foreach ($seccionesFicha as $clave => $nombre)
                <a href="{{ route('ficha', ['id' => $ficha['id'], 'seccion' => $clave]) }}"
                   @if ($seleccion === $clave) aria-current="page" @endif>{{ $nombre }}</a>
            @endforeach
        </nav>
    @endunless
    @if ($pdf || $seleccion === 'tratamientos')
        <section class="ficha-panel">
            <h2>Tratamientos</h2>
            <div class="ficha-registros">
                @forelse ($registros['tratamientos'] as $t)
                    <div class="tarjeta">
                        <div class="fila"><strong style="flex:1">{{ $t['medicamento'] }}</strong>
                            @if ($t['fecha_fin'])<span class="chip neutro">Finalizado</span>@elseif ($t['avance']['total'] && ! $t['avance']['faltan'])<span class="chip">Completo</span>@else<span class="chip adv">En curso</span>@endif
                        </div>
                        <div class="suave chico">{{ \App\Support\Dosis::numero($t['dosis']) }} {{ $t['unidad'] }} · {{ $t['via'] }} · cada {{ $t['frecuencia'] }} · {{ $t['duracion'] }}{{ $t['retiro'] ? ' · retiro '.$t['retiro'] : '' }}</div>
                        <div>Veterinario · {{ $t['veterinario']['nombre'] ?? $t['prescrito_por'] ?? 'Sin dato' }}</div>
                        @include('partials.avance', ['avance' => $t['avance']])
                    </div>
                @empty
                    <div class="tarjeta vacio">Sin tratamientos.</div>
                @endforelse
            </div>
        </section>
    @endif
    @if ($pdf || $seleccion === 'aplicaciones')
        <section class="ficha-panel">
            <h2>Aplicaciones</h2>
            <div class="ficha-registros">
                <div class="tarjeta" style="padding-top:6px;padding-bottom:6px">
                    @forelse ($registros['aplicaciones'] as $a)
                        <div class="linea">
                            <span style="color:var(--verde);display:inline-flex"><x-icono nombre="check" tam="16" /></span>
                            <div class="textos">{{ \Illuminate\Support\Carbon::parse($a['fecha_hora_real'])->timezone('America/La_Paz')->format('d/m/Y H:i') }}<br><span class="suave chico">{{ $a['observacion'] ?: (strtolower($a['tipo'] ?? '') === 'prevencion' ? 'Prevención' : 'Tratamiento') }}</span></div>
                            <strong>{{ \App\Support\Dosis::numero($a['dosis']) }} {{ $a['unidad'] }}</strong>
                        </div>
                    @empty
                        <div class="vacio" style="padding:12px">Sin aplicaciones.</div>
                    @endforelse
                </div>
            </div>
        </section>
    @endif
    @if ($pdf || $seleccion === 'datos')
        <section class="ficha-panel">
            <h2>Datos de la ficha</h2>
            <div class="ficha-registros">
                <div class="tarjeta">
                    <dl class="datos">
                        <dt>Identificación</dt><dd>{{ $ficha['identificacion'] }}</dd>
                        <dt>Etapa</dt><dd>{{ ucfirst($ficha['etapa']) }}</dd>
                        <dt>Raza</dt><dd>{{ $ficha['raza'] ?? '—' }}</dd>
                        <dt>Nacimiento</dt><dd>{{ $ficha['nacimiento'] ? \Illuminate\Support\Carbon::parse($ficha['nacimiento'])->format('d/m/Y') : '—' }}</dd>
                        @foreach (['aptitud' => 'Aptitud reproductiva', 'prenez' => 'Estado de preñez'] as $campo => $etiqueta)
                            @php($ultima = $registros['reproductivo']->first(fn ($evento) => isset($evento[$campo])))
                            <dt>{{ $etiqueta }}</dt>
                            <dd>{{ $ultima[$campo] ?? ($campo === 'aptitud' ? 'Sin evaluar' : 'No determinada') }}
                                @if ($ultima) · {{ \Illuminate\Support\Carbon::parse($ultima['fecha'])->format('d/m/Y') }} @endif
                            </dd>
                        @endforeach
                        <dt>Estado</dt><dd>{{ $ficha['fecha_baja'] ? 'De baja' : 'Activa' }}</dd>
                        @if ($ficha['fecha_baja'])<dt>Motivo de baja</dt><dd>{{ $ficha['motivo_baja'] }}</dd>@endif
                    </dl>
                </div>
            </div>
        </section>
    @endif
    @if ($pdf || $seleccion === 'clinico')
        <section class="ficha-panel">
            <h2>Historial clínico</h2>
            <div class="ficha-registros">
                @forelse ($registros['clinico'] as $at)
                    <div class="tarjeta fila" style="align-items:flex-start">
                        <span class="burbuja"><x-icono nombre="clinica" /></span>
                        <div class="textos"><strong>{{ ucfirst($at['tipo']) }} · {{ \Illuminate\Support\Carbon::parse($at['fecha'])->format('d/m/Y') }}</strong><span class="suave chico" style="white-space:pre-line">{{ $at['detalle'] }}</span></div>
                    </div>
                @empty
                    <div class="tarjeta vacio">Sin atenciones registradas.</div>
                @endforelse
            </div>
        </section>
    @endif
    @if ($pdf || $seleccion === 'reproductivo')
        <section class="ficha-panel">
            <h2>Historial reproductivo</h2>
            <div class="ficha-registros">
                @forelse ($registros['reproductivo'] as $evento)
                    <div class="tarjeta">
                        <strong>{{ ucfirst($evento['tipo']) }} · {{ \Illuminate\Support\Carbon::parse($evento['fecha'])->format('d/m/Y') }}</strong>
                        <div>{{ $evento['detalle'] }}</div>
                        @foreach (['aptitud' => 'Aptitud', 'prenez' => 'Preñez', 'proximo_control' => 'Próximo control', 'parto_probable' => 'Parto probable', 'numero_parto' => 'Número de parto'] as $campo => $etiqueta)
                            @if (isset($evento[$campo]))
                                <div>{{ $etiqueta }} · {{ $evento[$campo] }}</div>
                            @endif
                        @endforeach
                    </div>
                @empty
                    <div class="tarjeta vacio">Sin eventos reproductivos.</div>
                @endforelse
            </div>
        </section>
    @endif
    @if ($pdf || $seleccion === 'cuidados')
        <section class="ficha-panel">
            <h2>Observaciones y cuidados</h2>
            <div class="ficha-registros">
                @forelse ($registros['cuidados'] as $registro)
                    <div class="tarjeta">
                        <strong>{{ \Illuminate\Support\Carbon::parse($registro['fecha_hora'])->timezone('America/La_Paz')->format('d/m/Y H:i') }}</strong>
                        <div>Observación · {{ $registro['observado'] }}</div>
                        <div>Cuidado · {{ $registro['cuidado_realizado'] }}</div>
                    </div>
                @empty
                    <div class="tarjeta vacio">Sin observaciones ni cuidados registrados.</div>
                @endforelse
            </div>
        </section>
    @endif
    @if ($pdf || $seleccion === 'prevencion')
        <section class="ficha-panel">
            <h2>Prevención</h2>
            <div class="ficha-registros">
                @forelse ($registros['prevencion'] as $p)
                    <div class="tarjeta fila">
                        <span class="burbuja"><x-icono nombre="{{ $p['tipo'] === 'control' ? 'calendario' : 'vacuna' }}" /></span>
                        <div class="textos"><strong>{{ $p['nombre'] }}</strong><span class="suave chico">{{ \Illuminate\Support\Carbon::parse($p['fecha_programada'])->format('d/m/Y') }}{{ ! empty($p['dosis']) ? ' · '.\App\Support\Dosis::numero($p['dosis']).' '.$p['unidad'] : '' }}</span>@if (! empty($p['resultado']))<span class="chico" style="white-space:pre-line">Resultado: {{ $p['resultado'] }}</span>@endif</div>
                        <span class="chip {{ $p['estado'] === 'pendiente' ? 'adv' : ($p['estado'] === 'cancelada' ? 'neutro' : '') }}">{{ $p['estado'] === 'pendiente' && $p['fecha_programada'] < now('America/La_Paz')->toDateString() ? 'Vencida' : ucfirst($p['estado']) }}</span>
                    </div>
                @empty
                    <div class="tarjeta vacio">Sin prevenciones.</div>
                @endforelse
            </div>
        </section>
    @endif
@endsection
