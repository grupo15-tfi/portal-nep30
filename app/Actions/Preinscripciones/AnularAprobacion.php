<?php

namespace App\Actions\Preinscripciones;

use App\Models\Preinscripcion;
use App\Notifications\AprobacionAnulada;
use App\Support\CorreoAspirante;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * #199: anular una preinscripción aprobada que todavía no se dio de alta (no se presentó, avisó que
 * no va a cursar o se la aprobó por error). Queda «rechazada», con el motivo, y la persona puede
 * volver a preinscribirse.
 * ejecutar(Preinscripcion $p, string $motivo): Preinscripcion · errores en `motivo` y `estado`.
 * La documentación registrada se limpia: la base solo la permite en una aprobada (chk_preinsc_doc_est).
 */
class AnularAprobacion
{
    public const YA_TIENE_ALTA = 'Ya se dio de alta: no se puede anular. Si no va a cursar, dale la baja desde Alumnos.';

    public static function ejecutar(Preinscripcion $preinscripcion, string $motivo): Preinscripcion
    {
        $datos = Validator::make(['motivo' => trim($motivo)], [
            'motivo' => ['required', 'string', 'max:500'],
        ], [
            'motivo.required' => 'Escribí el motivo: le llega al aspirante por correo.',
            'motivo.max'      => 'El motivo puede tener hasta 500 caracteres.',
        ])->validate();

        try {
            $preinscripcion = DB::transaction(function () use ($preinscripcion, $datos) {
                // Con bloqueo: otro administrador puede estar dándola de alta en este momento
                $p = Preinscripcion::lockForUpdate()->findOrFail($preinscripcion->id);

                if ($p->inscripcion()->exists()) {
                    throw ValidationException::withMessages(['estado' => self::YA_TIENE_ALTA]);
                }
                if ($p->estado !== 'aprobada') {
                    throw ValidationException::withMessages(['estado' => 'Solo se anula una preinscripción aprobada.']);
                }

                $p->forceFill([
                    'estado'            => 'rechazada',
                    'observacion'       => $datos['motivo'],
                    'revisado_por'      => Auth::id(),
                    'revisado_en'       => now(),
                    'documentacion_en'  => null,
                    'documentacion_por' => null,
                    'documentacion_obs' => null,
                ])->save();

                return $p;
            });
        } catch (QueryException $e) {
            throw ErroresDeLaBase::comoValidacion($e, 'estado');
        }

        CorreoAspirante::enviar($preinscripcion, new AprobacionAnulada($preinscripcion));

        return $preinscripcion;
    }
}
