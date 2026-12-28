<?php

namespace Tests\Feature\Campus;

use App\Actions\Observaciones\RegistrarObservacion;
use App\Actions\Observaciones\ResponderObservacion;
use App\Livewire\Admin\Observaciones\Index as ObservacionesAdmin;
use App\Livewire\Auditor\Observaciones as ObservacionesAuditor;
use App\Livewire\Auditoria\Registro;
use App\Models\Curso;
use App\Models\Observacion;
use App\Models\User;
use App\Notifications\ObservacionNueva;
use App\Notifications\ObservacionRespondida;
use App\Queries\CampanitaDeObservaciones;
use App\Queries\InicioDelPanel;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * #200: observaciones del Auditor, con respuesta del Administrador, campanita y correos.
 * Usuarios de DatosDePruebaSeeder: auditor@, admin@, profesor@ y alumno@nep30.test.
 */
class ObservacionesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const DETALLE = 'No hay clases cargadas en Corte desde el 24/02. Pido que se revise.';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    protected function tearDown(): void
    {
        DB::statement('SET @app_usuario_id = NULL, @app_ip = NULL');
        parent::tearDown();
    }

    private function usuario(string $quien): User
    {
        return User::where('email', "{$quien}@nep30.test")->firstOrFail();
    }

    /** Sesión iniciada en la aplicación y también en la base, como hace ContextoAuditoria */
    private function como(User|string $quien): User
    {
        $usuario = is_string($quien) ? $this->usuario($quien) : $quien;
        $this->actingAs($usuario);
        DB::statement('SET @app_usuario_id = ?', [$usuario->id]);

        return $usuario;
    }

    private function observacion(array $datos = []): Observacion
    {
        $this->como('auditor');

        return RegistrarObservacion::ejecutar(['asunto' => 'Asistencia sin cargar', 'curso_id' => null, 'detalle' => self::DETALLE, ...$datos]);
    }

    private function respondida(): Observacion
    {
        $o = $this->observacion();
        $this->como('admin');

        return ResponderObservacion::ejecutar($o, 'Se consultó al profesor y se regulariza.');
    }

    private function errores(callable $accion): array
    {
        try {
            $accion();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Se esperaba un error de validación.');
    }

    private function assertLaBaseRechaza(string $mensaje, callable $cambio): void
    {
        try {
            $cambio();
        } catch (QueryException $e) {
            $this->assertStringContainsString($mensaje, $e->getMessage());

            return;
        }
        $this->fail("La base lo permitió. Se esperaba: {$mensaje}");
    }

    // ── Registrar y responder ──────────────────────────────

    public function test_el_auditor_la_registra_con_o_sin_curso_y_se_avisa_a_los_administradores_activos(): void
    {
        $inactivo = User::factory()->conRol('administrador')->create(['activo' => false]);
        $curso = Curso::firstOrFail();

        $o = $this->observacion(['asunto' => '  Asistencia sin cargar  ', 'curso_id' => (string) $curso->id]);

        $this->assertSame(['Asistencia sin cargar', 'pendiente', $curso->id, $this->usuario('auditor')->id], [$o->asunto, $o->fresh()->estado, $o->fresh()->curso_id, $o->autor_id]);
        $this->assertSame('General', $this->observacion(['curso_id' => ''])->fresh()->nombreDelCurso());
        Notification::assertSentToTimes($this->usuario('admin'), ObservacionNueva::class, 2);
        Notification::assertNotSentTo([$inactivo, $this->usuario('auditor'), $this->usuario('profesor')], ObservacionNueva::class);
    }

    public function test_los_datos_se_validan_en_espanol(): void
    {
        $this->como('auditor');

        $errores = $this->errores(fn () => RegistrarObservacion::ejecutar(['asunto' => ' ', 'detalle' => '']));
        $this->assertSame(['Escribí el asunto.'], $errores['asunto']);
        $this->assertSame(['Contá qué encontraste.'], $errores['detalle']);

        foreach ([['asunto' => 'abcd'], ['asunto' => str_repeat('a', 151)], ['detalle' => 'corto'], ['detalle' => str_repeat('a', 2001)], ['curso_id' => 999999]] as $malo) {
            $this->assertSame(array_keys($malo), array_keys($this->errores(fn () => $this->observacion($malo))));
        }
        $this->assertSame(0, Observacion::count());
    }

    public function test_solo_el_auditor_registra_y_solo_el_administrador_responde(): void
    {
        $o = $this->observacion();

        foreach (['admin', 'profesor', 'alumno'] as $rol) {
            $this->como($rol);
            $this->assertArrayHasKey('observacion', $this->errores(fn () => RegistrarObservacion::ejecutar(['asunto' => 'Un asunto', 'detalle' => self::DETALLE])));
        }
        foreach (['auditor', 'profesor', 'alumno'] as $rol) {
            $this->como($rol);
            $this->assertArrayHasKey('observacion', $this->errores(fn () => ResponderObservacion::ejecutar($o, 'Una respuesta')));
        }
        $this->assertSame('pendiente', $o->fresh()->estado);
    }

    public function test_el_administrador_responde_una_sola_vez_y_se_avisa_al_autor(): void
    {
        $o = $this->respondida()->fresh();

        $this->assertSame(['resuelta', $this->usuario('admin')->id], [$o->estado, $o->respondida_por]);
        $this->assertNotNull($o->respondida_en);
        $this->assertNull($o->leida_en);
        Notification::assertSentToTimes($this->usuario('auditor'), ObservacionRespondida::class, 1);

        $this->assertSame([ResponderObservacion::YA_RESPONDIDA], $this->errores(fn () => ResponderObservacion::ejecutar($o, 'Otra respuesta'))['observacion']);
        $this->assertSame('Se consultó al profesor y se regulariza.', $o->fresh()->respuesta);

        $otra = $this->observacion();
        $this->como('admin');
        foreach (['', '   ', 'ok', str_repeat('a', 2001)] as $mala) {
            $this->assertArrayHasKey('respuesta', $this->errores(fn () => ResponderObservacion::ejecutar($otra, $mala)));
        }
    }

    public function test_los_correos_no_incluyen_el_contenido(): void
    {
        $o = $this->respondida();

        foreach ([[$this->usuario('admin'), new ObservacionNueva(), 'admin.observaciones'], [$this->usuario('auditor'), new ObservacionRespondida(), 'auditor.observaciones']] as [$quien, $aviso, $ruta]) {
            $html = (string) $aviso->toMail($quien)->render();
            $this->assertStringContainsString(route($ruta), $html);
            foreach ([$o->asunto, 'Corte', 'consultó'] as $privado) {
                $this->assertStringNotContainsString($privado, $html);
            }
        }
    }

    public function test_si_el_correo_falla_se_guarda_igual_y_el_log_no_tiene_datos_personales(): void
    {
        $this->mock(Dispatcher::class, fn ($m) => $m->shouldReceive('send')->andThrow(new \RuntimeException('SMTP caído para admin@nep30.test')));
        Log::spy();

        $o = $this->observacion();
        $this->como('admin');
        ResponderObservacion::ejecutar($o, 'Se consultó al profesor.');

        $this->assertSame('resuelta', $o->fresh()->estado);
        Log::shouldHaveReceived('warning')->withArgs(fn ($texto, $datos) => ! str_contains($texto.json_encode($datos), '@'));
    }

    // ── La base ────────────────────────────────────────────

    public function test_nadie_cambia_el_texto_original_ni_la_borra(): void
    {
        $o = $this->observacion();
        $fila = fn () => DB::table('observaciones')->where('id', $o->id);

        foreach (['auditor', 'admin', null] as $quien) {
            $quien ? $this->como($quien) : DB::statement('SET @app_usuario_id = NULL');
            foreach (['asunto' => 'ASISTENCIA sin cargar', 'detalle' => 'Otro detalle distinto', 'curso_id' => Curso::value('id'), 'created_at' => '2020-01-01', 'autor_id' => $this->usuario('admin')->id] as $campo => $valor) {
                $this->assertLaBaseRechaza('no se puede modificar', fn () => $fila()->update([$campo => $valor]));
            }
            $this->assertLaBaseRechaza('no se borran', fn () => $fila()->delete());
        }
    }

    public function test_la_base_controla_quien_registra_y_quien_responde(): void
    {
        $auditor = $this->usuario('auditor');
        $nueva = ['autor_id' => $auditor->id, 'asunto' => 'Un asunto', 'detalle' => self::DETALLE, 'created_at' => now()];

        foreach (['admin', 'profesor', 'alumno'] as $rol) {
            $this->como($rol);
            $this->assertLaBaseRechaza('Solo el Auditor registra', fn () => DB::table('observaciones')->insert($nueva));
        }
        $this->como('auditor');
        $this->assertLaBaseRechaza('Solo el Auditor registra', fn () => DB::table('observaciones')->insert([...$nueva, 'autor_id' => $this->usuario('admin')->id]));

        $o = $this->observacion();
        $respuesta = fn (User $u) => ['estado' => 'resuelta', 'respuesta' => 'Una respuesta', 'respondida_por' => $u->id, 'respondida_en' => now()];
        $this->assertLaBaseRechaza('Solo un Administrador responde', fn () => DB::table('observaciones')->where('id', $o->id)->update($respuesta($auditor)));
        $this->como('admin');
        $this->assertLaBaseRechaza('Solo un Administrador responde', fn () => DB::table('observaciones')->where('id', $o->id)->update($respuesta($auditor)));
        $this->assertLaBaseRechaza('chk_obs_resuelta', fn () => DB::table('observaciones')->where('id', $o->id)->update(['estado' => 'resuelta', 'respondida_por' => auth()->id()]));
        DB::table('observaciones')->where('id', $o->id)->update($respuesta($this->usuario('admin')));
        $this->assertLaBaseRechaza('ya fue respondida', fn () => DB::table('observaciones')->where('id', $o->id)->update(['respuesta' => 'Cambiada']));
        $this->assertLaBaseRechaza('ya fue respondida', fn () => DB::table('observaciones')->where('id', $o->id)->update(['estado' => 'pendiente']));
    }

    public function test_la_lectura_la_marca_solo_su_autor_y_una_vez(): void
    {
        $o = $this->respondida();
        $leer = fn ($cuando) => DB::table('observaciones')->where('id', $o->id)->update(['leida_en' => $cuando]);

        $this->assertLaBaseRechaza('la marca su autor', fn () => $leer(now()));
        $this->como('auditor');
        $leer(now());
        $this->assertLaBaseRechaza('una sola vez', fn () => $leer(now()->addHour()));
        $this->assertLaBaseRechaza('una sola vez', fn () => $leer(null));
    }

    public function test_la_auditoria_registra_el_alta_y_la_respuesta_sin_el_contenido(): void
    {
        $o = $this->respondida();
        $this->como('auditor');
        Livewire::test(ObservacionesAuditor::class)->call('ver', $o->id);   // leerla no se registra

        $filas = DB::table('auditoria')->where('tabla', 'observaciones')->where('registro_id', $o->id)->orderBy('id')->get();
        $this->assertSame(['alta', 'modificacion'], $filas->pluck('accion')->all());
        $this->assertSame([$this->usuario('auditor')->id, $this->usuario('admin')->id], $filas->pluck('usuario_id')->map(fn ($id) => (int) $id)->all());
        $this->assertStringNotContainsString('Corte', $filas->toJson());
        $this->assertStringNotContainsString('profesor', $filas->toJson());

        Livewire::test(Registro::class)->set('tabla', 'observaciones')
            ->assertSee('envió una observación: «Asistencia sin cargar».')
            ->assertSee('respondió la observación «Asistencia sin cargar» y la marcó como resuelta.');
    }

    // ── Pantallas y permisos ───────────────────────────────

    public function test_quien_entra_a_cada_pantalla(): void
    {
        foreach (['admin' => 'admin.observaciones', 'auditor' => 'auditor.observaciones'] as $dueno => $ruta) {
            auth()->logout();
            $this->get(route($ruta))->assertRedirect(route('login'));
            foreach (['admin', 'auditor', 'profesor', 'alumno'] as $rol) {
                $respuesta = $this->actingAs($this->usuario($rol))->get(route($ruta));
                $rol === $dueno ? $respuesta->assertOk()->assertSee('Observaciones') : $respuesta->assertForbidden();
            }
        }

        $this->actingAs($this->usuario('auditor'));
        Livewire::test(ObservacionesAdmin::class)->assertForbidden();
        $this->actingAs($this->usuario('admin'));
        Livewire::test(ObservacionesAuditor::class)->assertForbidden();
    }

    public function test_el_auditor_la_envia_desde_la_pantalla_y_solo_ve_las_suyas(): void
    {
        $otro = User::factory()->conRol('auditor')->create();
        $this->como($otro);
        $ajena = RegistrarObservacion::ejecutar(['asunto' => 'La de otro auditor', 'detalle' => self::DETALLE]);

        $this->como('auditor');
        Livewire::test(ObservacionesAuditor::class)
            ->assertDontSee('La de otro auditor')
            ->call('escribir')->assertSee('Contá qué encontraste, dónde y en qué fecha')->assertSee('Una vez enviada no se puede modificar ni borrar')
            ->call('enviar')->assertHasErrors(['asunto', 'detalle'])->assertSet('nueva', true)
            ->set('asunto', 'Notas sin cargar')->set('detalle', '<b>Falta</b> cargar las notas')
            ->call('enviar')->assertHasNoErrors()->assertSet('nueva', false)
            ->assertSee('Se envió la observación')->assertSee('Notas sin cargar')->assertSee('General')
            ->call('ver', Observacion::where('asunto', 'Notas sin cargar')->value('id'))
            ->assertSee('<b>Falta</b> cargar')->assertDontSee('<b>Falta</b>', false)     // se ve como texto
            ->assertSee('Todavía no la respondieron')
            ->set('estado', 'resuelta')->assertSee('No hay observaciones con ese estado');

        Livewire::test(ObservacionesAuditor::class)->call('ver', $ajena->id)->assertNotFound();
    }

    public function test_el_administrador_responde_desde_la_pantalla(): void
    {
        $curso = Curso::firstOrFail();
        $vieja = $this->observacion(['asunto' => 'La primera', 'curso_id' => $curso->id]);
        $nueva = $this->observacion(['asunto' => 'La segunda']);
        $this->como('admin');

        Livewire::test(ObservacionesAdmin::class)
            ->assertSeeInOrder(['La primera', 'La segunda'])
            ->set('cursoId', 'general')->assertDontSee('La primera')->assertSee('La segunda')
            ->set('cursoId', (string) $curso->id)->assertSee('La primera')->assertDontSee('La segunda')
            ->set('cursoId', '')
            ->call('ver', $vieja->id)->assertSee(self::DETALLE)->assertSee($this->usuario('auditor')->nombreCompleto())
            ->call('responder')->assertHasErrors('respuesta')
            ->set('respuesta', 'Se regulariza esta semana')->call('responder')->assertHasNoErrors()
            ->assertDispatched('observaciones-total', total: 1)
            ->assertSee('Se guardó la respuesta')
            ->assertSeeInOrder(['La segunda', 'La primera'])                // las resueltas van después
            ->call('ver', $vieja->id)->assertSee('Se regulariza esta semana')->assertDontSee('Responder y marcar');

        // Otro administrador la respondió mientras esta ventana estaba abierta
        $pantalla = Livewire::test(ObservacionesAdmin::class)->call('ver', $nueva->id)->set('respuesta', 'Mi respuesta');
        ResponderObservacion::ejecutar($nueva, 'La del otro administrador');
        $pantalla->call('responder')->assertSee(ResponderObservacion::YA_RESPONDIDA)->assertSee('La del otro administrador');
    }

    // ── Campanita ──────────────────────────────────────────

    public function test_la_campanita_cuenta_lo_de_cada_uno_y_baja_cuando_corresponde(): void
    {
        $cuantas = fn (string $quien) => CampanitaDeObservaciones::cuantas($this->usuario($quien));
        $o = $this->observacion();
        $this->assertSame([1, 0, null, null], array_map($cuantas, ['admin', 'auditor', 'profesor', 'alumno']));

        $this->como('admin');
        Livewire::test(ObservacionesAdmin::class)->call('ver', $o->id);
        $this->assertSame(1, $cuantas('admin'), 'leerla no la baja');

        ResponderObservacion::ejecutar($o, 'Se consultó al profesor.');
        $this->assertSame([0, 1], array_map($cuantas, ['admin', 'auditor']));

        $this->como('auditor');
        Livewire::test(ObservacionesAuditor::class)->assertSee('Respuesta nueva')
            ->call('ver', $o->id)->assertSee('Se consultó al profesor.')->assertDontSee('Respuesta nueva')
            ->assertDispatched('observaciones-total', total: 0);
        $this->assertSame(0, $cuantas('auditor'));
        $leida = $o->fresh()->leida_en;
        Livewire::test(ObservacionesAuditor::class)->call('ver', $o->id);
        $this->assertEquals($leida, $o->fresh()->leida_en);
    }

    public function test_la_campanita_y_la_tarjeta_se_ven_en_el_panel(): void
    {
        $this->observacion();

        $this->actingAs($this->usuario('admin'))->get(route('admin.inicio'))
            ->assertSee('data-campanita', false)->assertSee('Observaciones: 1 pendiente<', false)
            ->assertSee('Observaciones pendientes');
        $this->assertSame(1, collect(InicioDelPanel::para($this->usuario('admin'))['tarjetas'])->firstWhere('titulo', 'Observaciones pendientes')['valor']);
        $this->actingAs($this->usuario('auditor'))->get(route('auditor.inicio'))->assertSee('Observaciones: nada nuevo<', false);
        foreach (['profesor', 'alumno'] as $rol) {
            $this->actingAs($this->usuario($rol))->get(route("{$rol}.inicio"))->assertDontSee('data-campanita', false);
        }

        $html = fn (int $n) => (string) $this->blade('<x-campanita :cuantas="$n" ruta="admin.observaciones" singular="pendiente" plural="pendientes" />', compact('n'));
        $this->assertStringContainsString('>99+</span>', $html(100));
        $this->assertStringContainsString('>99</span>', $html(99));
        $this->assertStringContainsString('></span>', $html(0));
    }
}
