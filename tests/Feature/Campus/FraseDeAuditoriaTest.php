<?php

namespace Tests\Feature\Campus;

use App\Models\InscripcionMateria;
use App\Models\User;
use App\Queries\RegistroDeAuditoria;
use App\Support\FraseDeAuditoria;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * #205: cada movimiento de la auditoría se cuenta en lenguaje simple.
 * Primero, una frase por caso con datos inventados; después, con renglones reales de los triggers.
 */
class FraseDeAuditoriaTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const CURSO = ['persona' => 'Ana Pérez', 'plan' => 'Peluquería', 'sede' => 'Anexo San Isidro', 'turno' => 'tarde'];

    private const CORTE = ['persona' => 'Ana Pérez', 'plan' => 'Peluquería', 'materia' => 'Módulo 1: Corte y peinado'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 10:00:00');
    }

    protected function tearDown(): void
    {
        DB::statement('SET @app_usuario_id = NULL, @app_ip = NULL');
        parent::tearDown();
    }

    /** Un renglón como los de RegistroDeAuditoria::buscar(), con los nombres ya resueltos */
    private function contar(string $tabla, string $accion, ?array $antes, ?array $despues, array $datos, ?string $actor = 'Nery Aguayo', array $extra = []): array
    {
        return FraseDeAuditoria::de([
            'id' => 1, 'fecha' => Carbon::parse('2026-12-22 22:52'), 'usuario_id' => $actor ? 50 : null, 'actor' => $actor,
            'accion' => $accion, 'tabla' => $tabla, 'registro_id' => 7, 'ip' => null,
            'cambios' => RegistroDeAuditoria::cambios($antes ? json_encode($antes) : null, $despues ? json_encode($despues) : null),
            'antes' => $antes ?? [], 'despues' => $despues ?? [], ...$extra,
        ], $datos);
    }

    public static function frases(): array
    {
        $c = self::CURSO;
        $m = self::CORTE;
        $asist = ['persona' => 'Ana Pérez', 'materia' => 'Módulo 1: Corte y peinado', 'clase' => Carbon::parse('2026-03-10')];
        $ana = ['persona' => 'Ana Pérez'];
        $laura = ['persona' => 'Laura Gómez'];

        return [
            // Preinscripciones
            'preinscripción desde la web' => ['preinscripciones', 'alta', null, ['estado' => 'pendiente'], $c, null,
                'Preinscripción nueva', 'Ana Pérez se preinscribió en Peluquería desde la página web.'],
            'preinscripción sin cupo' => ['preinscripciones', 'alta', null, ['estado' => 'en_espera'], $c, null,
                'Preinscripción en lista de espera', 'Ana Pérez se preinscribió en Peluquería desde la página web. Como no había lugar, quedó en lista de espera.'],
            'preinscripción cargada por un usuario' => ['preinscripciones', 'alta', null, ['estado' => 'pendiente'], $c, 'Nery Aguayo',
                'Preinscripción nueva', 'Nery Aguayo cargó la preinscripción de Ana Pérez en Peluquería.'],
            'aprobada' => ['preinscripciones', 'modificacion', ['estado' => 'pendiente'], ['estado' => 'aprobada'], $c, 'Nery Aguayo',
                'Preinscripción aprobada', 'Nery Aguayo aprobó la preinscripción de Ana Pérez en Peluquería.'],
            'rechazada con motivo' => ['preinscripciones', 'modificacion', ['estado' => 'pendiente'], ['estado' => 'rechazada', 'observacion' => 'No cumple la edad mínima.'], $c, 'Nery Aguayo',
                'Preinscripción rechazada', 'Nery Aguayo rechazó la preinscripción de Ana Pérez en Peluquería. El motivo fue: «No cumple la edad mínima».'],
            'aprobación anulada' => ['preinscripciones', 'modificacion', ['estado' => 'aprobada'], ['estado' => 'rechazada', 'observacion' => 'No se presentó.'], $c, 'Nery Aguayo',
                'Aprobación anulada', 'Nery Aguayo anuló la aprobación de la preinscripción de Ana Pérez en Peluquería. El motivo fue: «No se presentó».'],
            'rechazada sin motivo' => ['preinscripciones', 'modificacion', ['estado' => 'pendiente'], ['estado' => 'rechazada', 'observacion' => null], $c, 'Nery Aguayo',
                'Preinscripción rechazada', 'Nery Aguayo rechazó la preinscripción de Ana Pérez en Peluquería.'],
            'sale de la lista de espera' => ['preinscripciones', 'modificacion', ['estado' => 'en_espera'], ['estado' => 'pendiente'], $c, 'Nery Aguayo',
                'Salió de la lista de espera', 'La preinscripción de Ana Pérez en Peluquería salió de la lista de espera y quedó pendiente de revisión.'],
            'aviso' => ['preinscripciones', 'modificacion', ['estado' => 'en_espera', 'avisado_en' => null], ['estado' => 'en_espera', 'avisado_en' => '2026-12-22 22:52:00'], $c, 'Nery Aguayo',
                'Aviso a la persona', 'Nery Aguayo anotó que le avisó a Ana Pérez, que estaba en lista de espera para Peluquería.'],
            'documentación' => ['preinscripciones', 'modificacion', ['estado' => 'aprobada', 'documentacion_en' => null, 'documentacion_obs' => null],
                ['estado' => 'aprobada', 'documentacion_en' => '2026-12-22 22:52:00', 'documentacion_obs' => 'Falta la foto'], $c, 'Nery Aguayo',
                'Documentación presentada', 'Nery Aguayo anotó que Ana Pérez presentó la documentación para Peluquería. Dejó esta nota: «Falta la foto».'],
            'documentación quitada' => ['preinscripciones', 'modificacion', ['documentacion_en' => '2026-12-22 22:52:00'], ['documentacion_en' => null], $c, 'Nery Aguayo',
                'Documentación sin presentar', 'Nery Aguayo quitó la marca de documentación presentada de Ana Pérez.'],

            // Inscripciones
            'inscripción' => ['inscripciones', 'alta', null, ['estado' => 'activa'], $c, 'Nery Aguayo',
                'Inscripción nueva', 'Nery Aguayo anotó a Ana Pérez en el curso de Peluquería. Va a cursar en el Anexo San Isidro, en el turno tarde.'],
            'baja' => ['inscripciones', 'baja', ['estado' => 'activa'], ['estado' => 'baja', 'motivo_baja' => 'Se mudó a otra ciudad'], $c, 'Nery Aguayo',
                'Baja del curso', 'Nery Aguayo dio de baja a Ana Pérez del curso de Peluquería. El motivo fue: «Se mudó a otra ciudad».'],
            'vuelve al curso' => ['inscripciones', 'modificacion', ['estado' => 'baja'], ['estado' => 'activa'], $c, 'Nery Aguayo',
                'Vuelta al curso', 'Nery Aguayo volvió a anotar a Ana Pérez en el curso de Peluquería.'],
            'curso terminado' => ['inscripciones', 'modificacion', ['estado' => 'activa'], ['estado' => 'finalizada'], $c, 'Nery Aguayo',
                'Curso terminado', 'Se marcó como terminado el curso de Peluquería de Ana Pérez.'],

            // Materias
            'materia aprobada' => ['inscripcion_materias', 'modificacion', ['estado' => 'cursando', 'nota_final' => null], ['estado' => 'acreditada', 'nota_final' => 8], $m, 'Laura Gómez',
                'Materia aprobada', 'Ana Pérez aprobó Corte y peinado con un 8.'],
            'materia libre' => ['inscripcion_materias', 'modificacion', ['estado' => 'cursando'], ['estado' => 'libre'], $m, 'Laura Gómez',
                'Materia libre', 'Ana Pérez quedó libre en Corte y peinado.'],
            'otro estado' => ['inscripcion_materias', 'modificacion', ['estado' => 'cursando'], ['estado' => 'pendiente'], $m, 'Laura Gómez',
                'Cambio en una materia', 'Cambió la situación de Ana Pérez en Corte y peinado: figuraba «en curso» y ahora figura «pendiente».'],
            'nota final' => ['inscripcion_materias', 'modificacion', ['estado' => 'cursando', 'nota_final' => 5], ['estado' => 'cursando', 'nota_final' => 6.5], $m, 'Laura Gómez',
                'Nota final', 'Cambió la nota final de Ana Pérez en Corte y peinado: tenía un 5 y ahora tiene un 6,50.'],

            // Notas
            'nota cargada' => ['evaluaciones', 'alta', null, ['tipo' => 'parcial', 'nota' => 8, 'fecha' => '2026-04-20'], $m, 'Laura Gómez',
                'Nota cargada', 'Laura Gómez le puso un 8 a Ana Pérez en el parcial de Corte y peinado.'],
            'nota corregida' => ['evaluaciones', 'modificacion', ['tipo' => 'parcial', 'nota' => 5, 'fecha' => '2026-04-20'], ['tipo' => 'parcial', 'nota' => 6.5, 'fecha' => '2026-04-20'], $m, 'Laura Gómez',
                'Nota corregida', 'Laura Gómez corrigió la nota de Ana Pérez en el parcial de Corte y peinado: tenía un 5 y ahora tiene un 6,50.'],
            'nota y fecha' => ['evaluaciones', 'modificacion', ['tipo' => 'final', 'nota' => 5, 'fecha' => '2026-04-20'], ['tipo' => 'final', 'nota' => 7, 'fecha' => '2025-04-27'], $m, 'Laura Gómez',
                'Nota corregida', 'Laura Gómez corrigió la nota de Ana Pérez en el final de Corte y peinado: tenía un 5 y ahora tiene un 7; y la fecha era el 20 de abril y ahora es el 27 de abril de 2025.'],
            'nota sin cambios' => ['evaluaciones', 'modificacion', ['tipo' => 'parcial', 'nota' => 5], ['tipo' => 'parcial', 'nota' => 5], $m, 'Laura Gómez',
                'Nota guardada sin cambios', 'Laura Gómez volvió a guardar la nota de Ana Pérez en el parcial de Corte y peinado, sin cambiarla.'],
            'nota borrada' => ['evaluaciones', 'baja', ['tipo' => 'recuperatorio', 'nota' => 5], null, $m, 'Laura Gómez',
                'Nota borrada', 'Laura Gómez borró la nota de Ana Pérez en el recuperatorio de Corte y peinado. Tenía un 5.'],

            // Asistencias
            'asistencia' => ['asistencias', 'modificacion', ['estado' => 'ausente', 'clase_id' => 3], ['estado' => 'justificado'], $asist, 'Laura Gómez',
                'Asistencia corregida', 'Laura Gómez corrigió la asistencia de Ana Pérez en la clase del 10 de marzo de Corte y peinado: figuraba ausente y ahora figura con falta justificada.'],

            // #177: correcciones con autorización de la dirección, y clases
            'nota con autorización' => ['evaluaciones', 'modificacion', ['tipo' => 'parcial', 'nota' => 4], ['tipo' => 'parcial', 'nota' => 7, 'autorizo' => 'Laura Gómez, directora', 'motivo_correccion' => 'Era de otro alumno.'], $m, 'Nery Aguayo',
                'Nota corregida', 'Nery Aguayo corrigió la nota de Ana Pérez en el parcial de Corte y peinado: tenía un 4 y ahora tiene un 7. Como se había cargado otro día, lo autorizó Laura Gómez, directora. El motivo fue: «Era de otro alumno».'],
            'asistencia con autorización' => ['asistencias', 'modificacion', ['estado' => 'ausente'], ['estado' => 'presente', 'autorizo' => 'Laura Gómez', 'motivo_correccion' => 'Error de carga'], $asist, 'Nery Aguayo',
                'Asistencia corregida', 'Nery Aguayo corrigió la asistencia de Ana Pérez en la clase del 10 de marzo de Corte y peinado: figuraba ausente y ahora figura presente. Como se había cargado otro día, lo autorizó Laura Gómez. El motivo fue: «Error de carga».'],
            'clase suspendida por error' => ['clases', 'modificacion', ['fecha' => '2026-03-10', 'tema' => null, 'estado' => 'suspendida'], ['fecha' => '2026-03-10', 'tema' => null, 'estado' => 'dictada'], ['materia' => 'Módulo 1: Corte y peinado'], 'Nery Aguayo',
                'Clase corregida', 'Nery Aguayo corrigió la clase del 10 de marzo de Corte y peinado: figuraba como suspendida y ahora figura como dictada.'],
            'clase con otra fecha y tema' => ['clases', 'modificacion', ['fecha' => '2026-03-10', 'tema' => null, 'estado' => 'dictada'], ['fecha' => '2026-03-11', 'tema' => 'Capas', 'estado' => 'dictada'], ['materia' => 'Módulo 1: Corte y peinado'], 'Nery Aguayo',
                'Clase corregida', 'Nery Aguayo corrigió la clase del 10 de marzo de Corte y peinado: la fecha era el 10 de marzo y ahora es el 11 de marzo; y el tema era «Sin tema» y ahora es «Capas».'],

            // Usuarios
            'cuenta nueva' => ['users', 'alta', null, ['apellido' => 'Pérez', 'activo' => 1], $ana, 'Nery Aguayo',
                'Cuenta nueva', 'Nery Aguayo le creó una cuenta a Ana Pérez para que pueda entrar al campus.'],
            'cuenta desactivada' => ['users', 'baja', ['activo' => 1], ['activo' => 0], $ana, 'Nery Aguayo',
                'Cuenta desactivada', 'Nery Aguayo desactivó la cuenta de Ana Pérez. Ya no puede entrar al campus.'],
            'cuenta activada' => ['users', 'modificacion', ['activo' => 0], ['activo' => 1], $ana, 'Nery Aguayo',
                'Cuenta activada', 'Nery Aguayo volvió a activar la cuenta de Ana Pérez.'],
            'cuenta eliminada' => ['users', 'baja', ['activo' => 1, 'deleted_at' => null], ['activo' => 0, 'deleted_at' => '2026-12-22 22:52:00'], $ana, 'Nery Aguayo',
                'Cuenta eliminada', 'Nery Aguayo eliminó la cuenta de Ana Pérez.'],
            'datos corregidos' => ['users', 'modificacion', ['dni' => '30111222', 'email' => 'a@nep30.test'], ['dni' => '30111223', 'email' => 'b@nep30.test'], $ana, 'Nery Aguayo',
                'Datos corregidos', 'Nery Aguayo corrigió los datos de Ana Pérez: el DNI era 30111222 y ahora es 30111223; y el correo era a@nep30.test y ahora es b@nep30.test.'],
            'contraseña de otro' => ['users', 'modificacion', ['activo' => 1], ['activo' => 1, 'password_cambiada' => 1], $ana, 'Nery Aguayo',
                'Contraseña cambiada', 'Nery Aguayo cambió la contraseña de Ana Pérez.'],
            'contraseña sin sesión' => ['users', 'modificacion', ['activo' => 1], ['activo' => 1, 'password_cambiada' => 1], $ana, null,
                'Contraseña cambiada', 'Se cambió la contraseña de Ana Pérez.'],

            // Acceso
            'rol agregado' => ['model_has_roles', 'alta', null, ['rol' => 'profesor'], $laura, 'Nery Aguayo',
                'Acceso agregado', 'Nery Aguayo le dio a Laura Gómez acceso como Profesor.'],
            'rol quitado' => ['model_has_roles', 'baja', ['rol' => 'profesor'], null, $laura, 'Nery Aguayo',
                'Acceso quitado', 'Nery Aguayo le quitó a Laura Gómez el acceso como Profesor.'],

            // Lo que no está previsto no da error ni muestra nombres internos
            'cambio desconocido' => ['users', 'modificacion', ['otro_campo' => 1], ['otro_campo' => 2], $ana, 'Nery Aguayo',
                'Otro cambio', 'Nery Aguayo hizo un cambio en los datos de Ana Pérez.'],
            'tabla desconocida' => ['tabla_nueva', 'alta', null, ['x' => 1], [], null,
                'Otro cambio', 'El sistema hizo un cambio en los datos del sistema.'],
            'persona que ya no está' => ['asistencias', 'modificacion', ['estado' => 'ausente'], ['estado' => 'presente'], [], 'Laura Gómez',
                'Asistencia corregida', 'Laura Gómez corrigió la asistencia de una persona que ya no figura en el sistema: figuraba ausente y ahora figura presente.'],
        ];
    }

    #[DataProvider('frases')]
    public function test_cada_movimiento_tiene_su_frase(string $tabla, string $accion, ?array $antes, ?array $despues, array $datos, ?string $actor, string $titulo, string $frase): void
    {
        $texto = $this->contar($tabla, $accion, $antes, $despues, $datos, $actor);

        $this->assertSame($titulo, $texto['titulo']);
        $this->assertSame($frase, $texto['frase']);
    }

    public function test_la_frase_completa_empieza_con_la_fecha_escrita(): void
    {
        $aprobar = fn (string $fecha) => $this->contar('preinscripciones', 'modificacion', ['estado' => 'pendiente'], ['estado' => 'aprobada'],
            self::CURSO, extra: ['fecha' => Carbon::parse($fecha)])['completa'];

        $this->assertSame('El martes 22 de diciembre, a las 22:52, Nery Aguayo aprobó la preinscripción de Ana Pérez en Peluquería.', $aprobar('2026-12-22 22:52'));
        $this->assertStringStartsWith('El lunes 22 de diciembre de 2025, a la 1:05, Nery', $aprobar('2025-12-22 01:05'));   // otro año, y la una

        $espera = $this->contar('preinscripciones', 'modificacion', ['estado' => 'en_espera'], ['estado' => 'pendiente'], self::CURSO);
        $this->assertStringContainsString('a las 22:52, la preinscripción de Ana Pérez', $espera['completa']);
    }

    public function test_quien_cambia_su_propia_contrasena(): void
    {
        $texto = $this->contar('users', 'modificacion', [], ['password_cambiada' => 1], ['persona' => 'Ana Pérez'], 'Ana Pérez', ['registro_id' => 50]);

        $this->assertSame('Ana Pérez cambió su contraseña.', $texto['frase']);
    }

    public function test_los_valores_que_cambian_van_aparte_y_en_lo_que_se_crea_no_hay_antes(): void
    {
        $corregida = $this->contar('evaluaciones', 'modificacion', ['tipo' => 'parcial', 'nota' => 5], ['tipo' => 'parcial', 'nota' => 6.5], self::CORTE);
        $this->assertSame([['que' => 'Nota', 'era' => '5', 'ahora' => '6,50']], $corregida['cambios']);
        $this->assertSame(['Sobre quién' => 'Ana Pérez', 'Curso' => 'Peluquería', 'Materia' => 'Módulo 1: Corte y peinado'], $corregida['datos']);

        $this->assertSame([], $this->contar('evaluaciones', 'alta', null, ['tipo' => 'parcial', 'nota' => 5], self::CORTE)['cambios']);
    }

    // ── Con renglones reales, de los triggers ──────────────

    public function test_una_nota_real_se_cuenta_de_punta_a_punta_aunque_despues_se_borre(): void
    {
        $profesora = User::where('email', 'profesor@nep30.test')->firstOrFail();
        DB::statement('SET @app_usuario_id = ?', [$profesora->id]);
        $im = InscripcionMateria::whereHas('inscripcion.alumno', fn ($q) => $q->where('email', 'alumno2@nep30.test'))
            ->whereHas('materia', fn ($q) => $q->where('nombre', 'Módulo 1: Corte y peinado'))->firstOrFail();

        $nota = DB::table('evaluaciones')->insertGetId(['inscripcion_materia_id' => $im->id, 'tipo' => 'parcial', 'nota' => 5,
            'fecha' => '2026-05-04', 'cargada_por' => $profesora->id, 'created_at' => DB::raw('NOW()')]);
        // #177: el profesor carga; corrige y borra la administración
        DB::statement('SET @app_usuario_id = ?', [User::where('email', 'admin@nep30.test')->value('id')]);
        DB::table('evaluaciones')->where('id', $nota)->update(['nota' => 6.5]);
        DB::table('evaluaciones')->where('id', $nota)->delete();

        $filas = collect(RegistroDeAuditoria::buscar(['tabla' => 'evaluaciones'])->items())->where('registro_id', $nota)->sortBy('id');
        $frases = array_column(FraseDeAuditoria::deRegistros($filas), 'frase');

        $this->assertSame([
            'Profesora Prueba le puso un 5 a Alumno Dos Prueba en el parcial de Corte y peinado.',
            'Prueba Administrador corrigió la nota de Alumno Dos Prueba en el parcial de Corte y peinado: tenía un 5 y ahora tiene un 6,50.',
            'Prueba Administrador borró la nota de Alumno Dos Prueba en el parcial de Corte y peinado. Tenía un 6,50.',
        ], $frases);
    }

    public function test_todos_los_movimientos_del_seeder_tienen_su_frase(): void
    {
        $pagina = 1;
        do {
            request()->merge(['page' => $pagina]);
            $filas = RegistroDeAuditoria::buscar();
            foreach (FraseDeAuditoria::deRegistros($filas->items()) as $texto) {
                $this->assertNotSame('Otro cambio', $texto['titulo']);
                $this->assertDoesNotMatchRegularExpression('/_|ya no figura|\s\s|\.\./', $texto['frase']);
            }
        } while ($pagina++ < $filas->lastPage());
    }

    public function test_no_consulta_la_base_una_vez_por_renglon(): void
    {
        $filas = RegistroDeAuditoria::buscar()->items();
        $this->assertGreaterThan(10, count($filas));

        DB::enableQueryLog();
        FraseDeAuditoria::deRegistros($filas);

        $this->assertLessThanOrEqual(8, count(DB::getQueryLog()));   // como mucho, una por tipo de dato
    }
}
