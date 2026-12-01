<?php

namespace App\Support;

/**
 * #162: género del alumno (opcional). Una sola lista para el formulario, la validación y las estadísticas.
 * NULL (alumnos cargados antes de #162) y «Prefiero no decirlo» se cuentan juntos como «sin dato».
 */
class Genero
{
    /** Valor guardado => texto del formulario */
    public const OPCIONES = [
        'mujer'      => 'Mujer',
        'varon'      => 'Varón',
        'x'          => 'X (no binario)',
        'no_informa' => 'Prefiero no decirlo',
    ];

    /** Grupo de las estadísticas: mujeres | varones | x | sin_dato */
    public static function grupo(?string $genero): string
    {
        return match ($genero) {
            'mujer' => 'mujeres',
            'varon' => 'varones',
            'x'     => 'x',
            default => 'sin_dato',
        };
    }
}
