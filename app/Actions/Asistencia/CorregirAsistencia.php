<?php

namespace App\Actions\Asistencia;

use App\Actions\Correcciones\VentanaDeCorreccion;
use App\Models\Asistencia;
use Illuminate\Validation\ValidationException;

/**
 * #177: el administrador corrige el estado de una asistencia, solo el mismo día en que se cargó.
 * La corrección queda en la auditoría (trg_asist_au) con el valor anterior y el nuevo.
 */
class CorregirAsistencia
{
    public static function ejecutar(Asistencia $asistencia, string $estado): Asistencia
    {
        VentanaDeCorreccion::controlar($asistencia);

        if (! array_key_exists($estado, Asistencia::ESTADOS)) {
            throw ValidationException::withMessages(['estado' => 'El estado tiene que ser presente, ausente, tarde o justificado.']);
        }

        if ($asistencia->estado !== $estado) {
            $asistencia->update(['estado' => $estado]);
        }

        return $asistencia;
    }
}
