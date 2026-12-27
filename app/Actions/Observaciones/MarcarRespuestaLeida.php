<?php

namespace App\Actions\Observaciones;

use App\Models\Observacion;
use Illuminate\Support\Facades\Auth;

/** #200: el Auditor abrió la respuesta de su observación. Se anota una sola vez y su campanita baja. */
class MarcarRespuestaLeida
{
    public static function ejecutar(Observacion $observacion): void
    {
        if ($observacion->autor_id === Auth::id() && $observacion->respuestaNueva()) {
            $observacion->forceFill(['leida_en' => now()])->save();
        }
    }
}
