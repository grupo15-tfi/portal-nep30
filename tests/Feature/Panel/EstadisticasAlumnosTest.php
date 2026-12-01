<?php

namespace Tests\Feature\Panel;

use App\Actions\Preinscripciones\Preinscribir;
use App\Models\CursoProfesor;
use App\Models\Inscripcion;
use App\Models\Materia;
use App\Models\User;
use App\Queries\EstadisticasDeAlumnos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * #162: estadísticas de alumnos por plan (Inicio del Administrador y del Auditor, y PDF).
 * Datos de DatosDePruebaSeeder: Alumna Uno y Alumno Dos en Peluquería (2026, anual), sin género;
 * una clase dictada (ella presente, él justificado) y un parcial de 8 de ella.
 */
class EstadisticasAlumnosTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function usuario(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function inscripcion(string $email): Inscripcion
    {
        return Inscripcion::where('alumno_id', $this->usuario($email)->id)->firstOrFail();
    }

    private function peluqueria(): array
    {
        return collect(EstadisticasDeAlumnos::de()['planes'])->firstWhere('plan', 'Peluquería');
    }

    /** Una clase dictada de Corte (más nueva que la del seeder) con el estado de un alumno */
    private function clase(string $fecha, string $email, string $estado): void
    {
        $cp = CursoProfesor::where('materia_id', Materia::where('nombre', 'Módulo 1: Corte y peinado')->value('id'))->firstOrFail();
        $clase = DB::table('clases')->insertGetId(['curso_profesor_id' => $cp->id, 'fecha' => $fecha, 'hora_inicio' => '14:00', 'estado' => 'dictada']);
        DB::table('asistencias')->insert(['clase_id' => $clase, 'inscripcion_id' => $this->inscripcion($email)->id, 'estado' => $estado]);
    }

    public function test_cuenta_los_alumnos_del_plan_con_promedio_y_asistencia(): void
    {
        $datos = EstadisticasDeAlumnos::de();
        $p = $this->peluqueria();

        $this->assertSame('2026 · anual', $datos['periodo']['nombre']);
        $this->assertSame(2, $p['total']);
        $this->assertSame(2, $p['sin_dato']);
        $this->assertSame(2, $p['cursando']);
        $this->assertSame(8.0, $p['promedio']);
        $this->assertSame(100.0, $p['asistencia']);   // presente y justificado cuentan
        $this->assertSame(2, $datos['total']['total']);
    }

    public function test_separa_por_genero_y_sin_dato(): void
    {
        $this->usuario('alumno@nep30.test')->update(['genero' => 'mujer']);
        $this->usuario('alumno2@nep30.test')->update(['genero' => 'no_informa']);

        $p = $this->peluqueria();

        $this->assertSame([1, 0, 0, 1], [$p['mujeres'], $p['varones'], $p['x'], $p['sin_dato']]);
    }

    public function test_abandono_con_las_ultimas_clases_ausente_y_sale_si_vuelve(): void
    {
        config(['nep30.abandono_clases' => 2]);
        $this->clase('2026-03-16', 'alumno2@nep30.test', 'ausente');
        $this->clase('2026-03-23', 'alumno2@nep30.test', 'ausente');

        $this->assertSame(1, $this->peluqueria()['abandono']);

        $this->clase('2026-03-30', 'alumno2@nep30.test', 'presente');

        $this->assertSame(0, $this->peluqueria()['abandono']);
    }

    public function test_aprobado_si_acredito_todo_y_desaprobado_si_quedo_libre(): void
    {
        DB::table('inscripcion_materias')->where('inscripcion_id', $this->inscripcion('alumno@nep30.test')->id)
            ->update(['estado' => 'acreditada', 'nota_final' => 8]);
        DB::table('inscripcion_materias')->where('inscripcion_id', $this->inscripcion('alumno2@nep30.test')->id)
            ->limit(1)->update(['estado' => 'libre']);

        $p = $this->peluqueria();

        $this->assertSame([1, 1, 0], [$p['aprobados'], $p['desaprobados'], $p['cursando']]);
    }

    public function test_el_administrador_y_el_auditor_lo_ven_en_el_inicio_y_bajan_el_pdf(): void
    {
        foreach (['administrador' => 'admin', 'auditor' => 'auditor'] as $rol => $prefijo) {
            $usuario = User::factory()->conRol($rol)->create();

            $this->actingAs($usuario)->get(route($prefijo.'.inicio'))->assertOk()
                ->assertSee('Estadísticas de alumnos')->assertSee('Peluquería')->assertSee('Descargar PDF');

            $pdf = $this->actingAs($usuario)->get(route($prefijo.'.estadisticas.pdf'))->assertOk();
            $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        }
    }

    public function test_el_profesor_y_el_alumno_no_lo_ven(): void
    {
        $this->actingAs($this->usuario('profesor@nep30.test'))->get(route('profesor.inicio'))->assertOk()
            ->assertDontSee('Estadísticas de alumnos');
        $this->actingAs($this->usuario('profesor@nep30.test'))->get(route('admin.estadisticas.pdf'))->assertForbidden();
        $this->actingAs($this->usuario('alumno@nep30.test'))->get(route('auditor.estadisticas.pdf'))->assertForbidden();
    }

    public function test_la_preinscripcion_guarda_el_genero_opcional_y_valida_la_lista(): void
    {
        $datos = [
            'curso_id' => DB::table('v_oferta_publica')->where('plan', 'like', '%Informática%')->value('curso_id'),
            'dni' => '40123456', 'apellido' => 'Gómez', 'nombre' => 'María', 'fecha_nacimiento' => '2000-04-15',
            'email' => 'maria@nep30.test', 'telefono' => '3704 123456', 'acepta_privacidad' => true,
        ];

        $this->assertSame('x', Preinscribir::ejecutar([...$datos, 'genero' => 'x'])->genero);
        $this->assertNull(Preinscribir::ejecutar([...$datos, 'dni' => '40123457', 'email' => 'otra@nep30.test'])->genero);

        try {
            Preinscribir::ejecutar([...$datos, 'dni' => '40123458', 'email' => 'tres@nep30.test', 'genero' => 'otro']);
            $this->fail('Tenía que rechazar un género fuera de la lista');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('genero', $e->errors());
        }
    }
}
