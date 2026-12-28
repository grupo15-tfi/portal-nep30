<?php

namespace App\Actions\Notas;

use App\Actions\Correcciones\VentanaDeCorreccion;
use App\Models\InscripcionMateria;
use Illuminate\Validation\ValidationException;

/**
 * El administrador reabre un módulo que se cerró por error: vuelve a «Cursando», sin nota final, y el
 * profesor lo puede cerrar de nuevo. Sigue la regla de las correcciones (#177): el mismo día, directo;
 * después, con la autorización de la dirección. Las notas del alumno no se tocan.
 */
class ReabrirModulo
{
    public static function ejecutar(InscripcionMateria $im, ?array $autorizacion = null): InscripcionMateria
    {
        $autorizacion = VentanaDeCorreccion::controlar($im, $autorizacion, 'updated_at');   // el día en que se cerró

        if (! in_array($im->estado, ['acreditada', 'pendiente'], true)) {
            throw ValidationException::withMessages(['correccion' => 'Este módulo no está cerrado.']);
        }

        VentanaDeCorreccion::aplicar($autorizacion, fn () => $im->update([
            'estado' => 'cursando', 'nota_final' => null, 'fecha_acreditacion' => null,
        ]));

        return $im->refresh();
    }
}
