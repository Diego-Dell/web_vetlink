@extends('layouts.app')
@section('titulo', 'Generar reportes')
@section('subtitulo', $granja['nombre'])
@section('contenido')
    @include('partials.reporte-animal')
@endsection
