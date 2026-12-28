<?php

namespace App\Actions\Preinscripciones;

use App\Models\Curso;
use Illuminate\Support\Facades\DB;

/**
 * #176: una persona no puede estar inscripta en la misma carrera (plan) en dos cursos
 * del mismo período, aunque sean de sedes o turnos distintos.
 *
 * Cuenta como «ya tiene la carrera», para ese DNI, ese plan y ese período:
 *   - una inscripción activa (por el alumno con ese DNI), o
 *   - una preinscripción pendiente o en lista de espera, o
 *   - una preinscripción aprobada que todavía no se dio de alta o cuya inscripción sigue activa.
 * No cuenta: una preinscripción rechazada, una inscripción dada de baja ni una finalizada.
 *
 * Solo mira el período del curso elegido: las inscripciones de un año anterior quedan «activa»
 * si nadie las cierra, y una aprobada que nunca se presentó queda «aprobada». Sin esto, esas
 * personas no podrían volver a anotarse al año siguiente.
 */
class MismaCarrera
{
    /** Mensaje neutro: no dice si es inscripción o preinscripción ni en qué sede (no revela datos) */
    public const MENSAJE = 'Ya hay una inscripción o preinscripción a esta carrera con ese DNI. Comunicate con la escuela.';

    public const MENSAJE_ALTA = 'Esa persona ya está inscripta en otro curso de esta carrera: no se puede dar de alta dos veces en la misma carrera.';

    /** ¿El DNI ya cursa o tiene un trámite abierto en la carrera y el período de ese curso? */
    public static function tieneTramite(string $dni, Curso $curso): bool
    {
        return self::tieneInscripcionActiva($dni, $curso)
            || DB::table('preinscripciones as p')
                ->join('cursos as c', 'c.id', '=', 'p.curso_id')
                ->leftJoin('inscripciones as i', 'i.preinscripcion_id', '=', 'p.id')
                ->where('p.dni', $dni)
                ->where('c.plan_id', $curso->plan_id)
                ->where('c.periodo_id', $curso->periodo_id)
                ->where(function ($q) {
                    $q->whereIn('p.estado', ['pendiente', 'en_espera'])
                        ->orWhere(fn ($q) => $q->where('p.estado', 'aprobada')
                            ->where(fn ($q) => $q->whereNull('i.id')->orWhere('i.estado', 'activa')));
                })
                ->exists();
    }

    /** ¿El alumno con ese DNI tiene una inscripción activa en la carrera y el período de ese curso? */
    public static function tieneInscripcionActiva(string $dni, Curso $curso): bool
    {
        return DB::table('inscripciones as i')
            ->join('users as u', 'u.id', '=', 'i.alumno_id')
            ->join('cursos as c', 'c.id', '=', 'i.curso_id')
            ->where('u.dni', $dni)
            ->where('c.plan_id', $curso->plan_id)
            ->where('c.periodo_id', $curso->periodo_id)
            ->where('i.estado', 'activa')
            ->exists();
    }
}
