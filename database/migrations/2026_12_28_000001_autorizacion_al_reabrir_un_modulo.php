<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Al reabrir un módulo cerrado otro día, la auditoría guarda quién lo autorizó y el motivo, como en las
 * correcciones de notas (#177). Cambia solo lo que registra trg_im_au. No toca datos.
 */
return new class extends Migration
{
    private const VALORES = "'estado', NEW.estado, 'nota_final', NEW.nota_final, 'fecha_acreditacion', NEW.fecha_acreditacion";

    public function up(): void
    {
        self::trigger('IF(@app_autorizo IS NULL, JSON_OBJECT('.self::VALORES.'), JSON_OBJECT('.self::VALORES.",
            'autorizo', CONVERT(@app_autorizo USING utf8mb4), 'motivo_correccion', CONVERT(@app_motivo_correccion USING utf8mb4)))");
    }

    public function down(): void
    {
        self::trigger('JSON_OBJECT('.self::VALORES.')');
    }

    private static function trigger(string $nuevos): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_im_au');
        DB::unprepared(<<<SQL
            CREATE TRIGGER trg_im_au AFTER UPDATE ON inscripcion_materias
            FOR EACH ROW
            BEGIN
                IF NOT (OLD.estado <=> NEW.estado) OR NOT (OLD.nota_final <=> NEW.nota_final) THEN
                    INSERT INTO auditoria (usuario_id, accion, tabla, registro_id, valores_anteriores, valores_nuevos, ip)
                    VALUES (@app_usuario_id, 'modificacion', 'inscripcion_materias', NEW.id,
                            JSON_OBJECT('estado', OLD.estado, 'nota_final', OLD.nota_final),
                            {$nuevos}, @app_ip);
                END IF;
            END
            SQL);
    }
};
