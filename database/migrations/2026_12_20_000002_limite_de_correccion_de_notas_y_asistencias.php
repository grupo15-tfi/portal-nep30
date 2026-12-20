<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * #177: la base refuerza la regla de corrección de notas y asistencias.
 * Antes de cambiar o borrar una fila de evaluaciones o asistencias, exigir_correccion():
 *   - rechaza si el usuario logueado (@app_usuario_id) no es Administrador, y
 *   - rechaza si la fila no se cargó hoy (pasada la medianoche queda cerrada).
 * Sin usuario logueado (consola, seeders) se permite, igual que exigir_escritura().
 * Los triggers de solo lectura del Auditor ya existentes corren antes y dan su propio mensaje.
 */
return new class extends Migration
{
    private const TRIGGERS = [
        'trg_corr_eval_bu'  => 'BEFORE UPDATE ON evaluaciones',
        'trg_corr_eval_bd'  => 'BEFORE DELETE ON evaluaciones',
        'trg_corr_asist_bu' => 'BEFORE UPDATE ON asistencias',
        'trg_corr_asist_bd' => 'BEFORE DELETE ON asistencias',
    ];

    public function up(): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS exigir_correccion');
        DB::unprepared(<<<'SQL'
            CREATE PROCEDURE exigir_correccion(IN creado DATETIME)
            READS SQL DATA
            BEGIN
                IF @app_usuario_id IS NOT NULL THEN
                    IF NOT EXISTS (SELECT 1 FROM model_has_roles mr JOIN roles r ON r.id = mr.role_id
                                   WHERE mr.model_id = @app_usuario_id AND mr.model_type = 'App\\Models\\User'
                                     AND r.name = 'administrador') THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las notas y las asistencias solo las corrige la administración';
                    END IF;
                    IF creado IS NULL OR DATE(creado) < CURDATE() THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El registro está cerrado: se podía corregir hasta las 23:59 del día de la carga';
                    END IF;
                END IF;
            END
            SQL);

        foreach (self::TRIGGERS as $nombre => $cuando) {
            DB::unprepared("DROP TRIGGER IF EXISTS `{$nombre}`");
            DB::unprepared("CREATE TRIGGER `{$nombre}` {$cuando} FOR EACH ROW CALL exigir_correccion(OLD.created_at)");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TRIGGERS) as $nombre) {
            DB::unprepared("DROP TRIGGER IF EXISTS `{$nombre}`");
        }
        DB::unprepared('DROP PROCEDURE IF EXISTS exigir_correccion');
    }
};
