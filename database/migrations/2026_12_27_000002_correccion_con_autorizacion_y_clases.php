<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * #177 (respuesta del PO, 22/12): lo cargado otro día se puede corregir si la dirección lo autoriza.
 *   - exigir_correccion() acepta un registro cerrado solo si la aplicación dejó anotado quién autorizó
 *     (@app_autorizo) y el motivo (@app_motivo_correccion). Sin eso, lo rechaza como hasta ahora.
 *   - Las dos cosas quedan en la auditoría, junto con el valor anterior y el nuevo.
 *   - Las clases siguen la misma regla que las notas y las asistencias, y su corrección se audita.
 * No toca datos.
 */
return new class extends Migration
{
    public function up(): void
    {
        self::procedimiento('Las notas, las asistencias y las clases cargadas solo las corrige la administración', <<<'SQL'
            IF (creado IS NULL OR DATE(creado) < CURDATE())
               AND (COALESCE(TRIM(@app_autorizo), '') = '' OR COALESCE(TRIM(@app_motivo_correccion), '') = '') THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El registro está cerrado: para corregirlo hace falta la autorización de la dirección';
            END IF;
            SQL);

        foreach (['bu' => 'UPDATE', 'bd' => 'DELETE'] as $sufijo => $accion) {
            DB::unprepared("DROP TRIGGER IF EXISTS trg_corr_clase_{$sufijo}");
            DB::unprepared("CREATE TRIGGER trg_corr_clase_{$sufijo} BEFORE {$accion} ON clases FOR EACH ROW CALL exigir_correccion(OLD.created_at)");
        }

        self::auditarNotas(self::conAutorizacion("'tipo', NEW.tipo, 'nota', NEW.nota, 'fecha', NEW.fecha"));
        self::auditarAsistencias(self::conAutorizacion("'estado', NEW.estado"));

        $nuevos = self::conAutorizacion("'fecha', NEW.fecha, 'tema', NEW.tema, 'estado', NEW.estado");
        DB::unprepared('DROP TRIGGER IF EXISTS trg_clase_au');
        DB::unprepared(<<<SQL
            CREATE TRIGGER trg_clase_au AFTER UPDATE ON clases
            FOR EACH ROW
            BEGIN
                IF NOT (OLD.fecha <=> NEW.fecha) OR NOT (OLD.tema <=> NEW.tema) OR NOT (OLD.estado <=> NEW.estado) THEN
                    INSERT INTO auditoria (usuario_id, accion, tabla, registro_id, valores_anteriores, valores_nuevos, ip)
                    VALUES (@app_usuario_id, 'modificacion', 'clases', NEW.id,
                            JSON_OBJECT('fecha', OLD.fecha, 'tema', OLD.tema, 'estado', OLD.estado),
                            {$nuevos}, @app_ip);
                END IF;
            END
            SQL);
    }

    public function down(): void
    {
        foreach (['trg_clase_au', 'trg_corr_clase_bu', 'trg_corr_clase_bd'] as $trigger) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
        }

        self::auditarNotas("JSON_OBJECT('tipo', NEW.tipo, 'nota', NEW.nota, 'fecha', NEW.fecha)");
        self::auditarAsistencias("JSON_OBJECT('estado', NEW.estado)");

        self::procedimiento('Las notas y las asistencias solo las corrige la administración', <<<'SQL'
            IF creado IS NULL OR DATE(creado) < CURDATE() THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El registro está cerrado: se podía corregir hasta las 23:59 del día de la carga';
            END IF;
            SQL);
    }

    /** Los valores nuevos y, si hubo autorización, quién autorizó y por qué */
    private static function conAutorizacion(string $valores): string
    {
        return "IF(@app_autorizo IS NULL, JSON_OBJECT({$valores}),
            JSON_OBJECT({$valores}, 'autorizo', CONVERT(@app_autorizo USING utf8mb4),
                        'motivo_correccion', CONVERT(@app_motivo_correccion USING utf8mb4)))";
    }

    private static function procedimiento(string $mensajeDeRol, string $reglaDelCierre): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS exigir_correccion');
        DB::unprepared(<<<SQL
            CREATE PROCEDURE exigir_correccion(IN creado DATETIME)
            READS SQL DATA
            BEGIN
                IF @app_usuario_id IS NOT NULL THEN
                    IF NOT EXISTS (SELECT 1 FROM model_has_roles mr JOIN roles r ON r.id = mr.role_id
                                   WHERE mr.model_id = @app_usuario_id AND mr.model_type = 'App\\\\Models\\\\User'
                                     AND r.name = 'administrador') THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$mensajeDeRol}';
                    END IF;
                    {$reglaDelCierre}
                END IF;
            END
            SQL);
    }

    private static function auditarNotas(string $nuevos): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_eval_au');
        DB::unprepared(<<<SQL
            CREATE TRIGGER trg_eval_au AFTER UPDATE ON evaluaciones
            FOR EACH ROW
            INSERT INTO auditoria (usuario_id, accion, tabla, registro_id, valores_anteriores, valores_nuevos, ip)
            VALUES (@app_usuario_id, 'modificacion', 'evaluaciones', NEW.id,
                    JSON_OBJECT('tipo', OLD.tipo, 'nota', OLD.nota, 'fecha', OLD.fecha),
                    {$nuevos}, @app_ip)
            SQL);
    }

    private static function auditarAsistencias(string $nuevos): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_asist_au');
        DB::unprepared(<<<SQL
            CREATE TRIGGER trg_asist_au AFTER UPDATE ON asistencias
            FOR EACH ROW
            BEGIN
                IF NOT (OLD.estado <=> NEW.estado) THEN
                    INSERT INTO auditoria (usuario_id, accion, tabla, registro_id, valores_anteriores, valores_nuevos, ip)
                    VALUES (@app_usuario_id, 'modificacion', 'asistencias', NEW.id,
                            JSON_OBJECT('estado', OLD.estado, 'clase_id', OLD.clase_id, 'inscripcion_id', OLD.inscripcion_id),
                            {$nuevos}, @app_ip);
                END IF;
            END
            SQL);
    }
};
