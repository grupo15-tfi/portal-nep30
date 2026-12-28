<?php

use App\Support\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #200: observaciones del Auditor, con una respuesta del Administrador.
 * Es la única tabla en la que escribe el Auditor: por eso no usa exigir_escritura(), tiene sus propias reglas.
 * El texto original no se cambia ni se borra nunca, tampoco desde la consola.
 * En la auditoría van el curso, el asunto y el estado, pero no el detalle ni la respuesta (Ley 25.326).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('observaciones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('autor_id');
            $table->unsignedBigInteger('curso_id')->nullable();   // NULL = general
            $table->string('asunto', 150);
            $table->text('detalle');
            $table->string('estado', 20)->default('pendiente');
            $table->text('respuesta')->nullable();
            $table->unsignedBigInteger('respondida_por')->nullable();
            $table->dateTime('respondida_en')->nullable();
            $table->dateTime('leida_en')->nullable();             // cuándo el Auditor abrió la respuesta
            $table->timestamps();
            $table->foreign('autor_id', 'fk_obs_autor')->references('id')->on('users');
            $table->foreign('curso_id', 'fk_obs_curso')->references('id')->on('cursos');
            $table->foreign('respondida_por', 'fk_obs_responde')->references('id')->on('users');
            $table->index(['estado', 'created_at'], 'idx_obs_estado');
            $table->index(['autor_id', 'estado', 'leida_en'], 'idx_obs_autor');
        });
        Restricciones::agregar('observaciones', [
            'chk_obs_estado'    => "estado IN ('pendiente','resuelta')",
            'chk_obs_resuelta'  => "estado <> 'resuelta' OR (respuesta IS NOT NULL AND respondida_por IS NOT NULL AND respondida_en IS NOT NULL)",
            'chk_obs_pendiente' => "estado <> 'pendiente' OR (respuesta IS NULL AND respondida_por IS NULL AND respondida_en IS NULL AND leida_en IS NULL)",
        ]);

        $esRol = fn (string $rol) => "EXISTS (SELECT 1 FROM model_has_roles mr JOIN roles r ON r.id = mr.role_id
                        WHERE mr.model_id = @app_usuario_id AND mr.model_type = 'App\\\\Models\\\\User' AND r.name = '{$rol}')";

        DB::unprepared(<<<SQL
            CREATE TRIGGER trg_obs_bi BEFORE INSERT ON observaciones
            FOR EACH ROW
            BEGIN
                IF @app_usuario_id IS NOT NULL
                   AND (NOT {$esRol('auditor')} OR NEW.autor_id <> @app_usuario_id OR NEW.estado <> 'pendiente') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Solo el Auditor registra observaciones, y a su nombre';
                END IF;
            END
            SQL);

        // CAST … AS BINARY: sin eso, cambiar una mayúscula o un acento no se nota
        DB::unprepared(<<<SQL
            CREATE TRIGGER trg_obs_bu BEFORE UPDATE ON observaciones
            FOR EACH ROW
            BEGIN
                IF NEW.id <> OLD.id OR NEW.autor_id <> OLD.autor_id OR NOT (NEW.curso_id <=> OLD.curso_id)
                   OR CAST(NEW.asunto AS BINARY) <> CAST(OLD.asunto AS BINARY)
                   OR CAST(NEW.detalle AS BINARY) <> CAST(OLD.detalle AS BINARY)
                   OR NOT (NEW.created_at <=> OLD.created_at) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Una observación enviada no se puede modificar';
                END IF;
                IF OLD.estado = 'resuelta' THEN
                    IF NEW.estado <> OLD.estado OR CAST(NEW.respuesta AS BINARY) <> CAST(OLD.respuesta AS BINARY)
                       OR NEW.respondida_por <> OLD.respondida_por OR NEW.respondida_en <> OLD.respondida_en THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Esta observación ya fue respondida';
                    END IF;
                    IF NOT (NEW.leida_en <=> OLD.leida_en)
                       AND (OLD.leida_en IS NOT NULL OR (@app_usuario_id IS NOT NULL AND @app_usuario_id <> OLD.autor_id)) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La lectura de la respuesta la marca su autor, una sola vez';
                    END IF;
                ELSEIF NEW.estado = 'resuelta' THEN
                    IF @app_usuario_id IS NOT NULL AND (NOT {$esRol('administrador')} OR NOT (NEW.respondida_por <=> @app_usuario_id)) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Solo un Administrador responde una observación, y a su nombre';
                    END IF;
                    SET NEW.leida_en = NULL;
                END IF;
            END
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER trg_obs_bd BEFORE DELETE ON observaciones
            FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las observaciones no se borran'
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER trg_obs_ai AFTER INSERT ON observaciones
            FOR EACH ROW
            INSERT INTO auditoria (usuario_id, accion, tabla, registro_id, valores_nuevos, ip)
            VALUES (@app_usuario_id, 'alta', 'observaciones', NEW.id,
                    JSON_OBJECT('curso_id', NEW.curso_id, 'asunto', NEW.asunto, 'estado', NEW.estado), @app_ip)
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER trg_obs_au AFTER UPDATE ON observaciones
            FOR EACH ROW
            BEGIN
                IF NEW.estado <> OLD.estado THEN
                    INSERT INTO auditoria (usuario_id, accion, tabla, registro_id, valores_anteriores, valores_nuevos, ip)
                    VALUES (@app_usuario_id, 'modificacion', 'observaciones', NEW.id,
                            JSON_OBJECT('curso_id', OLD.curso_id, 'asunto', OLD.asunto, 'estado', OLD.estado),
                            JSON_OBJECT('curso_id', NEW.curso_id, 'asunto', NEW.asunto, 'estado', NEW.estado), @app_ip);
                END IF;
            END
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('observaciones');   // se lleva sus triggers
    }
};
