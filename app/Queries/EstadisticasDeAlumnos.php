<?php

namespace App\Queries;

use App\Support\Genero;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * #162: estadísticas de alumnos por plan de estudio, de solo lectura (Administrador y Auditor).
 *
 * de(?int $periodoId): array
 *   periodo:  ['id', 'nombre'] del período elegido (o null si no hay ninguno)
 *   periodos: [id => nombre] para elegir
 *   abandono: cantidad de clases seguidas con ausente que cuentan como abandono (config nep30.abandono_clases)
 *   planes:   una fila por plan con inscriptos en ese período, ordenadas por nombre
 *   total:    la misma fila sumando todos los planes
 *
 * Cada fila: plan_id, plan, tipo, total, mujeres, varones, x, sin_dato,
 *            aprobados, desaprobados, abandono, cursando, bajas, promedio (nota, o null), asistencia (%, o null)
 *
 * Se cuenta una inscripción por alumno y curso. El estado académico de cada inscripción es uno solo:
 *   bajas        → la inscripción está dada de baja
 *   abandono     → activa y sus últimas N clases dictadas del curso son «ausente» (si vuelve a venir, sale)
 *   aprobados    → acreditó todos los módulos del plan
 *   desaprobados → algún módulo quedó «libre» o tiene nota final menor que la de aprobación del plan
 *   cursando     → el resto
 * Promedio: de todas las notas cargadas (evaluaciones). Asistencia: presente, tarde y justificado sobre
 * las clases dictadas (el mismo criterio que la acreditación, validar_acreditacion).
 */
class EstadisticasDeAlumnos
{
    public const COLUMNAS = ['total', 'mujeres', 'varones', 'x', 'sin_dato', 'aprobados', 'desaprobados', 'abandono', 'cursando', 'bajas'];

