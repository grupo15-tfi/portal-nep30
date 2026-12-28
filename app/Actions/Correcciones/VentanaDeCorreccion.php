<?php

namespace App\Actions\Correcciones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * #177: quién y cuándo corrige una nota, una asistencia o una clase ya cargada.
 *   - El profesor solo carga: no corrige, ni siquiera el mismo día. El auditor solo ve.
 *   - El administrador corrige sin más hasta las 23:59 del día en que se cargó.
 *   - Después, solo con autorización de la dirección: hay que indicar quién autorizó y el motivo,
 *     y las dos cosas quedan en la auditoría.
 * La base lo refuerza con los triggers de exigir_correccion().
 *
 * Uso: $autorizacion = controlar($registro, $datos); aplicar($autorizacion, fn () => $registro->update(…));
 */
class VentanaDeCorreccion
{
    public const SOLO_ADMINISTRACION = 'Lo que ya está cargado solo lo corrige la administración.';

    public const CERRADO = 'Este registro está cerrado porque se cargó otro día. Para corregirlo hace falta la autorización de la dirección.';

    /**
     * Lanza el error si no se puede corregir.
     *
     * @param  array{autorizo?: string, motivo?: string}|null  $autorizacion  solo hace falta si el registro está cerrado
     * @param  string  $campo  la fecha que cuenta: cuándo se cargó o, en un módulo, cuándo se cerró (updated_at)
     * @return array{autorizo: string, motivo: string}|null  null si se corrige el mismo día
     */
    public static function controlar(Model $registro, ?array $autorizacion = null, string $campo = 'created_at'): ?array
    {
        if (! Auth::user()?->hasRole('administrador')) {
            throw ValidationException::withMessages(['correccion' => self::SOLO_ADMINISTRACION]);
        }

        if (self::abierto($registro, $campo)) {
            return null;
        }

        if ($autorizacion === null) {
            throw ValidationException::withMessages(['correccion' => self::CERRADO]);
        }

        return Validator::make([
            'autorizo' => trim((string) ($autorizacion['autorizo'] ?? '')),
            'motivo'   => trim((string) ($autorizacion['motivo'] ?? '')),
        ], [
            'autorizo' => ['required', 'string', 'min:3', 'max:150'],
            'motivo'   => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'autorizo.required' => 'Escribí quién de la dirección autorizó la corrección.',
            'autorizo.min'      => 'Escribí el nombre de quien autorizó.',
            'autorizo.max'      => 'Quién autorizó puede tener hasta 150 caracteres.',
            'motivo.required'   => 'Escribí el motivo de la corrección.',
            'motivo.min'        => 'Explicá un poco más el motivo.',
            'motivo.max'        => 'El motivo puede tener hasta 500 caracteres.',
        ])->validate();
    }

    /** Hace el cambio y, mientras dura, le dice a la base quién lo autorizó y por qué */
    public static function aplicar(?array $autorizacion, callable $cambio): mixed
    {
        try {
            DB::statement('SET @app_autorizo = ?, @app_motivo_correccion = ?',
                [$autorizacion['autorizo'] ?? null, $autorizacion['motivo'] ?? null]);

            return $cambio();
        } catch (QueryException $e) {
            // Por ejemplo, si justo pasó la medianoche entre que se controló y se guardó
            $texto = $e->errorInfo[2] ?? '';
            if (($e->errorInfo[0] ?? null) === '45000' && (str_contains($texto, 'está cerrado') || str_contains($texto, 'corrige la administración'))) {
                throw ValidationException::withMessages(['correccion' => $texto]);
            }
            throw $e;
        } finally {
            DB::statement('SET @app_autorizo = NULL, @app_motivo_correccion = NULL');
        }
    }

    /** ¿Se cargó hoy? (hasta las 23:59 del día de la carga) */
    public static function abierto(Model $registro, string $campo = 'created_at'): bool
    {
        return $registro->{$campo} !== null && $registro->{$campo}->isToday();
    }
}
