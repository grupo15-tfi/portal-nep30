<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * #199: una preinscripción aprobada se puede anular (pasa a «rechazada») mientras no tenga inscripción.
 * Cambia solo esa regla de trg_preinsc_bu; las demás quedan igual. No toca datos.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_preinsc_bu');
        DB::unprepared(self::trigger(<<<'SQL'
            IF OLD.estado = 'aprobada' AND NEW.estado = 'rechazada' THEN
                IF EXISTS (SELECT 1 FROM inscripciones WHERE preinscripcion_id = OLD.id) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No se anula una preinscripción que ya se dio de alta';
                END IF;
            ELSEIF OLD.estado IN ('aprobada','rechazada') AND NEW.estado <> OLD.estado THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Una preinscripción ya revisada no puede cambiar de estado';
            END IF;
            SQL));
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_preinsc_bu');
        DB::unprepared(self::trigger(<<<'SQL'
            IF OLD.estado IN ('aprobada','rechazada') AND NEW.estado <> OLD.estado THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Una preinscripción ya revisada no puede cambiar de estado';
            END IF;
            SQL));
    }

    private static function trigger(string $reglaDelEstado): string
    {
        return <<<SQL
            CREATE TRIGGER trg_preinsc_bu BEFORE UPDATE ON preinscripciones
            FOR EACH ROW
            BEGIN
                CALL exigir_escritura();
                {$reglaDelEstado}
                IF NEW.curso_id <> OLD.curso_id OR NEW.dni <> OLD.dni THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No se cambia el curso ni el DNI de una preinscripción: crear otra';
                END IF;
            END
            SQL;
    }
};
