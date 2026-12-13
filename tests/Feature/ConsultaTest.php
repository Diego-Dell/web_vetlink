<?php

namespace Tests\Feature;

use App\Support\Dosis;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConsultaTest extends TestCase
{
    private const FICHA = '11111111-1111-1111-1111-111111111111';

    private const GRANJA = '22222222-2222-2222-2222-222222222222';

    private const TRAT = '33333333-3333-3333-3333-333333333333';

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::create(2026, 12, 1, 12, 0, 0, 'America/La_Paz'));
        config(['vetlink.supabase_url' => 'https://supabase.prueba', 'vetlink.supabase_key' => 'clave']);
    }

    private function conSesion(): static
    {
        return $this->withSession(['vetlink' => ['token' => 't', 'refresh' => 'r', 'vence' => time() + 600, 'cuenta' => 'c1', 'correo' => 'sofia@ejemplo.com', 'nombre' => 'Sofía Rojas']]);
    }

    private function simularSupabase(string $rol = 'dueno'): void
    {
        Http::fake([
            'vetlink-api.onrender.com/api/datos/rest/v1/cuentas*' => Http::response([['activa' => true, 'administrador_tecnico' => $rol === 'administrador']]),
            'vetlink-api.onrender.com/api/datos/rest/v1/granjas*' => Http::response([['id' => self::GRANJA, 'nombre' => 'Los Pinos', 'confirmada' => true]]),
            'vetlink-api.onrender.com/api/datos/rest/v1/vinculaciones*' => Http::response([['rol' => $rol, 'granjas' => ['id' => self::GRANJA, 'nombre' => 'Los Pinos', 'confirmada' => true]]]),
            'vetlink-api.onrender.com/api/datos/rest/v1/fichas_bovinas*' => Http::response([['id' => self::FICHA, 'granja_id' => self::GRANJA, 'identificacion' => 'BO-1042', 'nombre' => 'Luna', 'raza' => 'Holando', 'etapa' => 'vaca', 'nacimiento' => null, 'fecha_baja' => null, 'motivo_baja' => null]]),
            'vetlink-api.onrender.com/api/datos/rest/v1/tratamientos*' => Http::response([['id' => self::TRAT, 'ficha_id' => self::FICHA, 'medicamento' => 'Cefalexina', 'dosis' => 5, 'unidad' => 'ml', 'via' => 'Intramuscular', 'frecuencia' => '24 h', 'duracion' => '10 días', 'inicio' => now()->toDateString(), 'fecha_fin' => null, 'anulado' => false, 'retiro' => null]]),
            'vetlink-api.onrender.com/api/datos/rest/v1/aplicaciones*' => Http::response([['tratamiento_id' => self::TRAT, 'fecha_hora_real' => '2026-11-22T12:00:00Z', 'dosis' => 5, 'unidad' => 'ml', 'observacion' => null, 'tipo' => 'tratamiento'], ['tratamiento_id' => self::TRAT, 'fecha_hora_real' => '2026-11-22T12:00:00Z', 'dosis' => 5, 'unidad' => 'ml', 'observacion' => null, 'tipo' => 'tratamiento']]),
            'vetlink-api.onrender.com/api/datos/rest/v1/eventos_reproductivos*' => Http::response([['ficha_id' => self::FICHA, 'aptitud' => 'apta', 'prenez' => 'vacia', 'tipo' => 'parto', 'fecha' => '2026-11-22', 'detalle' => 'Parto registrado']]),
            'vetlink-api.onrender.com/api/datos/rest/v1/observaciones_cuidados*' => Http::response([['fecha_hora' => '2026-11-22T12:00:00Z', 'observado' => 'Come bien', 'cuidado_realizado' => 'Agua fresca']]),
            'vetlink-api.onrender.com/api/datos/rest/v1/prevenciones*' => Http::response([['id' => 'p1', 'ficha_id' => self::FICHA, 'tipo' => 'control', 'nombre' => 'Control de preñez', 'fecha_programada' => '2026-11-20', 'estado' => 'realizada', 'dosis' => null, 'unidad' => null, 'resultado' => 'Preñada 60 días']]),
            'vetlink-api.onrender.com/api/datos/rest/v1/atenciones_clinicas*' => Http::response([['fecha' => '2026-11-22T10:00:00Z', 'tipo' => 'diagnostico', 'detalle' => 'Mastitis leve']]),
        ]);
        Http::preventStrayRequests();
    }

    public function test_la_landing_es_publica_y_lleva_a_iniciar_sesion(): void
    {
        $this->get('/')->assertOk()->assertSee('El cuidado de tu ganado')->assertSee(route('login'));
        $this->get('/login')->assertOk()->assertSee('Bienvenido a VetLink')->assertDontSee('Crear cuenta');
    }

    public function test_sin_cuenta_no_se_ven_datos(): void
    {
        foreach (['/app', '/app/ganado', '/app/reportes', '/app/perfil', '/app/ganado/'.self::FICHA] as $ruta) {
            $this->get($ruta)->assertRedirect('/login');
        }
    }

    public function test_la_web_no_acepta_escrituras(): void
    {
        foreach (['post', 'put', 'patch', 'delete'] as $metodo) {
            $this->conSesion()->{$metodo}('/app/ganado')->assertStatus(405);
        }
    }

    public function test_lee_datos_por_render_solo_con_get_y_muestra_el_contador(): void
    {
        $this->simularSupabase();
        $this->conSesion()->get('/app')->assertOk()
            ->assertSee('Los Pinos')->assertSee('Número de aplicaciones: 2/10')->assertSee('Faltan 8');
        Http::assertSent(fn ($p) => str_starts_with($p->url(), 'https://vetlink-api.onrender.com/api/datos/rest/v1/') && $p->hasHeader('apikey', 'clave') && $p->hasHeader('Authorization', 'Bearer t'));
        Http::assertNotSent(fn ($p) => $p->method() !== 'GET');
        Http::assertNotSent(fn ($p) => str_contains($p->url(), 'supabase.prueba/rest/v1'));
    }

    public function test_ganado_y_ficha_en_estilo_movil(): void
    {
        $this->simularSupabase();
        $this->conSesion()->get('/app/ganado')->assertOk()->assertSee('Gestionar ganado')->assertSee('BO-1042 · Luna')->assertSee('class="barra"', false);
        $ruta = '/app/ganado/'.self::FICHA;
        $this->get($ruta)->assertOk()->assertSee('Mastitis leve')->assertDontSee('Agua fresca');
        $this->get($ruta.'?seccion=tratamientos')->assertOk()->assertSee('Cefalexina')->assertSee('5 ml');
        $this->get($ruta.'?seccion=reproductivo')->assertOk()->assertSee('Parto registrado');
        $this->get($ruta.'?seccion=cuidados')->assertOk()->assertSee('Agua fresca')->assertDontSee('Mastitis leve');
        $this->get($ruta.'?seccion=prevencion')->assertOk()->assertSee('Resultado: Preñada 60 días');
        foreach (['datos', 'prevencion', 'aplicaciones'] as $seccion) {
            $this->get($ruta.'?seccion='.$seccion)->assertOk();
        }
    }

    public function test_reportes_y_perfil_con_menu_lateral_y_barra_inferior(): void
    {
        $this->simularSupabase();
        $this->conSesion()->get('/app/reportes?periodo=mes')->assertOk()->assertSee('Aplicaciones por semana')->assertSee('class="lateral"', false)->assertSee('class="barra"', false);
        $this->conSesion()->get('/app/perfil')->assertOk()->assertSee('Mis granjas')->assertSee('Los Pinos');
    }

    public function test_filtros_invalidos_se_rechazan(): void
    {
        $this->simularSupabase();
        $this->conSesion()->get('/app/ganado?estado=borrar')->assertRedirect();
        $this->conSesion()->get('/app/reportes?periodo=siglo')->assertRedirect();
    }

    public function test_credenciales_incorrectas_y_correo_invalido(): void
    {
        Http::fake(['supabase.prueba/*' => Http::response(['error' => 'invalid_grant'], 400)]);
        $this->from('/login')->post('/login', ['correo' => 'sofia@ejemplo.com', 'contrasena' => 'mal'])
            ->assertRedirect('/login')->assertSessionHasErrors('correo');
        $this->from('/login')->post('/login', ['correo' => 'no-es-correo', 'contrasena' => 'x'])
            ->assertSessionHasErrors('correo');
        $this->assertNull(session('vetlink'));
    }

    public function test_sin_configuracion_no_muestra_detalles_tecnicos(): void
    {
        config(['vetlink.supabase_url' => '', 'vetlink.supabase_key' => '']);
        $this->from('/login')->followingRedirects()->post('/login', ['correo' => 'sofia@ejemplo.com', 'contrasena' => 'x'])
            ->assertSee('no está disponible por el momento')->assertDontSee('SUPABASE');
    }

    public function test_token_rechazado_vuelve_a_iniciar_sesion(): void
    {
        Http::fake(['vetlink-api.onrender.com/*' => Http::response([], 401)]);
        $this->conSesion()->get('/app')->assertRedirect('/login');
    }

    public function test_descarga_ambos_reportes_pdf_de_la_granja(): void
    {
        $this->simularSupabase();
        foreach (['/app/reportes', '/app/ganado/'.self::FICHA] as $ruta) {
            $respuesta = $this->conSesion()->get($ruta.'?formato=pdf');
            $respuesta->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $respuesta->getContent());
        }
    }

    public function test_ficha_y_pdf_exigen_la_granja_seleccionada_para_cada_rol(): void
    {
        $otra = '44444444-4444-4444-4444-444444444444';
        $rol = 'dueno';
        Http::fake(function ($peticion) use (&$rol, $otra) {
            $tabla = basename(parse_url($peticion->url(), PHP_URL_PATH));
            $granjas = [
                ['id' => self::GRANJA, 'nombre' => 'A', 'confirmada' => true],
                ['id' => $otra, 'nombre' => 'B', 'confirmada' => true],
            ];
            $datos = match ($tabla) {
                'cuentas' => [['activa' => true, 'administrador_tecnico' => $rol === 'administrador']],
                'vinculaciones' => array_map(fn ($g) => ['rol' => $rol, 'granjas' => $g], $granjas),
                'granjas' => $granjas,
                'fichas_bovinas' => [],
            };
            if ($tabla === 'fichas_bovinas') {
                $this->assertSame('eq.'.$otra, $peticion['granja_id']);
            }
            return Http::response($datos);
        });
        foreach (['dueno', 'veterinario', 'trabajador', 'administrador'] as $rol) {
            foreach (['', '?formato=pdf'] as $formato) {
                $this->conSesion()->withSession(['granja' => $otra])
                    ->get('/app/ganado/'.self::FICHA.$formato)->assertNotFound();
            }
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesDeReporte')]
    public function test_reportes_segun_rol(string $rol, bool $granja, bool $animal): void
    {
        $this->simularSupabase($rol);
        $this->conSesion();
        $pagina = $this->get('/app/reportes')->assertStatus($animal ? 200 : 403);
        if ($animal) {
            $pagina->assertSee('Elegir animal');
            $granja ? $pagina->assertSee('Reporte por granja') : $pagina->assertDontSee('Aplicaciones por semana')->assertDontSee('Reporte por granja');
        }
        $this->get('/app/reportes?formato=pdf')->assertStatus($granja ? 200 : 403);
        $ficha = '/app/ganado/'.self::FICHA;
        $vista = $this->get($ficha)->assertOk();
        $animal ? $vista->assertSee('Descargar historial') : $vista->assertDontSee('Descargar historial')->assertDontSee('Generar reportes');
        $this->get($ficha.'?formato=pdf')->assertStatus($animal ? 200 : 403);
    }

    public static function rolesDeReporte(): array
    {
        return [['dueno', true, true], ['administrador', true, true], ['veterinario', true, true], ['trabajador', false, false]];
    }

    public function test_reportes_comparan_con_el_periodo_anterior_y_bajan_a_excel(): void
    {
        $this->simularSupabase();
        $this->conSesion()->get('/app/reportes?periodo=mes')->assertOk()->assertSee('que el período anterior')->assertSee('Descargar en Excel');
        $csv = $this->conSesion()->get('/app/reportes?periodo=mes&formato=excel');
        $csv->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Indicador;Período;"Período anterior";Diferencia', $csv->getContent());
        $this->assertStringContainsString('Cefalexina', $csv->getContent());
    }

    public function test_el_total_viene_de_la_base_cuando_esta_disponible(): void
    {
        Http::fake(['vetlink-api.onrender.com/api/datos/rest/v1/tratamientos*' => Http::response([['id' => self::TRAT, 'ficha_id' => self::FICHA, 'medicamento' => 'Cefalexina', 'dosis' => 5, 'unidad' => 'ml', 'via' => 'Intramuscular', 'frecuencia' => '24 h', 'duracion' => '10 días', 'inicio' => now()->toDateString(), 'fecha_fin' => null, 'anulado' => false, 'retiro' => null, 'total_dosis' => 12]])]);
        $this->simularSupabase();
        $this->conSesion()->get('/app')->assertOk()->assertSee('Número de aplicaciones: 2/12');
        Http::assertSent(fn ($p) => str_contains(urldecode($p->url()), 'total_dosis'));
    }

    public function test_total_de_dosis(): void
    {
        $this->assertSame(10, Dosis::total('24 h', '10 días'));
        $this->assertSame(3, Dosis::total('48 h', '6 días'));
        $this->assertSame(1, Dosis::total('única', null));
        $this->assertNull(Dosis::total('según evolución', '5 días'));
        $this->assertSame(6, Dosis::total('1 mes', '6 meses', '2026-01-15'));
        $this->assertSame(2, Dosis::total('2 meses', '3 meses', '2026-01-15'));
        $this->assertSame(1, Dosis::total('1 mes', '30 días', '2026-01-15'));
        $this->assertSame(90, Dosis::total('24 h', '3 meses', '2026-01-15'));
        $this->assertSame(14, Dosis::total('2 días', '1 mes', '2026-02-01'));
        $this->assertNull(Dosis::total('1 mes', '6 meses'));
        $this->assertSame('2,5', Dosis::numero(2.5));
        $this->assertSame('5', Dosis::numero('5.000'));
    }

    public function test_filtros_reproductivos_etapa_y_contador_coinciden(): void
    {
        $this->simularSupabase();
        $this->conSesion()->get('/app/ganado?etapa=vaca&aptitud=apta&prenez=vacia')
            ->assertOk()->assertSee('BO-1042 · Luna')->assertSee('1 animal');
        foreach (['etapa=ternera', 'aptitud=no_apta', 'prenez=prenada'] as $filtro) {
            $this->conSesion()->get('/app/ganado?'.$filtro)->assertOk()->assertSee('0 animales');
        }
    }

    public function test_rechaza_valores_invalidos_en_los_nuevos_filtros(): void
    {
        $this->simularSupabase();
        foreach (['etapa=otro','aptitud=otra','prenez=otra'] as $filtro) {
            $this->conSesion()->get('/app/ganado?'.$filtro)->assertRedirect();
        }
    }

    public function test_la_web_no_muestra_el_listado_de_avisos(): void
    {
        $this->simularSupabase();
        $this->conSesion()->get('/app')->assertOk()->assertDontSee('Gestión de cuidados diarios')
            ->assertDontSee('Sin prevenciones pendientes.');
    }
}
