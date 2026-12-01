<?php

namespace Tests\Feature\Publico;

use Tests\TestCase;

/**
 * #156: página «Sitio en construcción» (errors/503) que Laravel muestra con «php artisan down».
 */
class EnConstruccionTest extends TestCase
{
    public function test_la_pagina_en_construccion_se_arma_sola_sin_vite_ni_base_de_datos(): void
    {
        $html = view('errors.503')->render();

        $this->assertStringContainsString('<html lang="es">', $html);
        $this->assertStringContainsString('Estamos construyendo algo nuevo', $html);
        $this->assertStringContainsString('N.E.P. y F.P. N.º 30', $html);
        // Todo en el mismo archivo: no carga los recursos de Vite
        $this->assertStringNotContainsString('/build/assets/', $html);
    }

    public function test_respeta_reducir_movimiento_y_no_lo_indexan_los_buscadores(): void
    {
        $html = view('errors.503')->render();

        $this->assertStringContainsString('prefers-reduced-motion: reduce', $html);
        $this->assertStringContainsString('<meta name="robots" content="noindex">', $html);
    }
}
