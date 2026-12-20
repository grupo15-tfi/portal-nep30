<?php

namespace Tests\Feature\Campus;

use App\Livewire\Auditor\CursoDetalle;
use App\Livewire\Auditor\Cursos;
use App\Models\Curso;
use App\Models\Tarea;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * #178, #179 y #180: el Auditor consulta cursos, alumnos, profesores, asistencia, notas y entregas.
 * Todo de solo lectura. Datos de DatosDePruebaSeeder: Peluquería (Sede Central) con la Profesora,
 * la Alumna Uno y el Alumno Dos, clases con asistencia, notas y la tarea «Trabajo práctico 1».
 */
class AuditorCursosTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function auditor(): User
    {
        return User::where('email', 'auditor@nep30.test')->firstOrFail();
    }

    private function peluqueria(): Curso
    {
        return Curso::whereHas('planEstudio', fn ($q) => $q->where('nombre', 'like', '%Peluquería%'))->firstOrFail();
    }

    // ---------- Acceso ----------

    public function test_solo_el_auditor_entra_a_cursos_asistencia_y_detalle(): void
    {
        $curso = $this->peluqueria();
        $rutas = [route('auditor.cursos'), route('auditor.asistencia'), route('auditor.cursos.ver', $curso)];

        foreach ($rutas as $ruta) {
            $this->get($ruta)->assertRedirect(route('login'));
        }
        foreach (['admin@nep30.test', 'profesor@nep30.test', 'alumno@nep30.test'] as $email) {
            $otro = User::where('email', $email)->firstOrFail();
            foreach ($rutas as $ruta) {
                $this->actingAs($otro)->get($ruta)->assertForbidden();
            }
        }
        foreach ($rutas as $ruta) {
            $this->actingAs($this->auditor())->get($ruta)->assertOk();
        }
    }

    public function test_el_menu_muestra_auditoria_con_sus_subsecciones(): void
    {
        $this->actingAs($this->auditor())->get(route('auditor.inicio'))->assertOk()
            ->assertSeeInOrder(['Resumen por sede', 'Auditoría', 'Registro de cambios', 'Cursos', 'Asistencia y notas'])
            ->assertSee('href="'.route('auditor.auditoria').'"', false)
            ->assertSee('href="'.route('auditor.cursos').'"', false)
            ->assertSee('href="'.route('auditor.asistencia').'"', false);
    }

    public function test_el_registro_de_cambios_sigue_funcionando_igual(): void
    {
        $this->actingAs($this->auditor())->get(route('auditor.auditoria'))->assertOk()->assertSee('Auditoría');
    }

    // ---------- Lista de cursos (#178) ----------

    public function test_la_lista_muestra_los_cursos_y_se_filtra(): void
    {
        $pelu = $this->peluqueria();

        Livewire::actingAs($this->auditor())->test(Cursos::class)
            ->assertSee('Peluquería')
            ->assertSee('Operador de Informática')
            ->set('buscar', 'Peluq')
            ->assertSee('Peluquería')
            ->assertDontSee('Operador de Informática')
            ->call('limpiar')
            ->set('sede', (string) $pelu->sede_id)
            ->assertSee('Peluquería')
            ->set('estado', 'finalizado')
            ->assertSee('No hay cursos con esos filtros');
    }

    public function test_ver_lleva_al_detalle_y_desde_asistencia_a_la_pestana_de_asistencia(): void
    {
        $pelu = $this->peluqueria();

        Livewire::actingAs($this->auditor())->test(Cursos::class, ['modo' => 'cursos'])
            ->assertSee(route('auditor.cursos.ver', $pelu), false);
        Livewire::actingAs($this->auditor())->test(Cursos::class, ['modo' => 'asistencia'])
            ->assertSee(route('auditor.cursos.ver', ['curso' => $pelu->id, 'ver' => 'asistencia']), false);
    }

    // ---------- Detalle (#178 y #179) ----------

    public function test_el_detalle_muestra_alumnos_y_profesores_con_su_estado(): void
    {
        Livewire::actingAs($this->auditor())->test(CursoDetalle::class, ['curso' => $this->peluqueria()])
            ->assertSee('Prueba, Alumna Uno')
            ->assertSee('Prueba, Alumno Dos')
            ->assertSee('Activa')
            ->assertSee('Módulo 1: Corte y peinado')
            ->assertSee('Prueba, Profesora');
    }

    public function test_asistencia_por_materia_y_por_alumno(): void
    {
        Livewire::actingAs($this->auditor())->test(CursoDetalle::class, ['curso' => $this->peluqueria()])
            ->call('mostrar', 'asistencia')
            ->assertSee('Asistencia por materia y por alumno')
            ->assertSee('Módulo 1: Corte y peinado')   // después de un call, assertSeeInOrder mira el JSON (con \u00f3)
            ->assertSee('Módulo 2: Coloración')
            ->assertSee('Prueba, Alumna Uno')
            ->assertSee(' %');
    }

    public function test_notas_por_materia_y_por_alumno(): void
    {
        Livewire::actingAs($this->auditor())->test(CursoDetalle::class, ['curso' => $this->peluqueria()])
            ->call('mostrar', 'notas')
            ->assertSee('Notas por materia y por alumno')
            ->assertSee('Prueba, Alumna Uno')
            ->assertSee('Final:');
    }

    public function test_entregas_por_tarea_con_quien_entrego_y_si_fue_fuera_de_termino(): void
    {
        $curso = $this->peluqueria();
        $tarea = Tarea::whereHas('cursoProfesor', fn ($q) => $q->where('curso_id', $curso->id))->firstOrFail();

        Livewire::actingAs($this->auditor())->test(CursoDetalle::class, ['curso' => $curso])
            ->call('mostrar', 'entregas')
            ->assertSee($tarea->titulo)
            ->set('tarea', (string) $tarea->id)
            ->assertSee('Entregaron')
            ->assertSee('Prueba, Alumna Uno')
            ->assertSee('Entrega')
            ->assertSee('Estado');
    }

    public function test_no_muestra_entregas_de_una_tarea_de_otro_curso(): void
    {
        $pelu = $this->peluqueria();
        $tareaDePelu = Tarea::whereHas('cursoProfesor', fn ($q) => $q->where('curso_id', $pelu->id))->firstOrFail();
        $otro = Curso::whereKeyNot($pelu->id)->firstOrFail();

        Livewire::actingAs($this->auditor())->test(CursoDetalle::class, ['curso' => $otro])
            ->call('mostrar', 'entregas')
            ->set('tarea', (string) $tareaDePelu->id)
            ->assertViewHas('elegida', null)
            ->assertDontSee('Entregaron');
    }

    public function test_ninguna_pantalla_tiene_acciones_de_edicion(): void
    {
        $curso = $this->peluqueria();
        $pantallas = [
            Livewire::actingAs($this->auditor())->test(Cursos::class)->html(),
        ];
        foreach (array_keys(CursoDetalle::PESTANAS) as $pestana) {
            $pantallas[] = Livewire::actingAs($this->auditor())->test(CursoDetalle::class, ['curso' => $curso])
                ->call('mostrar', $pestana)->html();
        }

        foreach ($pantallas as $html) {
            $this->assertStringNotContainsString('<form', $html);
            foreach (['guardar', 'editar', 'eliminar', 'cambiarEstado', 'darDeBaja', 'aprobar'] as $accion) {
                $this->assertStringNotContainsString('wire:click="'.$accion, $html);
            }
        }
    }

    public function test_una_pestana_invalida_vuelve_a_alumnos_y_profesores(): void
    {
        $this->actingAs($this->auditor())
            ->get(route('auditor.cursos.ver', ['curso' => $this->peluqueria()->id, 'ver' => 'cualquiera']))
            ->assertOk()
            ->assertSee('Profesores');
    }
}
