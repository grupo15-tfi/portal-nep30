<?php

namespace App\Http\Controllers;

use App\Queries\EstadisticasAlumnos;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * #162: las estadísticas de alumnos por carrera en PDF (A4 apaisado), con el mismo mecanismo que el historial (#126).
 *   auditor.estadisticas.pdf → GET /auditor/estadisticas/pdf?periodo=ID&sede=ID
 *   admin.estadisticas.pdf   → GET /admin/estadisticas/pdf?periodo=ID&sede=ID
 * Los filtros son los mismos que eligió en la pantalla (sin período, el activo; sin sede, todas).
 * Solo cantidades y promedios: sin nombres, DNI ni datos individuales.
 */
class EstadisticasPdfController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $periodos = EstadisticasAlumnos::periodos();
        $periodo = $request->integer('periodo') ?: null;
        $periodo = $periodo && isset($periodos[$periodo]) ? $periodo : EstadisticasAlumnos::periodoPorDefecto();

        $sedes = $periodo ? EstadisticasAlumnos::sedes($periodo) : [];
        $sede = $request->integer('sede') ?: null;
        $sede = $sede && isset($sedes[$sede]) ? $sede : null;

        $filtros = $periodo ? 'Período '.$periodos[$periodo].' · '.($sede ? $sedes[$sede] : 'Todas las sedes') : 'Sin períodos cargados';

        return Pdf::loadView('pdf.estadisticas', [
            'planes'   => $periodo ? EstadisticasAlumnos::porPlan($periodo, $sede) : [],
            'total'    => $periodo ? EstadisticasAlumnos::total($periodo, $sede) : null,
            'abandono' => EstadisticasAlumnos::clasesDeAbandono(),
            'filtros'  => $filtros,
            'emitido'  => now(),
        ])
            ->setPaper('a4', 'landscape')
            ->download('estadisticas-alumnos-'.Str::slug($periodo ? $periodos[$periodo] : 'sin-periodo').($sede ? '-'.Str::slug($sedes[$sede]) : '').'.pdf');
    }
}
