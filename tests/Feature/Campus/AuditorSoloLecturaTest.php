<?php

namespace Tests\Feature\Campus;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * HU18 (#131): el rol Auditor es de solo lectura también en la base.
 * Prueba el procedimiento exigir_escritura() y los triggers que lo llaman
 * (database/sql/triggers_v4.4.sql). No hay código nuevo: si alguna falla, se avisa en #128.
 *
 * @app_usuario_id lo pone el middleware ContextoAuditoria en cada pedido;
 * acá se pone a mano, igual que en BaseDeDatosTest.
 */
class AuditorSoloLecturaTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function usuario(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function comoUsuario(?int $id): void
    {
        DB::statement('SET @app_usuario_id = ?', [$id]);
    }

    /** El cambio tiene que fallar con el mensaje de la base */
    private function assertSoloLectura(callable $cambio): void
    {
        try {
            $cambio();
            $this->fail('La base permitió un cambio del Auditor');
        } catch (QueryException $e) {
            $this->assertStringContainsString('El rol Auditor es de solo lectura', $e->getMessage());
        }
    }

    protected function tearDown(): void
    {
        DB::statement('SET @app_usuario_id = NULL');
        parent::tearDown();
    }

    // ── El Auditor no puede cambiar nada ───────────────────

    public function test_el_auditor_no_borra_preinscripciones_ni_inscripciones(): void
    {
        $preinscripcion = DB::table('preinscripciones')->value('id');
        $inscripcion = DB::table('inscripciones')->value('id');
        $this->comoUsuario($this->usuario('auditor@nep30.test')->id);

        $this->assertSoloLectura(fn () => DB::table('preinscripciones')->where('id', $preinscripcion)->delete());
        $this->assertSoloLectura(fn () => DB::table('inscripciones')->where('id', $inscripcion)->delete());

        $this->assertDatabaseHas('preinscripciones', ['id' => $preinscripcion]);
        $this->assertDatabaseHas('inscripciones', ['id' => $inscripcion]);
    }

    public function test_el_auditor_no_borra_notas_ni_cambia_asistencias(): void
    {
        $nota = DB::table('evaluaciones')->value('id');
        $asistencia = DB::table('asistencias')->first();
        $this->comoUsuario($this->usuario('auditor@nep30.test')->id);

        $this->assertSoloLectura(fn () => DB::table('evaluaciones')->where('id', $nota)->delete());
        $this->assertSoloLectura(fn () => DB::table('asistencias')->where('id', $asistencia->id)->update(['estado' => 'ausente']));
        $this->assertSoloLectura(fn () => DB::table('asistencias')->where('id', $asistencia->id)->delete());

        $this->assertDatabaseHas('evaluaciones', ['id' => $nota]);
        $this->assertDatabaseHas('asistencias', ['id' => $asistencia->id, 'estado' => $asistencia->estado]);
    }

    public function test_el_auditor_no_crea_usuarios_ni_cambia_roles(): void
    {
        $alumno = $this->usuario('alumno@nep30.test');
        $this->comoUsuario($this->usuario('auditor@nep30.test')->id);

        $this->assertSoloLectura(fn () => User::create([
            'dni' => '39999999', 'apellido' => 'Prueba', 'nombre' => 'Nuevo',
            'email' => 'nuevo@nep30.test', 'password' => 'secreto123',
        ]));
        $this->assertSoloLectura(fn () => $alumno->assignRole('administrador'));
        $this->assertSoloLectura(fn () => $alumno->removeRole('alumno'));

        $this->assertDatabaseMissing('users', ['email' => 'nuevo@nep30.test']);
        $this->assertTrue($alumno->fresh()->hasRole('alumno'));
        $this->assertFalse($alumno->fresh()->hasRole('administrador'));
    }

    // ── Cuándo sí se permite ───────────────────────────────

    public function test_un_auditor_que_tambien_es_administrador_puede_escribir(): void
    {
        $auditor = $this->usuario('auditor@nep30.test');
        $auditor->assignRole('administrador');            // con @app_usuario_id null (como un seeder)
        $preinscripcion = DB::table('preinscripciones')
            ->whereNotIn('id', DB::table('inscripciones')->whereNotNull('preinscripcion_id')->select('preinscripcion_id'))
            ->value('id');

        $this->comoUsuario($auditor->id);
        DB::table('preinscripciones')->where('id', $preinscripcion)->delete();

        $this->assertDatabaseMissing('preinscripciones', ['id' => $preinscripcion]);
    }

    public function test_sin_usuario_logueado_se_permite(): void
    {
        $this->comoUsuario(null);                          // consola, seeders, tareas programadas

        $nuevo = User::create([
            'dni' => '39999998', 'apellido' => 'Prueba', 'nombre' => 'Consola',
            'email' => 'consola@nep30.test', 'password' => 'secreto123',
        ]);
        $nuevo->assignRole('alumno');

        $this->assertTrue($nuevo->fresh()->hasRole('alumno'));
    }

    // ── #147: también en las tablas de catálogo ────────────

    /** Las tablas de catálogo que protege la migración de la #147 */
    private function tablasDeCatalogo(): array
    {
        return (require database_path('migrations/2026_12_20_000001_auditor_solo_lectura_en_catalogo.php'))::TABLAS;
    }

    public function test_cada_tabla_de_catalogo_tiene_sus_tres_triggers_de_solo_lectura(): void
    {
        foreach ($this->tablasDeCatalogo() as $tabla) {
            $eventos = collect(DB::select(
                "SELECT EVENT_MANIPULATION AS e FROM information_schema.TRIGGERS
                 WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = ? AND TRIGGER_NAME LIKE 'trg\_ro\_%'
                   AND ACTION_TIMING = 'BEFORE' AND ACTION_STATEMENT LIKE '%exigir_escritura%'",
                [$tabla]
            ))->pluck('e')->sort()->values()->all();

            $this->assertSame(['DELETE', 'INSERT', 'UPDATE'], $eventos, "tabla {$tabla}");
        }
    }

    public function test_el_auditor_no_crea_ni_cambia_ni_borra_en_el_catalogo(): void
    {
        $sede = DB::table('sedes')->first();
        $noticia = DB::table('noticias')->first();
        $curso = DB::table('cursos')->first();
        $admin = $this->usuario('admin@nep30.test')->id;   // antes de ponerse en el lugar del auditor
        $this->comoUsuario($this->usuario('auditor@nep30.test')->id);

        // Crear
        $this->assertSoloLectura(fn () => DB::table('sedes')->insert([
            'nombre' => 'Sede del auditor', 'tipo' => 'anexo', 'localidad' => 'Formosa',
            'latitud' => -26.18, 'longitud' => -58.17, 'activo' => true, 'created_at' => now(), 'updated_at' => now(),
        ]));
        $this->assertSoloLectura(fn () => DB::table('eventos')->insert([
            'titulo' => 'Evento del auditor', 'tipo' => 'institucional', 'fecha_inicio' => today(),
            'publico' => true, 'creado_por' => $admin, 'created_at' => now(), 'updated_at' => now(),
        ]));

        // Cambiar
        $this->assertSoloLectura(fn () => DB::table('sedes')->where('id', $sede->id)->update(['nombre' => 'Cambiada por el auditor']));
        $this->assertSoloLectura(fn () => DB::table('noticias')->where('id', $noticia->id)->update(['titulo' => 'Cambiada por el auditor']));
        $this->assertSoloLectura(fn () => DB::table('cursos')->where('id', $curso->id)->update(['cupo' => 1]));

        // Borrar
        $this->assertSoloLectura(fn () => DB::table('noticias')->where('id', $noticia->id)->delete());

        $this->comoUsuario(null);
        $this->assertDatabaseMissing('sedes', ['nombre' => 'Sede del auditor']);
        $this->assertDatabaseMissing('eventos', ['titulo' => 'Evento del auditor']);
        $this->assertDatabaseHas('sedes', ['id' => $sede->id, 'nombre' => $sede->nombre]);
        $this->assertDatabaseHas('noticias', ['id' => $noticia->id, 'titulo' => $noticia->titulo]);
        $this->assertDatabaseHas('cursos', ['id' => $curso->id, 'cupo' => $curso->cupo]);
    }

    public function test_el_auditor_no_toca_ninguna_tabla_de_catalogo(): void
    {
        $this->comoUsuario($this->usuario('auditor@nep30.test')->id);

        // Un borrado de una fila que no existe no dispara triggers; se borra una real con su clave
        foreach ($this->tablasDeCatalogo() as $tabla) {
            $fila = DB::table($tabla)->first();
            if ($fila === null) {
                continue;   // sin datos de prueba: lo cubre el test de los triggers
            }
            // Por la clave si tiene id; las tablas intermedias (sin id) por todas sus columnas, que son claves
            $donde = property_exists($fila, 'id') ? ['id' => $fila->id] : (array) $fila;
            $this->assertSoloLectura(fn () => DB::table($tabla)->where($donde)->delete());
        }
    }

    public function test_administrador_y_profesor_siguen_escribiendo_en_el_catalogo(): void
    {
        $sede = DB::table('sedes')->value('id');
        $noticia = DB::table('noticias')->value('id');

        $this->comoUsuario($this->usuario('admin@nep30.test')->id);
        DB::table('sedes')->where('id', $sede)->update(['telefono' => '370 4000000']);
        DB::table('noticias')->where('id', $noticia)->update(['titulo' => 'Cambiada por el administrador']);

        $this->comoUsuario($this->usuario('profesor@nep30.test')->id);
        $tarea = DB::table('tareas')->value('id');
        DB::table('tareas')->where('id', $tarea)->update(['titulo' => 'Cambiada por la profesora']);

        $this->assertDatabaseHas('sedes', ['id' => $sede, 'telefono' => '370 4000000']);
        $this->assertDatabaseHas('noticias', ['id' => $noticia, 'titulo' => 'Cambiada por el administrador']);
        $this->assertDatabaseHas('tareas', ['id' => $tarea, 'titulo' => 'Cambiada por la profesora']);
    }

    public function test_sin_usuario_logueado_se_escribe_en_el_catalogo(): void
    {
        $this->comoUsuario(null);

        DB::table('sedes')->where('id', DB::table('sedes')->value('id'))->update(['telefono' => '370 4111111']);

        $this->assertDatabaseHas('sedes', ['telefono' => '370 4111111']);
    }
}
