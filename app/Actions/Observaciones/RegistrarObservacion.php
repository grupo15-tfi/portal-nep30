<?php

namespace App\Actions\Observaciones;

use App\Models\Observacion;
use App\Models\User;
use App\Notifications\ObservacionNueva;
use App\Support\CorreoUsuario;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * #200: el Auditor registra una observación y se avisa por correo a los administradores activos.
 * ejecutar(array $datos): Observacion · $datos: asunto, curso_id (null si es general), detalle.
 * Errores con esas mismas claves; si no es Auditor, en `observacion`.
 */
class RegistrarObservacion
{
    public static function ejecutar(array $datos): Observacion
    {
        if (! Auth::user()?->hasRole('auditor')) {
            throw ValidationException::withMessages(['observacion' => 'Solo el Auditor registra observaciones.']);
        }

        $validos = Validator::make([
            'asunto'   => trim((string) ($datos['asunto'] ?? '')),
            'curso_id' => ($datos['curso_id'] ?? null) ?: null,
            'detalle'  => trim((string) ($datos['detalle'] ?? '')),
        ], [
            'asunto'   => ['required', 'string', 'min:5', 'max:150'],
            'curso_id' => ['nullable', 'integer', 'exists:cursos,id'],
            'detalle'  => ['required', 'string', 'min:10', 'max:2000'],
        ], [
            'asunto.required'  => 'Escribí el asunto.',
            'asunto.min'       => 'El asunto tiene que tener al menos 5 caracteres.',
            'asunto.max'       => 'El asunto puede tener hasta 150 caracteres.',
            'curso_id.*'       => 'Elegí un curso de la lista o dejalo en «General».',
            'detalle.required' => 'Contá qué encontraste.',
            'detalle.min'      => 'Contá un poco más: el detalle tiene que tener al menos 10 caracteres.',
            'detalle.max'      => 'El detalle puede tener hasta 2000 caracteres.',
        ])->validate();

        $observacion = Observacion::create([...$validos, 'autor_id' => Auth::id()]);

        CorreoUsuario::enviar(User::role('administrador')->where('activo', true)->get(), new ObservacionNueva());

        return $observacion;
    }
}
