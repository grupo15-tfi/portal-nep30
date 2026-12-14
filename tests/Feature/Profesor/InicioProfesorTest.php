<?php

namespace Tests\Feature\Profesor;

use App\Livewire\Profesor\Asistencia;
use App\Models\CursoProfesor;
use App\Models\User;
use App\Queries\InicioDelPanel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * #181: accesos directos del Profesor a «Tomar asistencia de hoy» y «Cargar notas» desde el Inicio.
 * Datos de DatosDePruebaSeeder: la profesora «profesor@nep30.test» tiene asignaciones en cursos de «Lunes a viernes».
 */
class InicioProfesorTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function profesora(): User
    {
        return User::where('email', 'profesor@nep30.test')->firstOrFail();
    }

    public function test_el_inicio_tiene_un_acceso_a_asistencia_y_otro_a_notas_por_cada_materia(): void
    {
        $profesora = $this->profesora();
        $asignaciones = CursoProfesor::where('profesor_id', $profesora->id)->get();
        $this->assertGreaterThan(0, $asignaciones->count());

        $respuesta = $this->actingAs($profesora)->get(route('profesor.inicio'))->assertOk()
            ->assertSee('Tus clases')
            ->assertSee('Tomar asistencia de hoy')
            ->assertSee('Cargar notas');

        foreach ($asignaciones as $a) {
            $respuesta->assertSee('href="'.e(route('profesor.asistencia', ['cursoProfesor' => $a, 'hoy' => 1])).'"', false)
                ->assertSee('href="'.e(route('profesor.notas', $a)).'"', false);
        }
    }

    public function test_un_profesor_solo_ve_accesos_a_sus_materias(): void
    {
        $profesora = $this->profesora();
        $otro = User::factory()->conRol('profesor')->create();

        $this->assertSame([], InicioDelPanel::para($otro)['clases']);
        $respuesta = $this->actingAs($otro)->get(route('profesor.inicio'))->assertOk()->assertDontSee('Tus clases');
        foreach (CursoProfesor::where('profesor_id', $profesora->id)->get() as $a) {
            $respuesta->assertDontSee(route('profesor.notas', $a));
        }

        // Los demás roles no reciben accesos de clases
        $this->assertSame([], InicioDelPanel::para(User::where('email', 'admin@nep30.test')->firstOrFail())['clases']);
    }

    public function test_el_acceso_abre_la_asistencia_de_hoy_en_un_clic(): void
    {
        $profesora = $this->profesora();
        $a = CursoProfesor::where('profesor_id', $profesora->id)->firstOrFail();

        // Sin ?hoy=1 la pantalla abre como siempre, con la ventana cerrada
        // (va primero: withQueryParams deja el parámetro en el pedido por el resto del test)
        Livewire::actingAs($profesora)->test(Asistencia::class, ['cursoProfesor' => $a])
            ->assertSet('ventanaAbierta', false);

        Livewire::actingAs($profesora)->withQueryParams(['hoy' => 1])
            ->test(Asistencia::class, ['cursoProfesor' => $a])
            ->assertSet('ventanaAbierta', true)
            ->assertSet('fecha', today()->format('Y-m-d'));
    }

    public function test_marca_las_materias_que_se_dictan_hoy_y_las_muestra_primero(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00')); // lunes
        $clases = InicioDelPanel::para($this->profesora())['clases'];
        $this->assertTrue($clases[0]['hoy']);

        Carbon::setTestNow(Carbon::parse('2026-12-13 10:00')); // domingo
        $this->assertFalse(collect(InicioDelPanel::para($this->profesora())['clases'])->contains('hoy', true));
        Carbon::setTestNow();
    }

    public function test_entiende_los_dias_del_curso(): void
    {
        $lunes = Carbon::parse('2026-12-14');
        $miercoles = Carbon::parse('2026-12-16');
        $sabado = Carbon::parse('2026-12-19');

        $this->assertTrue(InicioDelPanel::seDictaEl('Lunes a viernes', $miercoles));
        $this->assertFalse(InicioDelPanel::seDictaEl('Lunes a viernes', $sabado));
        $this->assertTrue(InicioDelPanel::seDictaEl('Lunes, miércoles y viernes', $miercoles));
        $this->assertFalse(InicioDelPanel::seDictaEl('Martes y jueves', $lunes));
        $this->assertTrue(InicioDelPanel::seDictaEl('Sábado', $sabado));
        $this->assertNull(InicioDelPanel::seDictaEl(null, $lunes));
        $this->assertNull(InicioDelPanel::seDictaEl('A convenir', $lunes));
    }
}
