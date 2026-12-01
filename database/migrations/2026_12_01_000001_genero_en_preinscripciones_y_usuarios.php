<?php

use App\Support\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #162 (pedido del PO, revisión del Sprint 4): género del alumno para las estadísticas por plan.
 * Lo carga el aspirante al preinscribirse y es opcional, con «Prefiero no decirlo» (Ley 25.326):
 *   varon | mujer | no_informa («Prefiero no decirlo») · NULL = sin dato (alumnos ya cargados).
 * No se suma a la auditoría de users/preinscripciones: se carga una sola vez, con el alta, y es un dato
 * personal que conviene no replicar (Ley 25.326, minimización).
 * Al dar de alta, pasa de la preinscripción al usuario alumno (DarDeAlta).
 */
return new class extends Migration
{
    private const VALORES = "genero IS NULL OR genero IN ('varon','mujer','no_informa')";

    public function up(): void
    {
        Schema::table('preinscripciones', function (Blueprint $table) {
            $table->string('genero', 12)->nullable()->after('fecha_nacimiento');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('genero', 12)->nullable()->after('fecha_nacimiento');
        });

        Restricciones::agregar('preinscripciones', ['chk_preinsc_genero' => self::VALORES]);
        Restricciones::agregar('users', ['chk_users_genero' => self::VALORES]);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT chk_users_genero');
        DB::statement('ALTER TABLE preinscripciones DROP CONSTRAINT chk_preinsc_genero');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('genero'));
        Schema::table('preinscripciones', fn (Blueprint $table) => $table->dropColumn('genero'));
    }
};
