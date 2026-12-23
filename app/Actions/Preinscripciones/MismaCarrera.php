<?php

namespace App\Actions\Preinscripciones;

use Illuminate\Support\Facades\DB;

/**
 * #176: una persona no puede estar inscripta en la misma carrera (plan) en dos cursos
 * a la vez, aunque sean de sedes o turnos distintos.
 *
 * Cuenta como «ya tiene la carrera», para ese DNI y ese plan:
 *   - una inscripción activa (por el alumno con ese DNI), o
 *   - una preinscripción pendiente o en lista de espera, o
 *   - una preinscripción aprobada que todavía no se dio de alta o cuya inscripción sigue activa.
 * No cuenta: una preinscripción rechazada, una inscripción dada de baja ni una finalizada.
 */
class MismaCarrera
{
    /** Mensaje neutro: no dice si es inscripción o preinscripción ni en qué sede (no revela datos) */
    public const MENSAJE = 'Ya hay una inscripción o preinscripción a esta carrera con ese DNI. Comunicate con la escuela.';

    public const MENSAJE_ALTA = 'Esa persona ya está inscripta en otro curso de esta carrera: no se puede dar de alta dos veces en la misma carrera.';

    /** ¿El DNI ya cursa o tiene un trámite abierto en el plan? */
    public static function tieneTramite(string $dni, int $planId): bool
    {
        return self::tieneInscripcionActiva($dni, $planId)
            || DB::table('preinscripciones as p')
                ->join('cursos as c', 'c.id', '=', 'p.curso_id')
                ->leftJoin('inscripciones as i', 'i.preinscripcion_id', '=', 'p.id')
                ->where('p.dni', $dni)
                ->where('c.plan_id', $planId)
                ->where(function ($q) {
                    $q->whereIn('p.estado', ['pendiente', 'en_espera'])
                        ->orWhere(fn ($q) => $q->where('p.estado', 'aprobada')
                            ->where(fn ($q) => $q->whereNull('i.id')->orWhere('i.estado', 'activa')));
                })
                ->exists();
    }

    /** ¿El alumno con ese DNI tiene una inscripción activa en un curso del plan? (red de seguridad del alta) */
    public static function tieneInscripcionActiva(string $dni, int $planId, ?int $exceptoCursoId = null): bool
    {
        return DB::table('inscripciones as i')
            ->join('users as u', 'u.id', '=', 'i.alumno_id')
            ->join('cursos as c', 'c.id', '=', 'i.curso_id')
            ->where('u.dni', $dni)
            ->where('c.plan_id', $planId)
            ->where('i.estado', 'activa')
            ->when($exceptoCursoId, fn ($q) => $q->where('i.curso_id', '<>', $exceptoCursoId))
            ->exists();
    }

    public static function planDelCurso(int $cursoId): int
    {
        return (int) DB::table('cursos')->where('id', $cursoId)->value('plan_id');
    }
}
