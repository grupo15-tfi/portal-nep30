<?php

namespace App\Queries;

use App\Support\Genero;
use Illuminate\Support\Facades\DB;

/**
 * #162: estadísticas de alumnos por carrera (plan de estudio), de solo lectura (Auditor y Administrador).
 *
 * Contrato (#162):
 *   porPlan(int $periodoId, ?int $sedeId = null): array
 *     Una fila por plan con inscriptos en ese período (y sede, si se elige), ordenadas por nombre.
 *     Claves fijas: plan_id, plan, varones, mujeres, sin_dato, total, aprobados, desaprobados, abandono,
 *     cursando, promedio (nota, o null), asistencia (%, o null). Además: bajas (ver abajo).
 *   total(int $periodoId, ?int $sedeId = null): array   La misma fila sumando todos los planes (plan = «Total»).
 *   periodos(): array    [id => «2026 · anual»], el más nuevo primero.
 *   periodoPorDefecto(): ?int   El activo (o el más nuevo).
 *   sedes(int $periodoId): array   [id => nombre] de las sedes con cursos en ese período.
 *
 * Reglas (tabla del issue; el estado académico de cada inscripción es uno solo):
 *   bajas        → inscripción dada de baja (el issue no la define: se separa para no contarla como «cursando»)
 *   abandono     → activa y sus últimas N clases dictadas del curso son «ausente» seguidas (N = config nep30.abandono_clases).
 *                  Las justificadas y las llegadas tarde no son falta y cortan la racha. Si vuelve a venir, sale.
 *   aprobados    → acreditó todas las materias del plan
 *   desaprobados → alguna materia con nota final menor a la de aprobación del plan, o «libre»
 *   cursando     → el resto
 *   promedio     → de la nota final de las materias que la tienen
 *   asistencia   → presente, tarde y justificado sobre las clases dictadas (el criterio de validar_acreditacion)
 * Solo cantidades y promedios: no devuelve nombres, DNI ni datos individuales.
 */
class EstadisticasAlumnos
{
    public const COLUMNAS = ['varones', 'mujeres', 'sin_dato', 'total', 'aprobados', 'desaprobados', 'abandono', 'cursando', 'bajas'];

    /** Resultado ya calculado por período y sede, para no repetir las consultas en porPlan() y total() */
    private static array $memo = [];

    public static function porPlan(int $periodoId, ?int $sedeId = null): array
    {
        return self::calcular($periodoId, $sedeId)['planes'];
    }

    public static function total(int $periodoId, ?int $sedeId = null): array
    {
        return self::calcular($periodoId, $sedeId)['total'];
    }

    public static function periodos(): array
    {
        return DB::table('periodos_lectivos')
            ->orderByDesc('anio')->orderByDesc('cuatrimestre')->orderByDesc('id')
            ->get(['id', 'anio', 'cuatrimestre'])
            ->mapWithKeys(fn ($p) => [(int) $p->id => self::nombrePeriodo($p)])
            ->all();
    }

    public static function periodoPorDefecto(): ?int
    {
        $id = DB::table('periodos_lectivos')->where('estado', 'activo')
            ->orderByDesc('anio')->orderByDesc('cuatrimestre')->value('id')
            ?? DB::table('periodos_lectivos')->orderByDesc('anio')->orderByDesc('cuatrimestre')->value('id');

        return $id === null ? null : (int) $id;
    }

