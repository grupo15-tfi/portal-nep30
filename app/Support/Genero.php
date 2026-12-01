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
        'varon'      => 'Varón',
        'mujer'      => 'Mujer',
        'no_informa' => 'Prefiero no decirlo',
    ];

    /** Grupo de las estadísticas: varones | mujeres | sin_dato */
    public static function grupo(?string $genero): string
    {
        return match ($genero) {
            'mujer' => 'mujeres',
            'varon' => 'varones',
            default => 'sin_dato',
        };
    }
}
