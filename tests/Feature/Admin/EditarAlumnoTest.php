<?php

namespace Tests\Feature\Admin;

use App\Actions\Alumnos\EditarDatos;
use App\Livewire\Admin\Alumnos\Index;
use App\Models\Inscripcion;
use App\Models\User;
use App\Notifications\CrearContrasena;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** La administración corrige los datos de un alumno ya dado de alta. Datos: Alumna Uno (30000001) y Alumno Dos (30000002). */
class EditarAlumnoTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->actingAs(User::where('email', 'admin@nep30.test')->firstOrFail());
    }

    private function alumna(): User
    {
        return User::where('dni', '30000001')->firstOrFail();
    }

    private function datos(array $cambios = []): array
    {
        return [...$this->alumna()->only('dni', 'apellido', 'nombre', 'email'), 'fecha_nacimiento' => '1990-05-10', ...$cambios];
    }

    private function errores(array $cambios): array
    {
        try {
            EditarDatos::ejecutar($this->alumna(), $this->datos($cambios));
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Se esperaba un error de validación.');
    }

    public function test_corrige_los_datos_desde_la_pantalla_y_queda_en_la_auditoria(): void
    {
        $alumna = $this->alumna();
        $inscripcion = Inscripcion::where('alumno_id', $alumna->id)->firstOrFail();

        Livewire::test(Index::class)->assertSee('Editar datos')
            ->call('abrirEdicion', $inscripcion->id)->assertSet('email', $alumna->email)->assertSet('dni', '30000001')
            ->set('apellido', '')->call('guardarDatos')->assertHasErrors('apellido')
            ->set('apellido', '  Gómez ')->set('dni', '30.000.009')->set('email', 'Correcta@Correo.com')->set('fecha_nacimiento', '1990-05-10')
            ->call('guardarDatos')->assertHasNoErrors()->assertSet('editarId', null)
            ->assertSee('Se guardaron los datos de Gómez');

        $alumna->refresh();
        $this->assertSame(['30000009', 'Gómez', 'correcta@correo.com', '1990-05-10'], [$alumna->dni, $alumna->apellido, $alumna->email, $alumna->fecha_nacimiento->toDateString()]);

        $fila = DB::table('auditoria')->where('tabla', 'users')->where('registro_id', $alumna->id)->orderByDesc('id')->first();
        $this->assertSame('alumno@nep30.test', json_decode($fila->valores_anteriores, true)['email']);
        $this->assertSame('correcta@correo.com', json_decode($fila->valores_nuevos, true)['email']);
    }

    public function test_si_nunca_entro_le_manda_el_enlace_al_correo_nuevo_y_anula_el_anterior(): void
    {
        $alumna = $this->alumna();
        $alumna->forceFill(['ultimo_acceso' => null])->save();
        $viejo = Password::broker()->createToken($alumna);

        $this->assertTrue(EditarDatos::ejecutar($alumna, $this->datos(['email' => 'nuevo@correo.com'])));

        Notification::assertSentTo($alumna, CrearContrasena::class);
        $this->assertFalse(Password::broker()->tokenExists($alumna->fresh(), $viejo));
    }

    public function test_si_ya_entro_o_no_cambio_el_correo_no_manda_nada(): void
    {
        $alumna = $this->alumna();
        $alumna->forceFill(['ultimo_acceso' => null])->save();
        $this->assertFalse(EditarDatos::ejecutar($alumna, $this->datos(['nombre' => 'Otra'])));

        $alumna->forceFill(['ultimo_acceso' => now()])->save();
        $this->assertFalse(EditarDatos::ejecutar($alumna, $this->datos(['email' => 'nuevo@correo.com'])));
        Notification::assertNothingSent();
    }

    public function test_no_acepta_datos_repetidos_ni_invalidos(): void
    {
        $this->assertSame(['Ya hay otro usuario con ese DNI.'], $this->errores(['dni' => '30000002'])['dni']);
        $this->assertSame(['Ya hay otro usuario con ese correo.'], $this->errores(['email' => 'PROFESOR@nep30.test'])['email']);
        foreach (['dni' => '123', 'email' => 'sin-arroba', 'nombre' => ' ', 'fecha_nacimiento' => now()->addDay()->toDateString()] as $campo => $valor) {
            $this->assertSame([$campo], array_keys($this->errores([$campo => $valor])));
        }
        $this->assertSame('alumno@nep30.test', $this->alumna()->email);
    }

    public function test_solo_la_administracion_y_solo_a_un_alumno(): void
    {
        $profesor = User::where('email', 'profesor@nep30.test')->firstOrFail();
        try {
            EditarDatos::ejecutar($profesor, $this->datos());
            $this->fail('No tenía que editar a un profesor');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('datos', $e->errors());
        }

        $this->actingAs($profesor);
        $this->assertArrayHasKey('datos', $this->errores(['nombre' => 'Otra']));
    }
}
