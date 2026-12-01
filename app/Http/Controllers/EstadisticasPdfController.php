<?php

namespace App\Http\Controllers;

use App\Queries\EstadisticasDeAlumnos;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * #162: las estadísticas de alumnos por plan en PDF (A4 apaisado), para el Administrador y el Auditor.
 *   admin.estadisticas.pdf   → GET /admin/estadisticas/pdf?periodo=ID
 *   auditor.estadisticas.pdf → GET /auditor/estadisticas/pdf?periodo=ID
 * Los datos salen de EstadisticasDeAlumnos::de(), los mismos que muestra el Inicio. No lleva datos personales.
 */
class EstadisticasPdfController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $datos = EstadisticasDeAlumnos::de($request->integer('periodo') ?: null);
        $periodo = $datos['periodo'] ? str_replace([' · ', ' ', '.'], ['-', '-', ''], $datos['periodo']['nombre']) : 'sin-periodo';

        return Pdf::loadView('pdf.estadisticas', ['d' => $datos, 'emitido' => now()])
            ->setPaper('a4', 'landscape')
            ->download('estadisticas-alumnos-'.$periodo.'.pdf');
    }
}
