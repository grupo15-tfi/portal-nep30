<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Textos de la oferta pública (HU02) a partir de una fila de v_oferta_publica.
 * Los usan la tarjeta del curso y la página de detalle.
 */
class OfertaTexto
{
    public static function tipo(object $curso): string
    {
        return match ($curso->tipo) {
            'terminalidad'         => 'Terminalidad primaria',
            'capacitacion_laboral' => 'Capacitación laboral',
            default                => 'Formación profesional',
        };
    }

    /** «Turno tarde · Lunes a viernes · 14:00 a 18:00» (omite lo que no esté cargado) */
    public static function cursada(object $curso): string
    {
        $partes = ['Turno '.$curso->turno];

        if ($curso->dias) {
            $partes[] = $curso->dias;
        }
        if ($curso->hora_inicio && $curso->hora_fin) {
            $partes[] = substr($curso->hora_inicio, 0, 5).' a '.substr($curso->hora_fin, 0, 5);
        }

        return implode(' · ', $partes);
    }

    public static function cupos(object $curso): string
    {
        if ($curso->con_lista_espera) {
            return 'Sin cupo: Lista de espera';
        }

        return $curso->disponibles == 1 ? '1 cupo disponible' : "{$curso->disponibles} cupos disponibles";
    }

    /** Enlace a la preinscripción de HU04 (#52), o null mientras esa ruta no exista */
    public static function urlPreinscripcion(object $curso): ?string
    {
        return Route::has('preinscripcion.crear') ? route('preinscripcion.crear', $curso->curso_id) : null;
    }
    /**
     * #156: ilustración del rubro del plan (public/img/rubros), o null si no hay una para ese plan.
     * Son dibujos genéricos, sin personas: no hace falta consentimiento (Ley 25.326).
     */
    public static function imagen(object $curso): ?string
    {
        $nombre = Str::lower(Str::ascii($curso->plan));

        $rubros = [
            'peluquer'       => 'peluqueria',
            'belleza'        => 'belleza',
            'confeccion'     => 'confeccion',
            'modist'         => 'confeccion',
            'microemprend'   => 'microemprendimientos',
            'electric'       => 'electricista',
            'informatica'    => 'informatica',
            'evento'         => 'eventos',
            'servicios'      => 'servicios',
            'tejido'         => 'tejido',
            'primaria'       => 'primaria',
        ];

        foreach ($rubros as $clave => $archivo) {
            if (str_contains($nombre, $clave)) {
                return asset("img/rubros/{$archivo}.svg");
            }
        }

        return ($curso->tipo ?? null) === 'terminalidad' ? asset('img/rubros/primaria.svg') : null;
    }
}
