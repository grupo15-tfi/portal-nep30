<?php

namespace App\Actions\Alumnos;

use App\Models\Curso;
use Illuminate\Support\Facades\DB;

/**
 * #174: un alumno no puede quedar activo en dos cursos que se dictan a la misma hora.
 *
 * Choca con otra inscripción activa del mismo DNI, en el mismo período, si:
 *   - los dos cursos tienen hora de inicio y de fin, y los horarios se pisan
 *     (uno empieza antes de que termine el otro; 08 a 10 y 10 a 12 no se pisan), o
 *   - a alguno le falta el horario y tienen el mismo turno.
 *
 * Limitación conocida: cursos.dias es texto libre, así que no se comparan los días.
 */
class ChoqueDeHorario
{
    /** El curso activo del alumno que choca con el nuevo, o null si no hay choque */
    public static function con(string $dni, Curso $nuevo): ?object
    {
        return DB::table('inscripciones as i')
            ->join('users as u', 'u.id', '=', 'i.alumno_id')
            ->join('cursos as c', 'c.id', '=', 'i.curso_id')
            ->join('planes_estudio as p', 'p.id', '=', 'c.plan_id')
            ->join('sedes as s', 's.id', '=', 'c.sede_id')
            ->where('u.dni', $dni)
            ->where('i.estado', 'activa')
            ->where('c.periodo_id', $nuevo->periodo_id)
            ->where('c.id', '<>', $nuevo->id)
            ->select('c.id', 'p.nombre as plan', 's.nombre as sede', 'c.turno', 'c.hora_inicio', 'c.hora_fin')
            ->get()
            ->first(fn ($otro) => self::sePisan($otro, $nuevo));
    }

    private static function sePisan(object $otro, Curso $nuevo): bool
    {
        $horas = [$otro->hora_inicio, $otro->hora_fin, $nuevo->hora_inicio, $nuevo->hora_fin];

        if (in_array(null, $horas, true)) {
            return $otro->turno === $nuevo->turno;
        }

        [$ini1, $fin1, $ini2, $fin2] = array_map(fn ($h) => substr((string) $h, 0, 5), $horas);

        return $ini1 < $fin2 && $ini2 < $fin1;   // «HH:MM» se compara bien como texto
    }

    public static function mensaje(object $otro): string
    {
        $horario = $otro->hora_inicio && $otro->hora_fin
            ? ', de '.substr($otro->hora_inicio, 0, 5).' a '.substr($otro->hora_fin, 0, 5)
            : '';

        return "Ya está inscripto en otro curso en ese horario: {$otro->plan} ({$otro->sede}, turno {$otro->turno}{$horario}).";
    }
}
