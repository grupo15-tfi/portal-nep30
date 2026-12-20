<?php

namespace Tests\Feature\Campus;

use App\Actions\Asistencia\CorregirAsistencia;
use App\Actions\Asistencia\TomarAsistencia;
use App\Actions\Correcciones\VentanaDeCorreccion;
use App\Actions\Notas\GuardarNota;
use App\Livewire\Admin\Correcciones\Index as Correcciones;
use App\Models\Asistencia;
use App\Models\Clase;
use App\Models\Evaluacion;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * #177: límite de corrección de notas y asistencias.
 *   - El profesor solo carga: no corrige, ni siquiera el mismo día.
 *   - El administrador corrige hasta las 23:59 del día de la carga.
 *   - Pasada la medianoche, nadie corrige. El auditor solo ve.
 * Datos de DatosDePruebaSeeder (cargados hoy, al correr el seeder): el parcial con 8 de la Alumna Uno
 * en Corte y peinado, y la clase del 09/03/2026 con la Alumna Uno presente y el Alumno Dos justificado.
 */
class CorreccionesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function usuario(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    /** Inicia sesión y, como el middleware, le dice a la base quién es */
    private function como(?string $email): void
    {
        $usuario = $email ? $this->usuario($email) : null;
        $usuario ? $this->actingAs($usuario) : auth()->logout();
        DB::statement('SET @app_usuario_id = ?', [$usuario?->id]);
    }

    protected function tearDown(): void
    {
        DB::statement('SET @app_usuario_id = NULL');
        parent::tearDown();
    }

    private function parcial(): Evaluacion
    {
        return Evaluacion::where('tipo', 'parcial')->where('nota', 8)->firstOrFail();
    }

    private function justificado(): Asistencia
    {
        return Asistencia::where('estado', 'justificado')->firstOrFail();
    }

    /** Lo pasa a «cargado ayer» sin usuario logueado (como la consola) */
    private function cargadoAyer(string $tabla, int $id): void
    {
        DB::statement('SET @app_usuario_id = NULL');
        DB::table($tabla)->where('id', $id)->update(['created_at' => now()->subDay()]);
    }

    private function errorDe(callable $accion): string
    {
        try {
            $accion();
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->first();
        }

        $this->fail('Se esperaba un error de validación.');
    }

    private function datosDe(Evaluacion $ev, float $nota): array
    {
        return ['inscripcion_materia_id' => $ev->inscripcion_materia_id, 'tipo' => $ev->tipo, 'nota' => $nota, 'fecha' => $ev->fecha->format('Y-m-d')];
    }

    // ---------- El profesor carga, pero no corrige ----------

    public function test_el_profesor_no_corrige_una_nota_ni_el_mismo_dia(): void
    {
        $this->como('profesor@nep30.test');
        $ev = $this->parcial();

        $this->assertSame(VentanaDeCorreccion::SOLO_ADMINISTRACION, $this->errorDe(fn () => GuardarNota::ejecutar($this->datosDe($ev, 9), $ev)));
        $this->assertEquals(8, (float) $ev->fresh()->nota);
    }

    public function test_el_profesor_carga_una_nota_nueva(): void
    {
        $this->como('profesor@nep30.test');
        $ev = $this->parcial();

        $nueva = GuardarNota::ejecutar([...$this->datosDe($ev, 7), 'tipo' => 'trabajo_practico']);

        $this->assertTrue($nueva->exists);
    }

    public function test_el_profesor_no_corrige_una_asistencia_tomada(): void
    {
        $this->como('profesor@nep30.test');
        $a = $this->justificado();

        $error = $this->errorDe(fn () => TomarAsistencia::ejecutar(Clase::findOrFail($a->clase_id), [$a->inscripcion_id => 'ausente']));

        $this->assertSame(VentanaDeCorreccion::SOLO_ADMINISTRACION, $error);
        $this->assertSame('justificado', $a->fresh()->estado);
    }

    // ---------- El administrador corrige el mismo día ----------

    public function test_el_administrador_corrige_una_nota_y_una_asistencia_el_mismo_dia(): void
    {
        $this->como('admin@nep30.test');
        $ev = $this->parcial();
        $a = $this->justificado();

        GuardarNota::ejecutar($this->datosDe($ev, 9.5), $ev);
        CorregirAsistencia::ejecutar($a, 'ausente');

        $this->assertEquals(9.5, (float) $ev->fresh()->nota);
        $this->assertSame('ausente', $a->fresh()->estado);
    }

    // ---------- Pasada la medianoche, nadie ----------

    public function test_pasada_la_medianoche_tampoco_corrige_el_administrador(): void
    {
        $ev = $this->parcial();
        $a = $this->justificado();
        $this->cargadoAyer('evaluaciones', $ev->id);
        $this->cargadoAyer('asistencias', $a->id);
        $this->como('admin@nep30.test');

        $this->assertSame(VentanaDeCorreccion::CERRADO, $this->errorDe(fn () => GuardarNota::ejecutar($this->datosDe($ev, 9), $ev->fresh())));
        $this->assertSame(VentanaDeCorreccion::CERRADO, $this->errorDe(fn () => CorregirAsistencia::ejecutar($a->fresh(), 'ausente')));
        $this->assertEquals(8, (float) $ev->fresh()->nota);
        $this->assertSame('justificado', $a->fresh()->estado);
    }

    public function test_el_auditor_no_corrige(): void
    {
        $this->como('auditor@nep30.test');

        $this->assertSame(VentanaDeCorreccion::SOLO_ADMINISTRACION, $this->errorDe(fn () => CorregirAsistencia::ejecutar($this->justificado(), 'ausente')));
    }

    // ---------- La base lo refuerza ----------

    private function assertLaBaseRechaza(string $mensaje, callable $cambio): void
    {
        try {
            $cambio();
            $this->fail('La base permitió el cambio.');
        } catch (QueryException $e) {
            $this->assertStringContainsString($mensaje, $e->getMessage());
        }
    }

    public function test_la_base_no_deja_corregir_al_profesor(): void
    {
        $ev = $this->parcial();
        $a = $this->justificado();
        $this->como('profesor@nep30.test');

        $this->assertLaBaseRechaza('solo las corrige la administración', fn () => DB::table('evaluaciones')->where('id', $ev->id)->update(['nota' => 9]));
        $this->assertLaBaseRechaza('solo las corrige la administración', fn () => DB::table('asistencias')->where('id', $a->id)->update(['estado' => 'ausente']));
        $this->assertLaBaseRechaza('solo las corrige la administración', fn () => DB::table('evaluaciones')->where('id', $ev->id)->delete());
    }

    public function test_la_base_cierra_lo_cargado_otro_dia_aunque_sea_el_administrador(): void
    {
        $ev = $this->parcial();
        $this->cargadoAyer('evaluaciones', $ev->id);
        $this->como('admin@nep30.test');

        $this->assertLaBaseRechaza('El registro está cerrado', fn () => DB::table('evaluaciones')->where('id', $ev->id)->update(['nota' => 9]));
    }

    public function test_la_base_deja_corregir_al_administrador_el_mismo_dia_y_a_la_consola(): void
    {
        $ev = $this->parcial();

        $this->como('admin@nep30.test');
        DB::table('evaluaciones')->where('id', $ev->id)->update(['nota' => 9]);
        $this->assertEquals(9, (float) $ev->fresh()->nota);

        $this->cargadoAyer('evaluaciones', $ev->id);   // sin usuario: se permite (consola, seeders)
        DB::table('evaluaciones')->where('id', $ev->id)->update(['nota' => 7]);
        $this->assertEquals(7, (float) $ev->fresh()->nota);
    }

    // ---------- Pantalla «Correcciones del día» ----------

    public function test_solo_el_administrador_entra_a_correcciones_del_dia(): void
    {
        $this->get(route('admin.correcciones'))->assertRedirect(route('login'));
        foreach (['profesor@nep30.test', 'auditor@nep30.test', 'alumno@nep30.test'] as $email) {
            $this->actingAs($this->usuario($email))->get(route('admin.correcciones'))->assertForbidden();
        }
        $this->actingAs($this->usuario('admin@nep30.test'))->get(route('admin.correcciones'))
            ->assertOk()->assertSee('Correcciones del día')->assertSee(route('admin.correcciones'));
    }

    public function test_la_pantalla_lista_lo_de_hoy_y_corrige(): void
    {
        $admin = $this->usuario('admin@nep30.test');
        DB::statement('SET @app_usuario_id = ?', [$admin->id]);
        $ev = $this->parcial();
        $a = $this->justificado();

        Livewire::actingAs($admin)->test(Correcciones::class)
            ->assertSee('Notas cargadas hoy')
            ->assertSee('Prueba, Alumna Uno')
            ->call('corregirNota', $ev->id)
            ->assertSet('nota', '8')
            ->set('nota', '9,25')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSee('Se corrigió la nota')
            ->call('corregirAsistencia', $a->id)
            ->assertSet('estado', 'justificado')
            ->set('estado', 'tarde')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSee('Se corrigió la asistencia');

        $this->assertEquals(9.25, (float) $ev->fresh()->nota);
        $this->assertSame('tarde', $a->fresh()->estado);
    }

    public function test_lo_cargado_otro_dia_no_aparece_en_la_pantalla(): void
    {
        $ev = $this->parcial();
        $this->cargadoAyer('evaluaciones', $ev->id);
        $admin = $this->usuario('admin@nep30.test');

        Livewire::actingAs($admin)->test(Correcciones::class)
            ->assertViewHas('notas', fn ($notas) => ! $notas->contains('id', $ev->id))
            ->call('corregirNota', $ev->id)
            ->assertStatus(404);
    }
}
