<?php

namespace App\Actions\Alumnos;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * El administrador corrige los datos de un alumno ya dado de alta (por ejemplo, un correo mal escrito).
 * ejecutar(User $alumno, array $datos): bool · $datos: dni, apellido, nombre, email, fecha_nacimiento.
 * Devuelve true si le mandó el enlace para crear la contraseña: pasa si cambió el correo y nunca había entrado.
 * El cambio queda en la auditoría (trg_users_au). La preinscripción conserva lo que se escribió en su momento.
 */
class EditarDatos
{
    public static function ejecutar(User $alumno, array $datos): bool
    {
        if (! Auth::user()?->hasRole('administrador')) {
            throw ValidationException::withMessages(['datos' => 'Solo la administración corrige los datos de un alumno.']);
        }
        if (! $alumno->hasRole('alumno')) {
            throw ValidationException::withMessages(['datos' => 'Ese usuario no es un alumno.']);
        }

        $validos = Validator::make([
            'dni'              => preg_replace('/[.\s]/', '', (string) ($datos['dni'] ?? '')),
            'apellido'         => trim((string) ($datos['apellido'] ?? '')),
            'nombre'           => trim((string) ($datos['nombre'] ?? '')),
            'email'            => mb_strtolower(trim((string) ($datos['email'] ?? ''))),
            'fecha_nacimiento' => $datos['fecha_nacimiento'] ?? null,
        ], [
            'dni'              => ['required', 'regex:/^[0-9]{7,8}$/', Rule::unique('users', 'dni')->ignore($alumno->id)],
            'apellido'         => ['required', 'string', 'max:100'],
            'nombre'           => ['required', 'string', 'max:100'],
            'email'            => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($alumno->id)],
            'fecha_nacimiento' => ['required', 'date', 'after:1900-01-01', 'before:today'],
        ], [
            'dni.required'              => 'Escribí el DNI.',
            'dni.regex'                 => 'El DNI tiene que tener 7 u 8 números.',
            'dni.unique'                => 'Ya hay otro usuario con ese DNI.',
            'apellido.*'                => 'Escribí el apellido (hasta 100 letras).',
            'nombre.*'                  => 'Escribí el nombre (hasta 100 letras).',
            'email.required'            => 'Escribí el correo.',
            'email.email'               => 'El correo no es válido.',
            'email.max'                 => 'El correo es demasiado largo.',
            'email.unique'              => 'Ya hay otro usuario con ese correo.',
            'fecha_nacimiento.*'        => 'La fecha de nacimiento no es válida.',
        ])->validate();

        $correoAnterior = $alumno->email;
        $cambioElCorreo = mb_strtolower($correoAnterior) !== $validos['email'];

        if ($cambioElCorreo) {
            Password::broker()->deleteToken($alumno);   // el enlace que fue al correo anterior deja de servir
        }
        $alumno->update($validos);

        if (! $cambioElCorreo || ! $alumno->activo || $alumno->ultimo_acceso !== null) {
            return false;
        }

        try {
            $alumno->enviarEnlaceCrearContrasena();

            return true;
        } catch (Throwable $e) {
            Log::warning('No se pudo enviar el correo de alta al alumno', ['usuario_id' => $alumno->id, 'error' => $e::class]);

            return false;
        }
    }
}