    public static function de(?int $periodoId = null): array
    {
        $periodos = DB::table('periodos_lectivos')
            ->orderByDesc('anio')->orderByDesc('cuatrimestre')->orderByDesc('id')
            ->get(['id', 'anio', 'cuatrimestre', 'estado']);

        $elegido = $periodos->firstWhere('id', $periodoId)
            ?? $periodos->firstWhere('estado', 'activo')
            ?? $periodos->first();

        $nombres = $periodos->mapWithKeys(fn ($p) => [$p->id => self::nombrePeriodo($p)])->all();
        $abandono = max(1, (int) config('nep30.abandono_clases', 5));

        if (! $elegido) {
            return ['periodo' => null, 'periodos' => [], 'abandono' => $abandono, 'planes' => [], 'total' => self::fila(0, 'Total', '')];
        }

        $inscripciones = DB::table('inscripciones as i')
            ->join('cursos as c', 'c.id', '=', 'i.curso_id')
            ->join('planes_estudio as p', 'p.id', '=', 'c.plan_id')
            ->join('users as u', 'u.id', '=', 'i.alumno_id')
            ->where('c.periodo_id', $elegido->id)
            ->get(['i.id', 'i.estado', 'p.id as plan_id', 'p.nombre as plan', 'p.tipo', 'p.nota_aprobacion', 'u.genero']);

        $ids = $inscripciones->pluck('id')->all();
        $modulos = self::modulos($ids);
        $rachas = self::rachasDeAusentes($ids);
        $asistencia = self::asistenciaPorInscripcion($ids);
        $notas = self::notasPorInscripcion($ids);

        $planes = [];
        $sumas = [];   // plan_id => [notas_suma, notas_cant, presentes, clases]
        foreach ($inscripciones as $ins) {
            $planes[$ins->plan_id] ??= self::fila($ins->plan_id, $ins->plan, $ins->tipo);
            $sumas[$ins->plan_id] ??= [0.0, 0, 0, 0];
            $fila = &$planes[$ins->plan_id];

            $fila['total']++;
            $fila[Genero::grupo($ins->genero)]++;
            $fila[self::estado($ins, $modulos[$ins->id] ?? null, $rachas[$ins->id] ?? 0, $abandono)]++;

            $sumas[$ins->plan_id][0] += $notas[$ins->id]['suma'] ?? 0;
            $sumas[$ins->plan_id][1] += $notas[$ins->id]['cantidad'] ?? 0;
            $sumas[$ins->plan_id][2] += $asistencia[$ins->id]['presentes'] ?? 0;
            $sumas[$ins->plan_id][3] += $asistencia[$ins->id]['clases'] ?? 0;
            unset($fila);
        }

        $total = self::fila(0, 'Total', '');
        $totalSumas = [0.0, 0, 0, 0];
        foreach ($planes as $planId => &$fila) {
            [$fila['promedio'], $fila['asistencia']] = self::promedios($sumas[$planId]);
            foreach (self::COLUMNAS as $columna) {
                $total[$columna] += $fila[$columna];
            }
            foreach ($sumas[$planId] as $k => $v) {
                $totalSumas[$k] += $v;
            }
        }
        unset($fila);
        [$total['promedio'], $total['asistencia']] = self::promedios($totalSumas);

        return [
            'periodo'  => ['id' => (int) $elegido->id, 'nombre' => $nombres[$elegido->id]],
            'periodos' => $nombres,
            'abandono' => $abandono,
            'planes'   => collect($planes)->sortBy('plan', SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
            'total'    => $total,
        ];
    }

    /** «2026 · anual» o «2026 · 1.er cuatrimestre» */
    public static function nombrePeriodo(object $p): string
    {
        return $p->anio.' · '.match ((int) $p->cuatrimestre) {
            1       => '1.er cuatrimestre',
            2       => '2.º cuatrimestre',
            default => 'anual',
        };
    }

    private static function fila(int $planId, string $plan, string $tipo): array
    {
        return ['plan_id' => $planId, 'plan' => $plan, 'tipo' => $tipo]
            + array_fill_keys(self::COLUMNAS, 0)
            + ['promedio' => null, 'asistencia' => null];
    }

    private static function estado(object $ins, ?object $modulos, int $racha, int $abandono): string
    {
        if ($ins->estado === 'baja') {
            return 'bajas';
        }
        if ($ins->estado === 'activa' && $racha >= $abandono) {
            return 'abandono';
        }
        if ($modulos && $modulos->total > 0 && (int) $modulos->acreditados === (int) $modulos->total) {
            return 'aprobados';
        }
        if ($modulos && ((int) $modulos->libres > 0 || (int) $modulos->bajos > 0)) {
            return 'desaprobados';
        }

        return 'cursando';
    }

    /** [promedio de notas, % de asistencia], con un decimal; null si no hay datos */
    private static function promedios(array $s): array
    {
        return [
            $s[1] > 0 ? round($s[0] / $s[1], 1) : null,
            $s[3] > 0 ? round(100 * $s[2] / $s[3], 1) : null,
        ];
    }

    /** inscripcion_id => {total, acreditados, libres, bajos} */
    private static function modulos(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return DB::table('inscripcion_materias as im')
            ->join('inscripciones as i', 'i.id', '=', 'im.inscripcion_id')
            ->join('cursos as c', 'c.id', '=', 'i.curso_id')
            ->join('planes_estudio as p', 'p.id', '=', 'c.plan_id')
            ->whereIn('im.inscripcion_id', $ids)
            ->groupBy('im.inscripcion_id')
            ->selectRaw("im.inscripcion_id,
                COUNT(*) AS total,
                SUM(im.estado = 'acreditada') AS acreditados,
                SUM(im.estado = 'libre') AS libres,
                SUM(im.nota_final IS NOT NULL AND im.nota_final < p.nota_aprobacion) AS bajos")
            ->get()
            ->keyBy('inscripcion_id');
    }

    /** inscripcion_id => cantidad de clases dictadas seguidas, desde la última, con «ausente» */
    private static function rachasDeAusentes(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $filas = DB::table('asistencias as a')
            ->join('clases as cl', 'cl.id', '=', 'a.clase_id')
            ->whereIn('a.inscripcion_id', $ids)
            ->where('cl.estado', 'dictada')
            ->orderBy('a.inscripcion_id')
            ->orderByDesc('cl.fecha')->orderByDesc('cl.hora_inicio')->orderByDesc('cl.id')
            ->get(['a.inscripcion_id', 'a.estado']);

        $rachas = [];
        $cortada = [];
        foreach ($filas as $f) {
            $id = $f->inscripcion_id;
            $rachas[$id] ??= 0;
            if (! empty($cortada[$id])) {
                continue;
            }
            if ($f->estado === 'ausente') {
                $rachas[$id]++;
            } else {
                $cortada[$id] = true;   // vino (o se justificó): la racha termina acá
            }
        }

        return $rachas;
    }

    /** inscripcion_id => [presentes, clases] sobre las clases dictadas */
    private static function asistenciaPorInscripcion(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('asistencias as a')
            ->join('clases as cl', 'cl.id', '=', 'a.clase_id')
            ->whereIn('a.inscripcion_id', $ids)
            ->where('cl.estado', 'dictada')
            ->groupBy('a.inscripcion_id')
            ->selectRaw("a.inscripcion_id, COUNT(*) AS clases, SUM(a.estado IN ('presente','tarde','justificado')) AS presentes")
            ->get()
            ->mapWithKeys(fn ($f) => [$f->inscripcion_id => ['presentes' => (int) $f->presentes, 'clases' => (int) $f->clases]])
            ->all();
    }

    /** inscripcion_id => [suma, cantidad] de las notas cargadas */
    private static function notasPorInscripcion(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('evaluaciones as e')
            ->join('inscripcion_materias as im', 'im.id', '=', 'e.inscripcion_materia_id')
            ->whereIn('im.inscripcion_id', $ids)
            ->groupBy('im.inscripcion_id')
            ->selectRaw('im.inscripcion_id, SUM(e.nota) AS suma, COUNT(*) AS cantidad')
            ->get()
            ->mapWithKeys(fn ($f) => [$f->inscripcion_id => ['suma' => (float) $f->suma, 'cantidad' => (int) $f->cantidad]])
            ->all();
    }
}
