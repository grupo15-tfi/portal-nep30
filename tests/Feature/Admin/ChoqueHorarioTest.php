<?php

namespace Tests\Feature\Admin;

use App\Actions\Alumnos\DarDeAlta;
use App\Actions\Alumnos\DarDeBaja;
use App\Actions\Preinscripciones\AprobarPreinscripcion;
use App\Actions\Preinscripciones\RegistrarDocumentacion;
use App\Models\Curso;
use App\Models\PeriodoLectivo;
use App\Models\PlanEstudio;
use App\Models\Preinscripcion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * #174: el alta no deja a un alumno en dos cursos que se dictan a la misma hora.
 * Dato de DatosDePruebaSeeder: la alumna de prueba (DNI 30000001) cursa Peluquería,
 * Sede Central, turno tarde, de 14:00 a 18:00, en el período 2026.
 * Cada prueba le abre un curso de otra carrera y trata de darla de alta.
 */
class ChoqueHorarioTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const DNI = '30000001';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->actingAs(User::factory()->conRol('administrador')->create());
    }

    private function peluqueria(): Curso
    {
        return Curso::whereHas('planEstudio', fn ($q) => $q->where('nombre', 'like', '%Peluquería%'))->firstOrFail();
    }

    /** Un curso de otra carrera, en la misma sede, con el turno y el horario que pida la prueba */
    private function curso(string $turno, ?string $desde, ?string $hasta, ?int $periodoId = null): Curso
    {
        $pelu = $this->peluqueria();
        $plan = PlanEstudio::where('id', '<>', $pelu->plan_id)->where('activo', true)
            ->whereNotIn('id', Curso::where('sede_id', $pelu->sede_id)->pluck('plan_id'))
            ->firstOrFail();

        return Curso::create([
            'plan_id' => $plan->id, 'sede_id' => $pelu->sede_id, 'periodo_id' => $periodoId ?? $pelu->periodo_id,
            'turno' => $turno, 'dias' => 'Lunes a viernes', 'hora_inicio' => $desde, 'hora_fin' => $hasta, 'cupo' => 30,
        ]);
    }

    /** Preinscripción de la alumna en ese curso, aprobada y con la documentación: lista para el alta */
    private function listaParaElAlta(Curso $curso): Preinscripcion
    {
        $id = DB::table('preinscripciones')->insertGetId([
            'curso_id' => $curso->id, 'dni' => self::DNI, 'apellido' => 'Prueba', 'nombre' => 'Alumna',
            'fecha_nacimiento' => '1990-05-10', 'email' => 'alumna.otro@nep30.test', 'telefono' => '3704 111111',
            'acepta_privacidad' => true, 'estado' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return RegistrarDocumentacion::ejecutar(AprobarPreinscripcion::ejecutar(Preinscripcion::findOrFail($id)), true);
    }

    private function errorDelAlta(Preinscripcion $p): string
    {
        try {
            DarDeAlta::ejecutar($p);
        } catch (ValidationException $e) {
            return $e->errors()['alta'][0];
        }

        $this->fail('Se dio de alta en un curso que choca de horario.');
    }

    // ---------- Se rechaza ----------

    public function test_horarios_que_se_pisan_rechazan_el_alta_con_un_mensaje_claro(): void
    {
        $p = $this->listaParaElAlta($this->curso('tarde', '15:00', '17:00'));

        $mensaje = $this->errorDelAlta($p);

        $this->assertStringStartsWith('Ya está inscripto en otro curso en ese horario', $mensaje);
        $this->assertStringContainsString('Peluquería', $mensaje);
        $this->assertStringContainsString('de 14:00 a 18:00', $mensaje);
        $this->assertDatabaseMissing('inscripciones', ['preinscripcion_id' => $p->id]);
    }

    public function test_aunque_sea_otro_turno_si_las_horas_se_pisan_choca(): void
    {
        $p = $this->listaParaElAlta($this->curso('noche', '17:30', '21:00'));

        $this->assertStringStartsWith('Ya está inscripto en otro curso en ese horario', $this->errorDelAlta($p));
    }

    public function test_sin_horario_cargado_el_mismo_turno_choca(): void
    {
        $p = $this->listaParaElAlta($this->curso('tarde', null, null));

        $this->assertStringStartsWith('Ya está inscripto en otro curso en ese horario', $this->errorDelAlta($p));
    }

    // ---------- Se permite ----------

    public function test_horarios_que_no_se_pisan_permiten_el_alta(): void
    {
        $p = $this->listaParaElAlta($this->curso('tarde', '18:00', '20:00'));   // empieza cuando termina Peluquería

        $this->assertSame('activa', DarDeAlta::ejecutar($p)->estado);
    }

    public function test_otro_turno_sin_horario_cargado_permite_el_alta(): void
    {
        $p = $this->listaParaElAlta($this->curso('mañana', null, null));

        $this->assertSame('activa', DarDeAlta::ejecutar($p)->estado);
    }

    public function test_el_mismo_horario_en_otro_periodo_permite_el_alta(): void
    {
        $periodo = PeriodoLectivo::create([
            'anio' => 2027, 'cuatrimestre' => null, 'fecha_inicio' => '2027-03-01', 'fecha_fin' => '2027-12-17', 'estado' => 'activo',
        ]);
        $p = $this->listaParaElAlta($this->curso('tarde', '14:00', '18:00', $periodo->id));

        $this->assertSame('activa', DarDeAlta::ejecutar($p)->estado);
    }

    public function test_si_la_otra_inscripcion_esta_de_baja_se_permite(): void
    {
        $alumna = User::where('dni', self::DNI)->firstOrFail();
        DarDeBaja::ejecutar($alumna->inscripciones()->where('estado', 'activa')->firstOrFail(), 'Cambió de horario.');
        $p = $this->listaParaElAlta($this->curso('tarde', '15:00', '17:00'));

        $this->assertSame('activa', DarDeAlta::ejecutar($p)->estado);
    }
}
