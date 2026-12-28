<?php

namespace Tests\Feature\Campus;

use App\Actions\Asistencia\CorregirAsistencia;
use App\Actions\Asistencia\CorregirClase;
use App\Actions\Asistencia\GuardarClase;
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
 *   - Después, solo con la autorización de la dirección (quién autorizó y motivo). El auditor solo ve.
 *   - Las clases siguen la misma regla.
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

    // ---------- Pasada la medianoche, solo con autorización ----------

    public function test_pasada_la_medianoche_sin_autorizacion_no_corrige_ni_el_administrador(): void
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

    private const AUTORIZACION = ['autorizo' => 'Laura Gómez, directora', 'motivo' => 'Era la nota de otro alumno'];

    private function ultimaAuditoria(string $tabla, int $id): array
    {
        $fila = DB::table('auditoria')->where('tabla', $tabla)->where('registro_id', $id)->orderByDesc('id')->first();

        return [json_decode($fila->valores_anteriores, true), json_decode($fila->valores_nuevos, true), $fila];
    }

    public function test_con_autorizacion_el_administrador_corrige_lo_cerrado_y_queda_en_la_auditoria(): void
    {
        $ev = $this->parcial();
        $a = $this->justificado();
        $this->cargadoAyer('evaluaciones', $ev->id);
        $this->cargadoAyer('asistencias', $a->id);
        $this->como('admin@nep30.test');

        GuardarNota::ejecutar($this->datosDe($ev, 6), $ev->fresh(), self::AUTORIZACION);
        CorregirAsistencia::ejecutar($a->fresh(), 'ausente', self::AUTORIZACION);

        [$antes, $ahora, $fila] = $this->ultimaAuditoria('evaluaciones', $ev->id);
        $this->assertEquals([8, 6], [(float) $antes['nota'], (float) $ahora['nota']]);
        $this->assertSame('Laura Gómez, directora', $ahora['autorizo']);
        $this->assertSame('Era la nota de otro alumno', $ahora['motivo_correccion']);
        $this->assertSame($this->usuario('admin@nep30.test')->id, (int) $fila->usuario_id);

        [$antes, $ahora] = $this->ultimaAuditoria('asistencias', $a->id);
        $this->assertSame(['justificado', 'ausente', 'Laura Gómez, directora'], [$antes['estado'], $ahora['estado'], $ahora['autorizo']]);
    }

    public function test_la_autorizacion_no_queda_puesta_para_la_correccion_siguiente(): void
    {
        $ev = $this->parcial();
        $a = $this->justificado();
        $this->cargadoAyer('evaluaciones', $ev->id);
        $this->cargadoAyer('asistencias', $a->id);
        $this->como('admin@nep30.test');

        GuardarNota::ejecutar($this->datosDe($ev, 6), $ev->fresh(), self::AUTORIZACION);
        $this->assertNull(DB::scalar('SELECT @app_autorizo'));
        $this->assertLaBaseRechaza('El registro está cerrado', fn () => DB::table('asistencias')->where('id', $a->id)->update(['estado' => 'ausente']));

        // Tampoco si el cambio falla
        try {
            VentanaDeCorreccion::aplicar(self::AUTORIZACION, fn () => throw new \RuntimeException('falló'));
        } catch (\RuntimeException) {
        }
        $this->assertNull(DB::scalar('SELECT @app_autorizo'));
    }

    public function test_faltando_quien_autorizo_o_el_motivo_se_rechaza(): void
    {
        $ev = $this->parcial();
        $this->cargadoAyer('evaluaciones', $ev->id);
        $this->como('admin@nep30.test');

        $casos = [
            'Escribí quién de la dirección autorizó la corrección.' => ['autorizo' => '  ', 'motivo' => 'Error de carga'],
            'Escribí el motivo de la corrección.'                  => ['autorizo' => 'Laura Gómez', 'motivo' => ''],
        ];
        foreach ($casos as $mensaje => $autorizacion) {
            $this->assertSame($mensaje, $this->errorDe(fn () => GuardarNota::ejecutar($this->datosDe($ev, 6), $ev->fresh(), $autorizacion)));
        }
        $this->assertEquals(8, (float) $ev->fresh()->nota);
    }

    public function test_un_profesor_no_corrige_aunque_haya_autorizacion(): void
    {
        $ev = $this->parcial();
        $this->cargadoAyer('evaluaciones', $ev->id);
        $this->como('profesor@nep30.test');

        $this->assertSame(VentanaDeCorreccion::SOLO_ADMINISTRACION, $this->errorDe(fn () => GuardarNota::ejecutar($this->datosDe($ev, 6), $ev->fresh(), self::AUTORIZACION)));
        DB::statement("SET @app_autorizo = 'x', @app_motivo_correccion = 'x'");
        $this->assertLaBaseRechaza('solo las corrige la administración', fn () => DB::table('evaluaciones')->where('id', $ev->id)->update(['nota' => 6]));
        DB::statement('SET @app_autorizo = NULL, @app_motivo_correccion = NULL');
    }

    public function test_el_mismo_dia_no_se_anota_ninguna_autorizacion(): void
    {
        $this->como('admin@nep30.test');
        $ev = $this->parcial();

        GuardarNota::ejecutar($this->datosDe($ev, 9), $ev, self::AUTORIZACION);

        $this->assertArrayNotHasKey('autorizo', $this->ultimaAuditoria('evaluaciones', $ev->id)[1]);
    }

    // ---------- Las clases ----------

    public function test_el_administrador_corrige_una_clase_suspendida_por_error(): void
    {
        $clase = Clase::findOrFail($this->justificado()->clase_id);
        DB::table('clases')->where('id', $clase->id)->update(['estado' => 'suspendida']);
        $this->como('admin@nep30.test');

        CorregirClase::ejecutar($clase->fresh(), ['fecha' => '2026-03-10', 'tema' => 'Capas', 'estado' => 'dictada']);

        $clase->refresh();
        $this->assertSame(['2026-03-10', 'Capas', 'dictada'], [$clase->fecha->toDateString(), $clase->tema, $clase->estado]);
        $this->assertSame(2, $clase->asistencias()->count());
        [$antes, $ahora] = $this->ultimaAuditoria('clases', $clase->id);
        $this->assertSame(['suspendida', '2026-03-09'], [$antes['estado'], $antes['fecha']]);
        $this->assertSame(['dictada', '2026-03-10'], [$ahora['estado'], $ahora['fecha']]);
    }

    public function test_una_clase_cerrada_pide_autorizacion_y_el_profesor_no_la_corrige(): void
    {
        $clase = Clase::findOrFail($this->justificado()->clase_id);
        $this->cargadoAyer('clases', $clase->id);
        $datos = ['fecha' => '2026-03-09', 'tema' => null, 'estado' => 'suspendida'];

        $this->como('profesor@nep30.test');
        $this->assertSame(VentanaDeCorreccion::SOLO_ADMINISTRACION, $this->errorDe(fn () => CorregirClase::ejecutar($clase->fresh(), $datos, self::AUTORIZACION)));
        $this->assertLaBaseRechaza('solo las corrige la administración', fn () => DB::table('clases')->where('id', $clase->id)->update(['estado' => 'suspendida']));

        $this->como('admin@nep30.test');
        $this->assertSame(VentanaDeCorreccion::CERRADO, $this->errorDe(fn () => CorregirClase::ejecutar($clase->fresh(), $datos)));
        CorregirClase::ejecutar($clase->fresh(), $datos, self::AUTORIZACION);
        $this->assertSame('suspendida', $clase->fresh()->estado);
        $this->assertSame('Laura Gómez, directora', $this->ultimaAuditoria('clases', $clase->id)[1]['autorizo']);
    }

    public function test_una_clase_no_se_pasa_a_una_fecha_futura_ni_repetida(): void
    {
        $clase = Clase::findOrFail($this->justificado()->clase_id);
        Clase::create([...$clase->only('curso_profesor_id', 'hora_inicio', 'hora_fin'), 'fecha' => '2026-03-16', 'estado' => 'dictada']);
        $this->como('admin@nep30.test');

        foreach ([now()->addDay()->toDateString() => 'No se registra una clase con fecha futura.', '2026-03-16' => GuardarClase::REPETIDA] as $fecha => $mensaje) {
            $this->assertSame($mensaje, $this->errorDe(fn () => CorregirClase::ejecutar($clase->fresh(), ['fecha' => $fecha, 'tema' => null, 'estado' => 'dictada'])));
        }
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

    // ---------- Pantalla «Correcciones» ----------

    public function test_solo_el_administrador_entra_a_correcciones(): void
    {
        $this->get(route('admin.correcciones'))->assertRedirect(route('login'));
        foreach (['profesor@nep30.test', 'auditor@nep30.test', 'alumno@nep30.test'] as $email) {
            $this->actingAs($this->usuario($email))->get(route('admin.correcciones'))->assertForbidden();
        }
        $this->actingAs($this->usuario('admin@nep30.test'))->get(route('admin.correcciones'))
            ->assertOk()->assertSee('Correcciones')->assertSee(route('admin.correcciones'));
    }

    public function test_la_pantalla_lista_lo_de_hoy_y_corrige(): void
    {
        $admin = $this->usuario('admin@nep30.test');
        DB::statement('SET @app_usuario_id = ?', [$admin->id]);
        $ev = $this->parcial();
        $a = $this->justificado();

        Livewire::actingAs($admin)->test(Correcciones::class)
            ->assertSee('Clases')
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

    public function test_lo_de_dias_anteriores_se_busca_y_se_corrige_con_autorizacion(): void
    {
        $ev = $this->parcial();
        $this->cargadoAyer('evaluaciones', $ev->id);
        $admin = $this->usuario('admin@nep30.test');
        DB::statement('SET @app_usuario_id = ?', [$admin->id]);
        $esta = fn (bool $si) => fn ($notas) => $notas->contains('id', $ev->id) === $si;

        Livewire::actingAs($admin)->test(Correcciones::class)
            ->assertViewHas('notas', $esta(false))
            ->set('ver', 'anteriores')
            ->assertSee('Elegí un curso, buscá un alumno')->assertViewHas('notas', $esta(false))
            ->set('buscar', 'Alumno Dos')->assertViewHas('notas', $esta(false))
            ->set('buscar', 'Alumna Uno')->assertViewHas('notas', $esta(true))
            ->set('dia', $ev->fecha->copy()->addDay()->format('Y-m-d'))->assertViewHas('notas', $esta(false))
            ->set('dia', $ev->fecha->format('Y-m-d'))->assertViewHas('notas', $esta(true))
            ->call('corregirNota', $ev->id)
            ->assertSet('cerrado', true)->assertSee('Autorización de la dirección')
            ->set('nota', '6')->call('guardar')->assertHasErrors(['autorizo', 'motivo'])
            ->set('autorizo', 'Laura Gómez, directora')->set('motivo', 'Era la nota de otro alumno')
            ->call('guardar')->assertHasNoErrors()->assertSee('Se corrigió la nota');

        $this->assertEquals(6, (float) $ev->fresh()->nota);
    }

    public function test_lo_de_hoy_no_pide_autorizacion_y_la_clase_se_corrige_desde_la_pantalla(): void
    {
        $clase = Clase::findOrFail($this->justificado()->clase_id);
        $admin = $this->usuario('admin@nep30.test');
        DB::statement('SET @app_usuario_id = ?', [$admin->id]);

        Livewire::actingAs($admin)->test(Correcciones::class)
            ->call('corregirClase', $clase->id)
            ->assertSet('cerrado', false)->assertDontSee('Autorización de la dirección')
            ->assertSet('fecha', '2026-03-09')
            ->set('estado', 'suspendida')->call('guardar')->assertHasNoErrors()
            ->assertSee('Se corrigió la clase');

        $this->assertSame('suspendida', $clase->fresh()->estado);
    }

    public function test_la_auditoria_cuenta_quien_autorizo(): void
    {
        $ev = $this->parcial();
        $this->cargadoAyer('evaluaciones', $ev->id);
        $this->como('admin@nep30.test');
        GuardarNota::ejecutar($this->datosDe($ev, 6), $ev->fresh(), self::AUTORIZACION);

        Livewire::actingAs($this->usuario('auditor@nep30.test'))->test(\App\Livewire\Auditoria\Registro::class)
            ->assertSee('lo autorizó Laura Gómez, directora')
            ->assertSee('Era la nota de otro alumno');
    }
}
