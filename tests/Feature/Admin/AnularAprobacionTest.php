<?php

namespace Tests\Feature\Admin;

use App\Actions\Alumnos\DarDeAlta;
use App\Actions\Preinscripciones\AnularAprobacion;
use App\Actions\Preinscripciones\AprobarPreinscripcion;
use App\Actions\Preinscripciones\Preinscribir;
use App\Actions\Preinscripciones\RegistrarDocumentacion;
use App\Livewire\Admin\Preinscripciones\Index;
use App\Models\Preinscripcion;
use App\Models\User;
use App\Notifications\AprobacionAnulada;
use App\Notifications\PreinscripcionRechazada;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * #199: anular una preinscripción aprobada que no se dio de alta.
 * Datos de DatosDePruebaSeeder: Aspirante Tres (30000005) pendiente en Informática, con cupo.
 */
class AnularAprobacionTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->admin = User::where('email', 'admin@nep30.test')->firstOrFail();
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        DB::statement('SET @app_usuario_id = NULL');
        parent::tearDown();
    }

    private function pendiente(): Preinscripcion
    {
        return Preinscripcion::where('dni', '30000005')->firstOrFail();
    }

    private function aprobada(bool $conDocumentacion = false): Preinscripcion
    {
        $p = AprobarPreinscripcion::ejecutar($this->pendiente());

        return $conDocumentacion ? RegistrarDocumentacion::ejecutar($p, true, 'Completa')->fresh() : $p;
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

    public function test_anula_una_aprobada_con_motivo_y_avisa_con_su_propio_correo(): void
    {
        $p = AnularAprobacion::ejecutar($this->aprobada(), '  No se presentó  ')->fresh();

        $this->assertSame('rechazada', $p->estado);
        $this->assertSame('No se presentó', $p->observacion);
        $this->assertSame($this->admin->id, $p->revisado_por);

        Notification::assertSentOnDemand(AprobacionAnulada::class, function (AprobacionAnulada $aviso, array $canales, AnonymousNotifiable $a) use ($p) {
            $correo = $aviso->toMail($a);

            return $a->routes['mail'] === $p->email
                && str_contains($correo->subject, 'quedó sin efecto')
                && in_array('Motivo: No se presentó', $correo->introLines, true);
        });
        Notification::assertSentOnDemandTimes(PreinscripcionRechazada::class, 0);
    }

    public function test_el_motivo_es_obligatorio_y_de_hasta_500(): void
    {
        $p = $this->aprobada();

        foreach (['', '   ', str_repeat('a', 501)] as $motivo) {
            $this->assertArrayHasKey('motivo', $this->errores(fn () => AnularAprobacion::ejecutar($p, $motivo)));
        }
        $this->assertSame('aprobada', $p->fresh()->estado);
    }

    public function test_con_la_documentacion_registrada_tambien_se_anula_y_la_limpia(): void
    {
        $p = AnularAprobacion::ejecutar($this->aprobada(conDocumentacion: true), 'No va a cursar')->fresh();

        $this->assertSame('rechazada', $p->estado);
        $this->assertNull($p->documentacion_en);
        $this->assertNull($p->documentacion_por);
        $this->assertNull($p->documentacion_obs);
    }

    public function test_con_el_alta_hecha_no_se_anula_ni_en_la_aplicacion_ni_en_la_base(): void
    {
        $p = $this->aprobada(conDocumentacion: true);
        $inscripcion = DarDeAlta::ejecutar($p);

        $errores = $this->errores(fn () => AnularAprobacion::ejecutar($p, 'Error'));
        $this->assertSame([AnularAprobacion::YA_TIENE_ALTA], $errores['estado']);
        $this->assertSame('activa', $inscripcion->fresh()->estado);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('ya se dio de alta');
        DB::table('preinscripciones')->where('id', $p->id)->update([
            'estado' => 'rechazada', 'observacion' => 'x', 'documentacion_en' => null, 'documentacion_por' => null,
        ]);
    }

    public function test_solo_se_anula_una_aprobada(): void
    {
        $p = $this->pendiente();
        $this->assertArrayHasKey('estado', $this->errores(fn () => AnularAprobacion::ejecutar($p, 'x')));
        $this->assertSame('pendiente', $p->fresh()->estado);

        $anulada = AnularAprobacion::ejecutar($this->aprobada(), 'No se presentó');
        $this->assertArrayHasKey('estado', $this->errores(fn () => AnularAprobacion::ejecutar($anulada, 'otra vez')));
    }

    public function test_la_base_sigue_sin_permitir_otros_cambios_de_una_ya_revisada(): void
    {
        $p = $this->aprobada();
        $intentar = function (string $estado) use ($p) {
            try {
                DB::table('preinscripciones')->where('id', $p->id)->update(['estado' => $estado]);
                $this->fail("La base aceptó pasar a {$estado}");
            } catch (QueryException $e) {
                $this->assertStringContainsString('ya revisada no puede cambiar', $e->getMessage());
            }
        };

        $intentar('pendiente');
        $intentar('en_espera');
        AnularAprobacion::ejecutar($p, 'No se presentó');
        $intentar('aprobada');
        $intentar('pendiente');
    }

    public function test_queda_en_la_auditoria_con_el_estado_anterior_y_el_nuevo(): void
    {
        $p = $this->aprobada();
        DB::statement('SET @app_usuario_id = ?', [$this->admin->id]);

        AnularAprobacion::ejecutar($p, 'No se presentó');

        $fila = DB::table('auditoria')->where('tabla', 'preinscripciones')->where('registro_id', $p->id)->orderByDesc('id')->first();
        $this->assertSame($this->admin->id, (int) $fila->usuario_id);
        $this->assertSame('aprobada', json_decode($fila->valores_anteriores, true)['estado']);
        $this->assertSame('rechazada', json_decode($fila->valores_nuevos, true)['estado']);
        $this->assertSame('No se presentó', json_decode($fila->valores_nuevos, true)['observacion']);
    }

    public function test_despues_de_anularla_se_puede_preinscribir_de_nuevo(): void
    {
        $p = AnularAprobacion::ejecutar($this->aprobada(), 'No se presentó');

        $nueva = Preinscribir::ejecutar([
            'curso_id' => $p->curso_id, 'dni' => $p->dni, 'apellido' => $p->apellido, 'nombre' => $p->nombre,
            'fecha_nacimiento' => $p->fecha_nacimiento->toDateString(), 'email' => $p->email,
            'telefono' => $p->telefono, 'acepta_privacidad' => true,
        ]);

        $this->assertSame('pendiente', $nueva->estado);
    }

    // ── La pantalla ────────────────────────────────────────

    public function test_la_pantalla_la_anula_y_muestra_el_aviso(): void
    {
        $p = $this->aprobada(conDocumentacion: true);

        Livewire::test(Index::class)->set('estado', 'aprobada')
            ->assertSee('Anular aprobación')
            ->call('abrirAnulacion', $p->id)
            ->assertSee('Ya tiene la documentación registrada')
            ->call('anular')->assertHasErrors('motivo')
            ->set('motivo', 'No va a cursar')->call('anular')->assertHasNoErrors()
            ->assertSet('anularId', null)
            ->assertSee('Se anuló la aprobación de');

        $this->assertSame('rechazada', $p->fresh()->estado);
    }

    public function test_el_boton_no_aparece_en_una_pendiente_ni_con_el_alta_hecha(): void
    {
        Livewire::test(Index::class)->assertSee('30000005')->assertDontSee('Anular aprobación');

        DarDeAlta::ejecutar($this->aprobada(conDocumentacion: true));

        Livewire::test(Index::class)->set('estado', 'aprobada')->assertSee('30000005')->assertDontSee('Anular aprobación');
    }

    public function test_un_auditor_no_puede_anular_directamente_en_la_base(): void
    {
        $p = $this->aprobada();
        DB::statement('SET @app_usuario_id = ?', [User::where('email', 'auditor@nep30.test')->value('id')]);

        $this->expectExceptionMessage('solo lectura');
        DB::table('preinscripciones')->where('id', $p->id)->update(['estado' => 'rechazada', 'observacion' => 'x']);
    }
}
