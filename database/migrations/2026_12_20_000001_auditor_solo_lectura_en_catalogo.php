<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * #147: el rol Auditor también es de solo lectura, en la base, en las tablas de catálogo.
 * Hasta ahora exigir_escritura() solo estaba en las tablas sensibles (triggers_v4.4.sql).
 *
 * A cada tabla de esta lista se le agregan tres triggers BEFORE (INSERT, UPDATE, DELETE)
 * que llaman a exigir_escritura(). MySQL 5.7+ y MariaDB 10.2.3+ permiten varios triggers
 * por evento, así que no se tocan los que ya existen.
 *
 * Quedan afuera, a propósito, las tablas que la aplicación escribe aunque entre el Auditor:
 * sessions, cache, cache_locks, jobs, job_batches, failed_jobs, password_reset_tokens,
 * auditoria (la escriben los triggers), telefonos y users (su propio perfil).
 */
return new class extends Migration
{
    public const TABLAS = [
        'sedes', 'planes_estudio', 'materias', 'materia_correlativas', 'periodos_lectivos',
        'cursos', 'curso_profesores', 'clases', 'tareas', 'entregas',
        'noticias', 'secciones', 'eventos', 'avisos',
        'roles', 'permissions', 'role_has_permissions', 'model_has_permissions',
    ];

    private const EVENTOS = ['bi' => 'INSERT', 'bu' => 'UPDATE', 'bd' => 'DELETE'];

    public function up(): void
    {
        foreach (self::TABLAS as $tabla) {
            foreach (self::EVENTOS as $sufijo => $evento) {
                $nombre = "trg_ro_{$tabla}_{$sufijo}";
                DB::unprepared("DROP TRIGGER IF EXISTS `{$nombre}`");
                DB::unprepared("CREATE TRIGGER `{$nombre}` BEFORE {$evento} ON `{$tabla}` FOR EACH ROW CALL exigir_escritura()");
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLAS as $tabla) {
            foreach (array_keys(self::EVENTOS) as $sufijo) {
                DB::unprepared("DROP TRIGGER IF EXISTS `trg_ro_{$tabla}_{$sufijo}`");
            }
        }
    }
};