    public static function sedes(int $periodoId): array
    {
        return DB::table('sedes as s')
            ->join('cursos as c', 'c.sede_id', '=', 's.id')
            ->where('c.periodo_id', $periodoId)
            ->distinct()->orderBy('s.nombre')
            ->pluck('s.nombre', 's.id')
            ->mapWithKeys(fn ($nombre, $id) => [(int) $id => $nombre])
            ->all();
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

    /** Las N clases seguidas con ausente que cuentan como abandono */
    public static function clasesDeAbandono(): int
    {
        return max(1, (int) config('nep30.abandono_clases', 5));
    }

    private static function calcular(int $periodoId, ?int $sedeId): array
    {
        $clave = $periodoId.'-'.($sedeId ?? 0).'-'.self::clasesDeAbandono();
        if (app()->runningUnitTests()) {
            self::$memo = [];   // en las pruebas los datos cambian entre llamadas
        }
        if (isset(self::$memo[$clave])) {
            return self::$memo[$clave];
        }

        $inscripciones = DB::table('inscripciones as i')
            ->join('cursos as c', 'c.id', '=', 'i.curso_id')
            ->join('planes_estudio as p', 'p.id', '=', 'c.plan_id')
            ->join('users as u', 'u.id', '=', 'i.alumno_id')
            ->where('c.periodo_id', $periodoId)
            ->when($sedeId, fn ($q) => $q->where('c.sede_id', $sedeId))
            ->get(['i.id', 'i.estado', 'p.id as plan_id', 'p.nombre as plan', 'u.genero']);

        $ids = $inscripciones->pluck('id')->all();
        $materias = self::materias($ids);
        $rachas = self::rachasDeAusentes($ids);
        $asistencia = self::asistencia($ids);
        $abandono = self::clasesDeAbandono();

        $planes = [];
        $sumas = [];   // plan_id => [suma de notas finales, cantidad, presentes, clases]
        foreach ($inscripciones as $ins) {
            $planes[$ins->plan_id] ??= self::fila((int) $ins->plan_id, $ins->plan);
            $sumas[$ins->plan_id] ??= [0.0, 0, 0, 0];
            $m = $materias[$ins->id] ?? null;

            $planes[$ins->plan_id]['total']++;
            $planes[$ins->plan_id][Genero::grupo($ins->genero)]++;
            $planes[$ins->plan_id][self::estado($ins, $m, $rachas[$ins->id] ?? 0, $abandono)]++;

            $sumas[$ins->plan_id][0] += (float) ($m->suma_notas ?? 0);
            $sumas[$ins->plan_id][1] += (int) ($m->con_nota ?? 0);
            $sumas[$ins->plan_id][2] += $asistencia[$ins->id][0] ?? 0;
            $sumas[$ins->plan_id][3] += $asistencia[$ins->id][1] ?? 0;
        }

        $total = self::fila(0, 'Total');
        $totalSumas = [0.0, 0, 0, 0];
        foreach ($planes as $planId => $fila) {
            [$planes[$planId]['promedio'], $planes[$planId]['asistencia']] = self::promedios($sumas[$planId]);
            foreach (self::COLUMNAS as $columna) {
                $total[$columna] += $fila[$columna];
            }
            foreach ($sumas[$planId] as $k => $v) {
                $totalSumas[$k] += $v;
            }
        }
        [$total['promedio'], $total['asistencia']] = self::promedios($totalSumas);

        return self::$memo[$clave] = [
            'planes' => collect($planes)->sortBy('plan', SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
            'total'  => $total,
        ];
    }

    private static function fila(int $planId, string $plan): array
    {
        return ['plan_id' => $planId, 'plan' => $plan] + array_fill_keys(self::COLUMNAS, 0) + ['promedio' => null, 'asistencia' => null];
    }

    private static function estado(object $ins, ?object $m, int $racha, int $abandono): string
    {
        if ($ins->estado === 'baja') {
            return 'bajas';
        }
        if ($ins->estado === 'activa' && $racha >= $abandono) {
            return 'abandono';
        }
        if ($m && (int) $m->total > 0 && (int) $m->acreditadas === (int) $m->total) {
            return 'aprobados';
        }
        if ($m && ((int) $m->bajas > 0 || (int) $m->libres > 0)) {
            return 'desaprobados';
        }

        return 'cursando';
    }

    /** [promedio de notas finales, % de asistencia], con un decimal; null si no hay datos */
    private static function promedios(array $s): array
    {
        return [
            $s[1] > 0 ? round($s[0] / $s[1], 1) : null,
            $s[3] > 0 ? round(100 * $s[2] / $s[3], 1) : null,
        ];
    }

    /** inscripcion_id => {total, acreditadas, libres, bajas (nota final menor a la de aprobación), con_nota, suma_notas} */
    private static function materias(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('inscripcion_materias as im')
            ->join('inscripciones as i', 'i.id', '=', 'im.inscripcion_id')
            ->join('cursos as c', 'c.id', '=', 'i.curso_id')
            ->join('planes_estudio as p', 'p.id', '=', 'c.plan_id')
            ->whereIn('im.inscripcion_id', $ids)
            ->groupBy('im.inscripcion_id')
            ->selectRaw("im.inscripcion_id,
                COUNT(*) AS total,
                SUM(im.estado = 'acreditada') AS acreditadas,
                SUM(im.estado = 'libre') AS libres,
                SUM(im.nota_final IS NOT NULL AND im.nota_final < p.nota_aprobacion) AS bajas,
                SUM(im.nota_final IS NOT NULL) AS con_nota,
                COALESCE(SUM(im.nota_final), 0) AS suma_notas")
            ->get()
            ->keyBy('inscripcion_id')
            ->all();
    }

    /** inscripcion_id => clases dictadas seguidas con «ausente», contando desde la más reciente */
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
            if (isset($cortada[$id])) {
                continue;
            }
            if ($f->estado === 'ausente') {
                $rachas[$id]++;
            } else {
                $cortada[$id] = true;   // vino, llegó tarde o justificó: la racha termina acá
            }
        }

        return $rachas;
    }

    /** inscripcion_id => [presentes, clases dictadas] */
    private static function asistencia(array $ids): array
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
            ->mapWithKeys(fn ($f) => [$f->inscripcion_id => [(int) $f->presentes, (int) $f->clases]])
            ->all();
    }
}
