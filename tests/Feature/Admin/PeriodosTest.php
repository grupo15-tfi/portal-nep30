<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Cursos\Index as Cursos;
use App\Livewire\Admin\Periodos\Index;
use App\Models\PeriodoLectivo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * #187: alta, edición, cierre y validaciones de los períodos lectivos.
 * DatosDePruebaSeeder ya trae el período 2026 anual, con cursos.
 */
class PeriodosTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function admin(): User
    {
        return User::factory()->conRol('administrador')->create();
    }

    private function datosValidos(): array
    {
        return [
            'anio'         => '2028',
            'cuatrimestre' => '',
            'fechaInicio'  => '2028-03-01',
            'fechaFin'     => '2028-12-15',
            'estado'       => 'activo',
        ];
    }

    private function formulario(array $cambios = [], ?int $editar = null)
    {
        $componente = Livewire::actingAs($this->admin())->test(Index::class);
        // Como en la pantalla: se abre la ventana con «Nuevo período» o con «Editar»
        $editar ? $componente->call('editar', $editar) : $componente->call('nuevo');
        foreach (array_merge($this->datosValidos(), $cambios) as $campo => $valor) {
            $componente->set($campo, $valor);
        }

        return $componente->call('guardar');
    }

    public function test_el_administrador_ve_la_pantalla_y_el_menu(): void
    {
        $this->actingAs($this->admin())->get('/admin/periodos')
            ->assertOk()
            ->assertSee('Períodos lectivos')
            ->assertSee(route('admin.periodos'), false);
    }

    public function test_otros_roles_reciben_403(): void
    {
        foreach (['profesor', 'alumno', 'auditor'] as $rol) {
            $this->actingAs(User::factory()->conRol($rol)->create())
                ->get('/admin/periodos')->assertForbidden();
        }
    }

    public function test_el_listado_muestra_los_cursos_de_cada_periodo(): void
    {
        $periodo = PeriodoLectivo::where('anio', 2026)->first();

        Livewire::actingAs($this->admin())->test(Index::class)
            ->assertSee('2026')
            ->assertSee('Anual')
            ->assertViewHas('periodos', fn ($periodos) => $periodos->firstWhere('id', $periodo->id)->cursos_count === $periodo->cursos()->count());
    }

    public function test_alta_de_un_periodo_anual_sin_consola(): void
    {
        $this->formulario()->assertHasNoErrors()->assertSet('ventanaAbierta', false);

        $this->assertDatabaseHas('periodos_lectivos', [
            'anio' => 2028, 'cuatrimestre' => null, 'estado' => 'activo',
        ]);
    }

    public function test_el_periodo_nuevo_aparece_en_el_formulario_de_cursos(): void
    {
        $this->formulario();

        Livewire::actingAs($this->admin())->test(Cursos::class)
            ->call('nuevo')
            ->assertSee('2028 · anual');
    }

    public function test_alta_de_dos_cuatrimestres_del_mismo_anio(): void
    {
        $this->formulario(['cuatrimestre' => '1', 'fechaFin' => '2028-07-10'])->assertHasNoErrors();
        $this->formulario(['cuatrimestre' => '2', 'fechaInicio' => '2028-08-01'])->assertHasNoErrors();

        $this->assertSame(2, PeriodoLectivo::where('anio', 2028)->count());
    }

    public function test_un_anual_repetido_da_error(): void
    {
        $this->formulario(['anio' => '2026', 'fechaInicio' => '2026-03-01', 'fechaFin' => '2026-12-10'])
            ->assertHasErrors('cuatrimestre');

        $this->assertSame(1, PeriodoLectivo::where('anio', 2026)->whereNull('cuatrimestre')->count());
    }

    public function test_un_cuatrimestre_repetido_da_error(): void
    {
        $this->formulario(['cuatrimestre' => '1', 'fechaFin' => '2028-07-10']);

        $this->formulario(['cuatrimestre' => '1', 'fechaFin' => '2028-07-10'])->assertHasErrors('cuatrimestre');
    }

    public function test_la_fecha_de_fin_igual_o_anterior_da_error(): void
    {
        $this->formulario(['fechaFin' => '2028-03-01'])->assertHasErrors('fechaFin');
        $this->formulario(['fechaFin' => '2028-02-01'])->assertHasErrors('fechaFin');

        $this->assertDatabaseMissing('periodos_lectivos', ['anio' => 2028]);
    }

    public function test_anio_y_valores_fuera_de_rango_dan_error(): void
    {
        $this->formulario(['anio' => '2019'])->assertHasErrors('anio');
        $this->formulario(['anio' => '2101'])->assertHasErrors('anio');
        $this->formulario(['cuatrimestre' => '3'])->assertHasErrors('cuatrimestre');
        $this->formulario(['estado' => 'borrado'])->assertHasErrors('estado');
    }

    public function test_los_errores_dejan_la_ventana_abierta(): void
    {
        $this->formulario(['fechaFin' => ''])->assertHasErrors('fechaFin')->assertSet('ventanaAbierta', true);
    }

    public function test_edicion_de_fechas_de_un_periodo(): void
    {
        $periodo = PeriodoLectivo::where('anio', 2026)->first();

        $this->formulario(['anio' => '2026', 'fechaInicio' => '2026-03-02', 'fechaFin' => '2026-12-18'], $periodo->id)
            ->assertHasNoErrors();

        $this->assertSame('2026-12-18', $periodo->fresh()->fecha_fin->format('Y-m-d'));
        $this->assertSame(1, PeriodoLectivo::where('anio', 2026)->count());
    }

    public function test_editar_carga_los_datos_en_el_formulario(): void
    {
        $periodo = PeriodoLectivo::where('anio', 2026)->first();

        Livewire::actingAs($this->admin())->test(Index::class)
            ->call('editar', $periodo->id)
            ->assertSet('anio', '2026')
            ->assertSet('cuatrimestre', '')
            ->assertSet('fechaInicio', $periodo->fecha_inicio->format('Y-m-d'))
            ->assertSet('ventanaAbierta', true);
    }

    public function test_cerrar_un_periodo_lo_saca_del_formulario_de_cursos(): void
    {
        $this->formulario();
        $periodo = PeriodoLectivo::where('anio', 2028)->first();

        Livewire::actingAs($this->admin())->test(Index::class)->call('cambiarEstado', $periodo->id);

        $this->assertSame('cerrado', $periodo->fresh()->estado);
        Livewire::actingAs($this->admin())->test(Cursos::class)
            ->call('nuevo')
            ->assertDontSee('2028 · anual');
    }

    public function test_un_periodo_cerrado_se_puede_reabrir(): void
    {
        $periodo = PeriodoLectivo::where('anio', 2026)->first();
        $componente = Livewire::actingAs($this->admin())->test(Index::class);

        $componente->call('cambiarEstado', $periodo->id);
        $componente->call('cambiarEstado', $periodo->id);

        $this->assertSame('activo', $periodo->fresh()->estado);
    }

    public function test_cerrar_no_borra_el_periodo_ni_sus_cursos(): void
    {
        $periodo = PeriodoLectivo::where('anio', 2026)->first();
        $cursos = $periodo->cursos()->count();

        Livewire::actingAs($this->admin())->test(Index::class)->call('cambiarEstado', $periodo->id);

        $this->assertDatabaseHas('periodos_lectivos', ['id' => $periodo->id]);
        $this->assertSame($cursos, $periodo->cursos()->count());
    }
}
