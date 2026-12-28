<?php

namespace App\Queries;

use App\Models\Observacion;
use App\Models\User;

/**
 * #200: el número de la campanita.
 *   - Administrador: observaciones pendientes. Baja al responder, no al leer.
 *   - Auditor: respuestas a sus observaciones que todavía no abrió.
 * cuantas() devuelve null para los demás roles, que no la ven.
 */
class CampanitaDeObservaciones
{
    public static function cuantas(?User $usuario): ?int
    {
        return match ($usuario?->getRoleNames()->first()) {
            'administrador' => Observacion::where('estado', 'pendiente')->count(),
            'auditor'       => Observacion::where('autor_id', $usuario->id)->where('estado', 'resuelta')->whereNull('leida_en')->count(),
            default         => null,
        };
    }
}
