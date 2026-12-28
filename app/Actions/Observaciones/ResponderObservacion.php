<?php

namespace App\Actions\Observaciones;

use App\Models\Observacion;
use App\Notifications\ObservacionRespondida;
use App\Support\CorreoUsuario;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * #200: el Administrador responde una observación, una sola vez, y queda resuelta. Se le avisa por correo
 * al Auditor que la escribió. Errores en `respuesta` y en `observacion`.
 */
class ResponderObservacion
{
    public const YA_RESPONDIDA = 'Esta observación ya fue respondida.';

    public static function ejecutar(Observacion $observacion, string $respuesta): Observacion
    {
        if (! Auth::user()?->hasRole('administrador')) {
            throw ValidationException::withMessages(['observacion' => 'Solo un Administrador responde las observaciones.']);
        }

        $validos = Validator::make(['respuesta' => trim($respuesta)], [
            'respuesta' => ['required', 'string', 'min:5', 'max:2000'],
        ], [
            'respuesta.required' => 'Escribí la respuesta.',
            'respuesta.min'      => 'La respuesta tiene que tener al menos 5 caracteres.',
            'respuesta.max'      => 'La respuesta puede tener hasta 2000 caracteres.',
        ])->validate();

        $observacion = DB::transaction(function () use ($observacion, $validos) {
            // Con bloqueo: otro administrador puede estar respondiendo en este momento
            $o = Observacion::lockForUpdate()->findOrFail($observacion->id);

            if ($o->estado !== 'pendiente') {
                throw ValidationException::withMessages(['observacion' => self::YA_RESPONDIDA]);
            }

            $o->forceFill([
                'estado'         => 'resuelta',
                'respuesta'      => $validos['respuesta'],
                'respondida_por' => Auth::id(),
                'respondida_en'  => now(),
            ])->save();

            return $o;
        });

        if ($observacion->autor?->activo && ! $observacion->autor->trashed()) {
            CorreoUsuario::enviar([$observacion->autor], new ObservacionRespondida());
        }

        return $observacion;
    }
}
