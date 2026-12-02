@extends('layouts.app')
@section('titulo', 'Hola, '.explode(' ', session('vetlink.nombre') ?? '')[0])
@section('subtitulo', ucfirst(now()->locale('es')->isoFormat('dddd D [de] MMMM')).' · resumen sanitario de '.$granja['nombre'])
@section('contenido')
    <div class="suave chico solo-movil">{{ ucfirst(now()->locale('es')->isoFormat('dddd D [de] MMMM')) }}</div>
    {{-- 1. Indicadores de la granja elegida. --}}
    <div class="cifras">
        @include('partials.kpi', ['icono' => 'ganado', 'nombre' => 'Animales activos', 'valor' => $activos])
        @include('partials.kpi', ['icono' => 'medicamento', 'nombre' => 'En tratamiento', 'valor' => $enTratamiento])
        @include('partials.kpi', ['icono' => 'calendario', 'nombre' => 'Dosis pendientes', 'valor' => $faltantes])
    </div>

    {{-- 2. Seguimiento veterinario y cuidados diarios (dos columnas en PC). --}}
    <div class="columnas">
        <section class="columna">
            <div class="grupo">Gestionar seguimiento veterinario <a href="{{ route('ganado') }}">Ver ganado</a></div>
            @forelse ($tratamientos as $t)
                @include('partials.tratamiento')
            @empty
                <div class="tarjeta vacio">No hay tratamientos en curso.</div>
            @endforelse
        </section>

    </div>
@endsection
