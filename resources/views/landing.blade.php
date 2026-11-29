@extends('layouts.base')

@section('titulo', 'El cuidado de tu ganado')

@section('cuerpo')
@php($destino = session('vetlink') ? route('inicio') : route('login'))
@php($accion = session('vetlink') ? 'Ir a mi granja' : 'Iniciar sesión')

<main class="vl-portada">
    <header class="vl-hero">
        <img class="vl-paisaje" src="{{ route('landing.portada') }}" alt="" fetchpriority="high">
        <div class="vl-barra">
            <img class="vl-logo" src="{{ asset('img/logo-portada.svg') }}" width="52" height="52" alt="Logo de VetLink">
            <a class="vl-acceso" href="{{ $destino }}">{{ $accion }}</a>
        </div>

        <div class="vl-mensaje">
            <h1>El cuidado de tu ganado, en un mismo lugar.</h1>

        </div>
        <svg class="vl-onda" viewBox="0 0 1440 64"
             preserveAspectRatio="none" aria-hidden="true" focusable="false">
            <path d="M0 34 Q60 2 120 32 T240 32 T360 32 T480 32 T600 32 T720 32 T840 32 T960 32 T1080 32 T1200 32 T1320 32 T1440 32 V64 H0Z"/>
        </svg>
    </header>

    <div class="vl-contenido">
<section class="vl-intro" aria-labelledby="vl-presentacion">
        <div class="vl-intro-texto">
            <h2 id="vl-presentacion">VetLink</h2>
            <p>Consultá desde la computadora o el celular el historial sanitario de tu granja: fichas, tratamientos con sus dosis y prevención, con la misma cuenta de la app.</p>
        </div>
            <svg width="0" height="0" aria-hidden="true" focusable="false" style="position:absolute">
                <defs>
                    <clipPath id="marco-vaca" clipPathUnits="objectBoundingBox">
                        <path d="M.16 .007 C.25 .002 .46 .006 .55 .007 C.75 .008 .91 .053 .966 .132 C.999 .18 1 .217 1 .30 L1 .756 C1 .91 .955 .983 .838 .994 C.736 1 .644 .966 .46 .969 C.33 .971 .212 1 .142 .99 C.044 .978 .004 .905 .003 .795 L.003 .222 C.003 .078 .043 .011 .16 .007 Z"/>
                    </clipPath>
                </defs>
            </svg>
            <img class="vl-vaca" src="{{ asset('img/login_vaca.png') }}" alt="Vaca lechera en el pastizal">
        </section>

        <section aria-labelledby="vl-consultas">
            <h2 id="vl-consultas">Qué podés consultar</h2>

            <div class="vl-tarjetas">
                @foreach ([
                    ['ganado', 'Fichas del ganado', 'Buscá animales de tu granja y consultá el historial de fichas activas o dadas de baja.'],
                    ['medicamento', 'Tratamientos y dosis', 'Revisá los tratamientos de cada animal y sus dosis aplicadas y pendientes.'],
                    ['vacuna', 'Vacunas y controles', 'Consultá las vacunas, desparasitaciones y controles de cada animal.'],
                    ['reportes', 'Reportes sanitarios', 'Consultá los resúmenes semanales, mensuales o trimestrales disponibles en PDF.'],
                ] as [$icono, $titulo, $texto])
                    <article class="vl-tarjeta">
                        <span class="vl-icono" aria-hidden="true">
                            <x-icono :nombre="$icono" />
                        </span>
                        <div>
                            <h3>{{ $titulo }}</h3>
                            <p>{{ $texto }}</p>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        <details class="vl-roles">
            <summary>¿Qué puedo consultar con mi cuenta?</summary>
            <p>
                La información que ves depende de tu rol y de la granja que elijas.
                Por ejemplo, si sos dueño, podés revisar los antecedentes del ganado
                y los avisos de tu granja. Si sos veterinario, podés consultar los
                antecedentes de cada animal. Si sos trabajador, podés revisar las
                indicaciones de cuidado. Si sos administrador técnico, la consulta
                depende de los permisos habilitados para tu cuenta.
            </p>
        </details>

        <p class="vl-aviso">
            <span aria-hidden="true"><x-icono nombre="candado" tam="18" /></span>
            <span>Solo para cuentas de VetLink. La web es de consulta: los registros se crean y corrigen desde la app móvil.</span>
        </p>
    </div>

    <footer class="vl-pie">© 2026 Eclipse</footer>
</main>
@endsection