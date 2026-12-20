<?php

namespace App\Actions\Correcciones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * #177: quién y hasta cuándo se corrige una nota o una asistencia.
 *   - El profesor solo carga: no corrige, ni siquiera el mismo día.
 *   - Corrige solo el administrador, y solo hasta las 23:59 del día en que se cargó el registro.
 *   - Pasada la medianoche el registro queda cerrado para todos. El auditor solo ve.
 * La base lo refuerza con los triggers de exigir_correccion() (migración de la #177).
 */
class VentanaDeCorreccion
{
    public const SOLO_ADMINISTRACION = 'Las notas y las asistencias cargadas solo las corrige la administración, el mismo día de la carga.';

    public const CERRADO = 'El registro está cerrado: se podía corregir hasta las 23:59 del día en que se cargó.';

    /** Lanza el error si el usuario logueado no puede corregir ese registro */
    public static function controlar(Model $registro): void
    {
        if (! Auth::user()?->hasRole('administrador')) {
            throw ValidationException::withMessages(['correccion' => self::SOLO_ADMINISTRACION]);
        }

        if (! self::abierto($registro)) {
            throw ValidationException::withMessages(['correccion' => self::CERRADO]);
        }
    }

    /** ¿Se cargó hoy? (hasta las 23:59 del día de la carga) */
    public static function abierto(Model $registro): bool
    {
        return $registro->created_at !== null && $registro->created_at->isToday();
    }
}
