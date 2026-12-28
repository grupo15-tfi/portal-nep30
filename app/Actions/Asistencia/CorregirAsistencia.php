<?php

namespace App\Actions\Asistencia;

use App\Actions\Correcciones\VentanaDeCorreccion;
use App\Models\Asistencia;
use Illuminate\Validation\ValidationException;

/**
 * #177: el administrador corrige el estado de una asistencia. Si se cargó otro día, con la autorización
 * de la dirección: ['autorizo' => …, 'motivo' => …].
 * La corrección queda en la auditoría (trg_asist_au) con el valor anterior y el nuevo.
 */
class CorregirAsistencia
{
    public static function ejecutar(Asistencia $asistencia, string $estado, ?array $autorizacion = null): Asistencia
    {
        $autorizacion = VentanaDeCorreccion::controlar($asistencia, $autorizacion);

        if (! array_key_exists($estado, Asistencia::ESTADOS)) {
            throw ValidationException::withMessages(['estado' => 'El estado tiene que ser presente, ausente, tarde o justificado.']);
        }

        if ($asistencia->estado !== $estado) {
            VentanaDeCorreccion::aplicar($autorizacion, fn () => $asistencia->update(['estado' => $estado]));
        }

        return $asistencia;
    }
}
