<!doctype html>
<html lang="es"><head><meta charset="utf-8"><title>@yield('titulo')</title>
<style>
@page { margin: 18mm; }
body { font: 11pt/1.45 DejaVu Sans, sans-serif; color: #21382b; }
h1 { font-size: 19pt; } .grupo { margin: 14pt 0 4pt; font-weight: bold; color: #28543b; }
.tarjeta, .barra-dato { padding: 5pt 0; border-bottom: 1px solid #d6ded8; }
dt { font-weight: bold; page-break-after: avoid; } dd { margin: 0 0 4pt; }
.textos strong, .textos span, .fila > strong, .fila > span { display: block; }
.grupo { page-break-after: avoid; }
svg, .b, .burbuja { display: none; }
</style></head><body>
<header>VetLink · {{ $granja['nombre'] }}</header>
<h1>{{ isset($ficha) ? 'Historial sanitario por animal' : 'Resumen sanitario de la granja' }}</h1>
@isset($ficha)<strong>@yield('titulo')</strong>@endisset<p>@yield('subtitulo')</p>
@yield('contenido')
</body></html>
