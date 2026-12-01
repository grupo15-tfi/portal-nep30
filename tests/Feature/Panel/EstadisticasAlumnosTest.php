<?php

namespace Tests\Feature\Panel;

use App\Actions\Preinscripciones\Preinscribir;
use App\Livewire\Auditor\EstadisticasAlumnos as Pantalla;
use App\Models\CursoProfesor;
use App\Models\Inscripcion;
use App\Models\Materia;
use App\Models\User;
use App\Queries\EstadisticasAlumnos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * #162: estadísticas de alumnos por carrera (Inicio del Auditor y del Administrador, y PDF).
 * Datos de DatosDePruebaSeeder: Alumna Uno y Alumno Dos en Peluquería (Sede Central (prueba), 2026 anual), sin género;
 * una clase dictada de Corte (ella presente, él justificado).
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

    private function periodo(): int
    {
        return EstadisticasAlumnos::periodoPorDefecto();
    }

    private function peluqueria(?int $sede = null): ?array
    {
        return collect(EstadisticasAlumnos::porPlan($this->periodo(), $sede))->firstWhere('plan', 'Peluquería');
    }

    /** Una clase dictada de Corte (más nueva que la del seeder) con el estado de un alumno */
    private function clase(string $fecha, string $email, string $estado): void
    {
        $cp = CursoProfesor::where('materia_id', Materia::where('nombre', 'Módulo 1: Corte y peinado')->value('id'))->firstOrFail();
        $clase = DB::table('clases')->insertGetId(['curso_profesor_id' => $cp->id, 'fecha' => $fecha, 'hora_inicio' => '14:00', 'estado' => 'dictada']);
        DB::table('asistencias')->insert(['clase_id' => $clase, 'inscripcion_id' => $this->inscripcion($email)->id, 'estado' => $estado]);
    }

    public function test_una_fila_por_carrera_con_las_claves_del_contrato_y_el_total(): void
    {
        $p = $this->peluqueria();

        foreach (['plan_id', 'plan', 'varones', 'mujeres', 'sin_dato', 'total', 'aprobados', 'desaprobados', 'abandono', 'cursando', 'promedio', 'asistencia'] as $clave) {
            $this->assertArrayHasKey($clave, $p);
        }
        $this->assertSame([2, 2, 2], [$p['total'], $p['sin_dato'], $p['cursando']]);
        $this->assertNull($p['promedio']);              // todavía no hay notas finales
        $this->assertSame(100.0, $p['asistencia']);     // presente y justificado
        $this->assertSame('Total', EstadisticasAlumnos::total($this->periodo())['plan']);
        $this->assertSame(2, EstadisticasAlumnos::total($this->periodo())['total']);
    }

    public function test_totales_con_aprobados_desaprobados_abandono_y_sin_dato_de_genero(): void
    {
        config(['nep30.abandono_clases' => 2]);
        $this->usuario('alumno@nep30.test')->update(['genero' => 'mujer']);   // el alumno 2 queda sin dato
        DB::table('inscripcion_materias')->where('inscripcion_id', $this->inscripcion('alumno@nep30.test')->id)
            ->update(['estado' => 'acreditada', 'nota_final' => 8]);
        $this->clase('2026-03-16', 'alumno2@nep30.test', 'ausente');
        $this->clase('2026-03-23', 'alumno2@nep30.test', 'ausente');

        $p = $this->peluqueria();

        $this->assertSame([1, 0, 1], [$p['mujeres'], $p['varones'], $p['sin_dato']]);
        $this->assertSame([1, 0, 1, 0], [$p['aprobados'], $p['desaprobados'], $p['abandono'], $p['cursando']]);
        $this->assertSame(8.0, $p['promedio']);         // promedio de las notas finales

        DB::table('inscripcion_materias')->where('inscripcion_id', $this->inscripcion('alumno2@nep30.test')->id)
            ->limit(1)->update(['estado' => 'pendiente', 'nota_final' => 4]);
        $this->clase('2026-03-30', 'alumno2@nep30.test', 'presente');   // vuelve: deja de ser abandono

        $p = $this->peluqueria();
        $this->assertSame([1, 1, 0], [$p['aprobados'], $p['desaprobados'], $p['abandono']]);
        $this->assertSame(6.7, $p['promedio']);         // (8 + 8 + 4) / 3
    }

    public function test_el_abandono_es_con_faltas_seguidas_y_no_con_faltas_salteadas(): void
    {
        config(['nep30.abandono_clases' => 3]);
        foreach (['2026-03-16' => 'ausente', '2026-03-23' => 'presente', '2026-03-30' => 'ausente',
                  '2026-04-06' => 'justificado', '2026-04-13' => 'ausente', '2026-04-20' => 'ausente'] as $fecha => $estado) {
            $this->clase($fecha, 'alumno2@nep30.test', $estado);
        }

        $this->assertSame(0, $this->peluqueria()['abandono']);   // 5 faltas, pero salteadas: las últimas seguidas son 2

        $this->clase('2026-04-27', 'alumno2@nep30.test', 'ausente');

        $this->assertSame(1, $this->peluqueria()['abandono']);   // ahora sí: 3 seguidas
    }

    public function test_filtra_por_sede(): void
    {
        $sedes = EstadisticasAlumnos::sedes($this->periodo());
        $central = array_search('Sede Central (prueba)', $sedes, true);
        $otra = collect($sedes)->keys()->first(fn ($id) => $id !== $central);

        $this->assertSame(2, $this->peluqueria($central)['total']);
        $this->assertNull($otra ? $this->peluqueria($otra) : null);
    }

    public function test_el_auditor_y_el_administrador_lo_ven_en_el_inicio_y_bajan_el_pdf_sin_datos_personales(): void
    {
        foreach (['administrador' => 'admin', 'auditor' => 'auditor'] as $rol => $prefijo) {
            $usuario = User::factory()->conRol($rol)->create();

            $this->actingAs($usuario)->get(route($prefijo.'.inicio'))->assertOk()
                ->assertSee('Estadísticas de alumnos')->assertSee('Peluquería')->assertSee('Descargar PDF')
                ->assertDontSee('Prueba, Alumna Uno')->assertDontSee('30000001');

            $pdf = $this->actingAs($usuario)->get(route($prefijo.'.estadisticas.pdf', ['periodo' => $this->periodo()]))->assertOk();
            $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        }

        // La vista del PDF solo recibe cantidades: no aparecen nombres ni DNI
        $html = view('pdf.estadisticas', [
            'planes' => EstadisticasAlumnos::porPlan($this->periodo()), 'total' => EstadisticasAlumnos::total($this->periodo()),
            'abandono' => 5, 'filtros' => 'Período 2026 · anual · Todas las sedes', 'emitido' => now(),
        ])->render();
        $this->assertStringContainsString('Peluquería', $html);
        $this->assertStringNotContainsString('Alumna Uno', $html);
        $this->assertStringNotContainsString('30000001', $html);
    }

    public function test_el_profesor_y_el_alumno_reciben_403(): void
    {
        $this->actingAs($this->usuario('profesor@nep30.test'))->get(route('profesor.inicio'))->assertOk()
            ->assertDontSee('Estadísticas de alumnos');
        $this->actingAs($this->usuario('profesor@nep30.test'))->get(route('admin.estadisticas.pdf'))->assertForbidden();
        $this->actingAs($this->usuario('alumno@nep30.test'))->get(route('auditor.estadisticas.pdf'))->assertForbidden();
    }

    public function test_la_pantalla_cambia_con_los_filtros_y_avisa_si_no_hay_datos(): void
    {
        $vacio = DB::table('periodos_lectivos')->insertGetId([
            'anio' => 2025, 'cuatrimestre' => null, 'fecha_inicio' => '2025-03-01', 'fecha_fin' => '2025-12-15', 'estado' => 'cerrado',
        ]);

        Livewire::actingAs(User::factory()->conRol('auditor')->create())
            ->test(Pantalla::class, ['rutaPdf' => 'auditor.estadisticas.pdf'])
            ->assertSee('Peluquería')
            ->set('periodoId', $vacio)
            ->assertSee('Todavía no hay datos para este período.')
            ->assertDontSee('Descargar PDF');
    }

    public function test_la_preinscripcion_funciona_con_y_sin_genero(): void
    {
        $datos = [
            'curso_id' => DB::table('v_oferta_publica')->where('plan', 'like', '%Informática%')->value('curso_id'),
            'dni' => '40123456', 'apellido' => 'Gómez', 'nombre' => 'María', 'fecha_nacimiento' => '2000-04-15',
            'email' => 'maria@nep30.test', 'telefono' => '3704 123456', 'acepta_privacidad' => true,
        ];

        $this->assertSame('no_informa', Preinscribir::ejecutar([...$datos, 'genero' => 'no_informa'])->genero);
        $this->assertNull(Preinscribir::ejecutar([...$datos, 'dni' => '40123457', 'email' => 'otra@nep30.test'])->genero);

        try {
            Preinscribir::ejecutar([...$datos, 'dni' => '40123458', 'email' => 'tres@nep30.test', 'genero' => 'otro']);
            $this->fail('Tenía que rechazar un género fuera de la lista');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('genero', $e->errors());
        }
    }
}
