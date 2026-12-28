<?php

namespace Tests\Feature\Campus;

use App\Actions\Correcciones\VentanaDeCorreccion;
use App\Actions\Notas\CerrarModulo;
use App\Actions\Notas\ReabrirModulo;
use App\Livewire\Admin\Correcciones\Index as Correcciones;
use App\Livewire\Alumno\Historial;
use App\Livewire\Auditoria\Registro;
use App\Livewire\Profesor\Notas;
use App\Models\CursoProfesor;
use App\Models\InscripcionMateria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * El profesor cierra un módulo con la nota final (la acción es de #89) y la administración lo reabre
 * si se cerró por error, con la regla de las correcciones (#177).
 * Datos de DatosDePruebaSeeder: Corte y peinado, con Alumna Uno (parcial 8) y Alumno Dos.
 */
class CerrarModuloTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const AUTORIZACION = ['autorizo' => 'Laura Gómez, directora', 'motivo' => 'Se cerró al alumno equivocado'];

    protected function tearDown(): void
    {
        DB::statement('SET @app_usuario_id = NULL');
        parent::tearDown();
    }

    private function como(string $quien): User
    {
        $usuario = User::where('email', "{$quien}@nep30.test")->firstOrFail();
        $this->actingAs($usuario);
        DB::statement('SET @app_usuario_id = ?', [$usuario->id]);

        return $usuario;
    }

    private function corte(): CursoProfesor
    {
        return CursoProfesor::whereHas('profesor', fn ($q) => $q->where('email', 'profesor@nep30.test'))
            ->whereHas('materia', fn ($q) => $q->where('nombre', 'like', '%Corte y peinado%'))->firstOrFail();
    }

    private function modulo(string $alumno = 'alumno'): InscripcionMateria
    {
        $cp = $this->corte();

        return InscripcionMateria::where('materia_id', $cp->materia_id)->whereHas('inscripcion', fn ($q) => $q
            ->where('curso_id', $cp->curso_id)->whereHas('alumno', fn ($a) => $a->where('email', "{$alumno}@nep30.test")))->firstOrFail();
    }

    private function pantalla()
    {
        return Livewire::test(Notas::class, ['cursoProfesor' => $this->corte()]);
    }

    private function cerradoAyer(): InscripcionMateria
    {
        $this->como('profesor');
        $im = CerrarModulo::ejecutar($this->modulo(), 8);
        DB::statement('SET @app_usuario_id = NULL');
        DB::table('inscripcion_materias')->where('id', $im->id)->update(['updated_at' => now()->subDay()]);

        return $im->fresh();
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

    // ── El profesor lo cierra ──────────────────────────────

    public function test_ve_como_va_a_quedar_lo_cierra_y_el_alumno_lo_ve_acreditado(): void
    {
        $this->como('profesor');
        $im = $this->modulo();

        $this->pantalla()->assertSee('Cerrar módulo')
            ->call('abrirCierre', $im->id)->assertSee('Parcial')->assertSee('Asistencia:')
            ->assertDontSee('Va a quedar')
            ->set('nota_final', '7,50')->assertSee('Va a quedar')->assertSee('acreditado')
            ->call('cerrarModulo')->assertHasNoErrors()->assertSet('cierreId', null)
            ->assertSee('con un 7,5: quedó acreditada');

        $im->refresh();
        $this->assertSame(['acreditada', '7.50'], [$im->estado, $im->nota_final]);
        $this->assertTrue($im->fecha_acreditacion->isToday());

        $this->como('alumno');
        Livewire::test(Historial::class)->assertSee('Acreditada')->assertSee('7,5');
    }

    public function test_si_no_acredita_dice_por_que_y_se_puede_cerrar_de_nuevo(): void
    {
        $this->como('profesor');
        $im = $this->modulo();

        $this->pantalla()->call('abrirCierre', $im->id)
            ->set('nota_final', '4')->assertSee('pendiente')->assertSee('la nota no llega a 6')
            ->call('cerrarModulo')->assertSee('quedó pendiente')
            ->call('abrirCierre', $im->id)->set('nota_final', '6')->call('cerrarModulo')->assertHasNoErrors();

        $this->assertSame('acreditada', $im->fresh()->estado);
    }

    public function test_sin_la_asistencia_minima_avisa_y_queda_pendiente(): void
    {
        $im = $this->modulo('alumno2');
        foreach (['2026-03-16', '2026-03-23', '2026-03-30', '2026-04-06'] as $fecha) {
            $clase = DB::table('clases')->insertGetId(['curso_profesor_id' => $this->corte()->id, 'fecha' => $fecha, 'hora_inicio' => '14:00', 'estado' => 'dictada']);
            DB::table('asistencias')->insert(['clase_id' => $clase, 'inscripcion_id' => $im->inscripcion_id, 'estado' => 'ausente']);
        }
        $this->como('profesor');

        $this->pantalla()->call('abrirCierre', $im->id)->set('nota_final', '9')
            ->assertSee('la asistencia no llega al 80 %')->assertDontSee('la nota no llega')
            ->call('cerrarModulo')->assertHasNoErrors();

        $this->assertSame('pendiente', $im->fresh()->estado);
    }

    public function test_notas_que_no_van_y_modulo_ajeno(): void
    {
        $this->como('profesor');
        $im = $this->modulo();

        foreach (['', 'ocho', '0', '11', '7,555'] as $mala) {
            $this->pantalla()->call('abrirCierre', $im->id)->set('nota_final', $mala)->assertDontSee('Va a quedar <strong>acreditado', false)
                ->call('cerrarModulo')->assertHasErrors('nota_final');
        }
        $this->assertSame('cursando', $im->fresh()->estado);

        $ajeno = InscripcionMateria::where('materia_id', '<>', $this->corte()->materia_id)->firstOrFail();
        $this->pantalla()->call('abrirCierre', $ajeno->id)->assertNotFound();
    }

    public function test_acreditado_o_con_la_inscripcion_de_baja_no_se_cierra(): void
    {
        $this->como('profesor');
        $im = CerrarModulo::ejecutar($this->modulo(), 8);
        $this->pantalla()->assertDontSeeHtml("abrirCierre({$im->id})")->assertSeeHtml("abrirCierre({$this->modulo('alumno2')->id})");

        $otro = $this->modulo('alumno2');
        DB::statement('SET @app_usuario_id = NULL');
        $otro->inscripcion->update(['estado' => 'baja', 'fecha_baja' => today()]);
        $this->assertSame(['La inscripción de este alumno no está activa.'], $this->errores(fn () => CerrarModulo::ejecutar($otro->fresh(), 8))['nota_final']);
    }

    // ── La administración lo reabre ────────────────────────

    public function test_el_mismo_dia_se_reabre_sin_autorizacion_y_el_profesor_lo_cierra_de_nuevo(): void
    {
        $this->como('profesor');
        $im = CerrarModulo::ejecutar($this->modulo(), 8);
        $this->assertSame([VentanaDeCorreccion::SOLO_ADMINISTRACION], $this->errores(fn () => ReabrirModulo::ejecutar($im))['correccion']);

        $this->como('admin');
        Livewire::test(Correcciones::class)->assertSee('Módulos cerrados')
            ->call('reabrirModulo', $im->id)->assertSet('cerrado', false)->assertDontSee('Autorización de la dirección')
            ->call('guardar')->assertHasNoErrors()->assertSee('Se reabrió el módulo');

        $im->refresh();
        $this->assertSame(['cursando', null, null], [$im->estado, $im->nota_final, $im->fecha_acreditacion]);
        $this->assertSame(1, $im->evaluaciones()->count());

        $this->como('profesor');
        $this->assertSame('acreditada', CerrarModulo::ejecutar($im, 6)->estado);
    }

    public function test_otro_dia_pide_autorizacion_y_la_auditoria_la_cuenta(): void
    {
        $im = $this->cerradoAyer();
        $this->como('admin');

        $this->assertSame([VentanaDeCorreccion::CERRADO], $this->errores(fn () => ReabrirModulo::ejecutar($im))['correccion']);

        Livewire::test(Correcciones::class)->assertViewHas('modulos', fn ($m) => ! $m->contains('id', $im->id))
            ->set('ver', 'anteriores')->set('buscar', 'Alumna Uno')->assertViewHas('modulos', fn ($m) => $m->contains('id', $im->id))
            ->call('reabrirModulo', $im->id)->assertSee('Autorización de la dirección')
            ->call('guardar')->assertHasErrors(['autorizo', 'motivo'])
            ->set('autorizo', self::AUTORIZACION['autorizo'])->set('motivo', self::AUTORIZACION['motivo'])
            ->call('guardar')->assertHasNoErrors();

        $this->assertSame('cursando', $im->fresh()->estado);
        $nuevos = json_decode(DB::table('auditoria')->where('tabla', 'inscripcion_materias')->where('registro_id', $im->id)->orderByDesc('id')->value('valores_nuevos'), true);
        $this->assertSame([self::AUTORIZACION['autorizo'], self::AUTORIZACION['motivo']], [$nuevos['autorizo'], $nuevos['motivo_correccion']]);

        $this->como('auditor');
        Livewire::test(Registro::class)->assertSee('Módulo reabierto')->assertSee('con un 8')->assertSee('lo autorizó Laura Gómez, directora');
    }

    public function test_un_modulo_en_curso_no_se_reabre(): void
    {
        $this->como('admin');
        $im = $this->modulo();
        DB::table('inscripcion_materias')->where('id', $im->id)->update(['updated_at' => now()]);

        $this->assertSame(['Este módulo no está cerrado.'], $this->errores(fn () => ReabrirModulo::ejecutar($im->fresh()))['correccion']);
    }
}
