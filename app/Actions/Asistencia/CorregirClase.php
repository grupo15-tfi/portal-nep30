<?php

namespace App\Actions\Asistencia;

use App\Actions\Correcciones\VentanaDeCorreccion;
use App\Models\Clase;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * #177: el administrador corrige la fecha, el tema o el estado de una clase (por ejemplo, una que el
 * profesor marcó como suspendida sin querer). Si se cargó otro día, con la autorización de la dirección.
 * ejecutar(Clase $clase, array $datos, ?array $autorizacion): Clase · $datos: fecha, tema, estado.
 * No toca la asistencia ya cargada. Queda en la auditoría (trg_clase_au).
 */
class CorregirClase
{
    public static function ejecutar(Clase $clase, array $datos, ?array $autorizacion = null): Clase
    {
        $autorizacion = VentanaDeCorreccion::controlar($clase, $autorizacion);

        // Las horas no se corrigen acá, pero hacen falta para controlar que no se repita
        $validos = GuardarClase::validar($clase->cursoProfesor, [
            ...$datos,
            'hora_inicio' => $clase->hora_inicio ? substr($clase->hora_inicio, 0, 5) : null,
            'hora_fin'    => $clase->hora_fin ? substr($clase->hora_fin, 0, 5) : null,
        ], $clase);

        $clase->fill(['fecha' => $validos['fecha'], 'tema' => $validos['tema'] ?? null, 'estado' => $validos['estado']]);

        if ($clase->isDirty()) {
            try {
                VentanaDeCorreccion::aplicar($autorizacion, fn () => $clase->save());
            } catch (QueryException $e) {
                if (($e->errorInfo[1] ?? null) === 1062) {
                    throw ValidationException::withMessages(['fecha' => GuardarClase::REPETIDA]);
                }
                throw $e;
            }
        }

        return $clase;
    }
}
