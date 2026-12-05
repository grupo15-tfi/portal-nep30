<?php

namespace Tests\Feature\Publico;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Correcciones del informe Lighthouse del 01/12/2026 (servidor de pruebas).
 */
class LighthouseAjustesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_las_pantallas_de_ingreso_tienen_meta_descripcion(): void
    {
        foreach (['/login', '/olvide-mi-contrasena'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('<meta name="description" content="', false);
        }
    }

    public function test_noticias_tiene_un_h2_antes_de_los_titulos_de_las_tarjetas(): void
    {
        $this->get('/noticias')
            ->assertOk()
            ->assertSeeInOrder(['<h1', '<h2 class="sr-only">Listado de noticias</h2>'], false);
    }

    public function test_sedes_abre_antes_la_conexion_con_los_mosaicos_y_tiene_un_solo_buscador(): void
    {
        $html = $this->get('/sedes')->assertOk()->getContent();

        $this->assertStringContainsString('<link rel="preconnect" href="https://tile.openstreetmap.org">', $html);
        // #149: el buscador es una sola <section>, con el id al que salta el enlace «Saltar al buscador»
        $this->assertSame(1, substr_count($html, 'aria-labelledby="titulo-buscar"'));
        $this->assertSame(1, substr_count($html, 'id="buscar-sede"'));
    }
}
