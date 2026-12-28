<?php

namespace Tests\Feature\Campus;

use App\Livewire\Alumno\Tareas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Tests\TestCase;

/** #175: si falla la subida de un archivo, el mensaje sale en español y orienta al usuario. */
class MensajesDeSubidaTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const NO_SUBIO = 'No se pudo subir el archivo. Revisá el formato y el tamaño máximo que se indican junto al campo, y probá de nuevo.';

    private const PESADO = 'El archivo es demasiado pesado. Revisá el tamaño máximo que se indica junto al campo.';

    public function test_si_la_subida_se_corta_el_mensaje_sale_en_espanol(): void
    {
        // Lo que llama Livewire desde el navegador cuando el servidor rechaza la subida
        $pantalla = Livewire::actingAs(User::where('email', 'alumno@nep30.test')->firstOrFail())
            ->test(Tareas::class)
            ->call('_uploadErrored', 'archivo', null, false)
            ->assertHasErrors('archivo');

        $this->assertSame(self::NO_SUBIO, $pantalla->errors()->first('archivo'));
    }

    public function test_si_supera_el_limite_de_php_el_mensaje_sale_en_espanol(): void
    {
        $rechazado = new UploadedFile(__FILE__, 'entrega.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);

        $this->assertSame(self::NO_SUBIO, $this->error($rechazado));
    }

    public function test_si_supera_el_limite_de_livewire_el_mensaje_sale_en_espanol(): void
    {
        $this->assertSame(self::PESADO, $this->error(UploadedFile::fake()->create('entrega.pdf', 13000, 'application/pdf')));
    }

    /** Valida como la subida temporal de Livewire (hasta 12 MB) */
    private function error(UploadedFile $archivo): string
    {
        return Validator::make(['files' => [$archivo]], ['files.*' => ['required', 'file', 'max:12288']])
            ->errors()->first('files.0');
    }
}
