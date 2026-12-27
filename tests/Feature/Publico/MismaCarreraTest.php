<?php

namespace Tests\Feature\Publico;

use App\Actions\Alumnos\DarDeAlta;
use App\Actions\Alumnos\DarDeBaja;
use App\Actions\Preinscripciones\AprobarPreinscripcion;
use App\Actions\Preinscripciones\MismaCarrera;
use App\Actions\Preinscripciones\Preinscribir;
use App\Actions\Preinscripciones\RegistrarDocumentacion;
use App\Events\PreinscripcionRecibida;
use App\Models\Curso;
use App\Models\PeriodoLectivo;
use App\Models\Preinscripcion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * #176: una persona no puede estar en la misma carrera (plan) en dos cursos del mismo período.
 * Datos de DatosDePruebaSeeder:
 *   - La alumna de prueba (DNI 30000001) cursa Peluquería (Sede Central, tarde), inscripción activa.
 *   - DNI 30000005 tiene una preinscripción pendiente en Informática (Sede Central, mañana).
 * Cada prueba abre otro curso del mismo plan, en otro turno, para probar «misma carrera, otro curso».
 */
class MismaCarreraTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([PreinscripcionRecibida::class]);
        Notification::fake();
    }

    private function cursoDe(string $plan): Curso
    {
        return Curso::whereHas('planEstudio', fn ($q) => $q->where('nombre', 'like', "%{$plan}%"))->firstOrFail();
    }

    /** Otro curso del mismo plan y en la misma sede y período, en otro turno (con cupo) */
    private function otroCursoDe(string $plan, string $turno = 'noche'): Curso
    {
        $base = $this->cursoDe($plan);

        return Curso::create([
            'plan_id' => $base->plan_id, 'sede_id' => $base->sede_id, 'periodo_id' => $base->periodo_id,
            'turno' => $turno, 'dias' => 'Lunes a viernes', 'hora_inicio' => '19:00', 'hora_fin' => '22:00', 'cupo' => 30,
        ]);
    }

    /** El mismo curso, abierto en el período del año siguiente */
    private function cursoDelAnioSiguiente(string $plan): Curso
    {
        $base = $this->cursoDe($plan);
        $anio = $base->periodoLectivo->anio + 1;
        $periodo = PeriodoLectivo::firstOrCreate(['anio' => $anio, 'cuatrimestre' => $base->periodoLectivo->cuatrimestre],
            ['fecha_inicio' => "{$anio}-03-01", 'fecha_fin' => "{$anio}-12-15", 'estado' => 'activo']);

        return Curso::create([...$base->only(['plan_id', 'sede_id', 'turno', 'dias', 'hora_inicio', 'hora_fin']),
            'periodo_id' => $periodo->id, 'cupo' => 30]);
    }

    private function datos(int $cursoId, string $dni = '40123456'): array
    {
        return [
            'curso_id' => $cursoId, 'dni' => $dni, 'apellido' => 'Prueba', 'nombre' => 'Aspirante',
            'fecha_nacimiento' => '1990-04-15', 'email' => "{$dni}@nep30.test", 'telefono' => '3704 222222',
            'acepta_privacidad' => true,
        ];
    }

    private function erroresDe(array $datos): array
    {
        try {
            Preinscribir::ejecutar($datos);
        } catch (ValidationException $e) {
            return $e->errors();
        }

        $this->fail('Se esperaba un error de validación y la preinscripción se guardó.');
    }

    private function altaLista(Preinscripcion $p): Preinscripcion
    {
        $this->actingAs(User::factory()->conRol('administrador')->create());

        return RegistrarDocumentacion::ejecutar(AprobarPreinscripcion::ejecutar($p), true);
    }

    // ---------- Se rechaza ----------

    public function test_con_una_inscripcion_activa_no_se_preinscribe_en_otro_curso_de_la_misma_carrera(): void
    {
        $otro = $this->otroCursoDe('Peluquería');

        $errores = $this->erroresDe($this->datos($otro->id, '30000001'));

        $this->assertSame([MismaCarrera::MENSAJE], $errores['dni']);
        $this->assertDatabaseMissing('preinscripciones', ['dni' => '30000001', 'curso_id' => $otro->id]);
    }

    public function test_con_una_preinscripcion_pendiente_no_se_preinscribe_en_otro_curso_de_la_misma_carrera(): void
    {
        $otro = $this->otroCursoDe('Informática');

        $this->assertSame([MismaCarrera::MENSAJE], $this->erroresDe($this->datos($otro->id, '30000005'))['dni']);
    }

    public function test_con_una_preinscripcion_aprobada_sin_alta_tampoco(): void
    {
        $this->altaLista(Preinscripcion::where('dni', '30000005')->firstOrFail());
        $otro = $this->otroCursoDe('Informática');

        $this->assertSame([MismaCarrera::MENSAJE], $this->erroresDe($this->datos($otro->id, '30000005'))['dni']);
    }

    public function test_en_lista_de_espera_tampoco(): void
    {
        $pelu = $this->cursoDe('Peluquería');   // completo: queda en espera
        Preinscribir::ejecutar($this->datos($pelu->id));
        $otro = $this->otroCursoDe('Peluquería');

        $this->assertSame([MismaCarrera::MENSAJE], $this->erroresDe($this->datos($otro->id))['dni']);
    }

    public function test_en_el_mismo_curso_se_mantiene_el_aviso_de_siempre(): void
    {
        $info = $this->cursoDe('Informática');

        $this->assertSame([Preinscribir::DUPLICADA], $this->erroresDe($this->datos($info->id, '30000005'))['dni']);
    }

    public function test_el_mensaje_no_revela_datos_de_la_otra_inscripcion(): void
    {
        $this->assertStringNotContainsString('Sede', MismaCarrera::MENSAJE);
        $this->assertStringNotContainsString('Peluquería', MismaCarrera::MENSAJE);
        $this->assertStringContainsString('Comunicate con la escuela', MismaCarrera::MENSAJE);
    }

    // ---------- Se permite ----------

    public function test_se_puede_preinscribir_en_otra_carrera(): void
    {
        $info = $this->cursoDe('Informática');

        $pre = Preinscribir::ejecutar($this->datos($info->id, '30000001'));   // cursa Peluquería

        $this->assertSame('pendiente', $pre->estado);
    }

    public function test_si_la_preinscripcion_anterior_fue_rechazada_se_puede(): void
    {
        $admin = User::factory()->conRol('administrador')->create();
        Preinscripcion::where('dni', '30000005')->firstOrFail()->forceFill([
            'estado' => 'rechazada', 'observacion' => 'Prueba', 'revisado_por' => $admin->id, 'revisado_en' => now(),
        ])->save();
        $otro = $this->otroCursoDe('Informática');

        $this->assertSame('pendiente', Preinscribir::ejecutar($this->datos($otro->id, '30000005'))->estado);
    }

    public function test_si_la_inscripcion_anterior_esta_de_baja_se_puede(): void
    {
        $alumna = User::where('dni', '30000001')->firstOrFail();
        DarDeBaja::ejecutar($alumna->inscripciones()->where('estado', 'activa')->firstOrFail(), 'Dejó el curso.');
        $otro = $this->otroCursoDe('Peluquería');

        $this->assertSame('pendiente', Preinscribir::ejecutar($this->datos($otro->id, '30000001'))->estado);
    }

    // ---------- Otro período ----------

    public function test_quien_curso_este_anio_se_puede_anotar_y_dar_de_alta_el_siguiente(): void
    {
        $siguiente = $this->cursoDelAnioSiguiente('Peluquería');   // la alumna sigue «activa» en el actual

        $pre = Preinscribir::ejecutar($this->datos($siguiente->id, '30000001'));
        $this->assertSame('pendiente', $pre->estado);
        $this->assertSame('activa', DarDeAlta::ejecutar($this->altaLista($pre))->estado);
    }

    public function test_una_aprobada_que_nunca_se_presento_no_bloquea_el_anio_siguiente(): void
    {
        AprobarPreinscripcion::ejecutar($this->pendienteDeInformatica());

        $pre = Preinscribir::ejecutar($this->datos($this->cursoDelAnioSiguiente('Informática')->id, '30000005'));

        $this->assertSame('pendiente', $pre->estado);
    }

    public function test_dentro_del_anio_siguiente_tampoco_se_repite_la_carrera(): void
    {
        $siguiente = $this->cursoDelAnioSiguiente('Peluquería');
        Preinscribir::ejecutar($this->datos($siguiente->id));
        $otro = Curso::create([...$siguiente->only(['plan_id', 'sede_id', 'periodo_id', 'dias']), 'turno' => 'noche', 'cupo' => 30]);

        $this->assertSame([MismaCarrera::MENSAJE], $this->erroresDe($this->datos($otro->id))['dni']);
    }

    private function pendienteDeInformatica(): Preinscripcion
    {
        $this->actingAs(User::factory()->conRol('administrador')->create());

        return Preinscripcion::where('dni', '30000005')->firstOrFail();
    }

    // ---------- Red de seguridad en el alta ----------

    public function test_dar_de_alta_rechaza_si_ya_cursa_la_misma_carrera(): void
    {
        // Una preinscripción aprobada de antes del control: se arma directo en la base
        $otro = $this->otroCursoDe('Peluquería');
        $id = DB::table('preinscripciones')->insertGetId([
            ...collect($this->datos($otro->id, '30000001'))->except('acepta_privacidad')->all(),
            'acepta_privacidad' => true, 'estado' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $p = $this->altaLista(Preinscripcion::findOrFail($id));

        try {
            DarDeAlta::ejecutar($p);
            $this->fail('Se dio de alta a alguien que ya cursa la misma carrera.');
        } catch (ValidationException $e) {
            $this->assertSame([MismaCarrera::MENSAJE_ALTA], $e->errors()['alta']);
        }

        $this->assertDatabaseMissing('inscripciones', ['preinscripcion_id' => $p->id]);
    }

    public function test_dar_de_alta_en_otra_carrera_sigue_funcionando(): void
    {
        $p = $this->altaLista(Preinscribir::ejecutar($this->datos($this->cursoDe('Informática')->id, '30000001')));

        $this->assertSame('activa', DarDeAlta::ejecutar($p)->estado);
    }
}
