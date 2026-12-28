<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * HU16 (#123, #205): de quién y de qué habla cada renglón de la auditoría, con nombres.
 * La auditoría guarda números internos; acá se buscan los datos que necesita FraseDeAuditoria:
 *   persona («Ana Pérez»), plan, sede, turno, materia y clase (fecha), los que correspondan a cada tabla.
 * Busca de a una tabla por vez con whereIn (nunca una consulta por renglón). Solo lee.
 */
class NombresDeAuditoria
{
    /**
     * @param  iterable<array>  $filas  renglones de RegistroDeAuditoria::buscar()
     * @return array<int, array<string, mixed>>  id del renglón → datos (vacío si el registro ya no existe)
     */
    public static function deRegistros(iterable $filas): array
    {
        $porTabla = collect($filas)->groupBy('tabla');
        $ids = fn (string $tabla) => $porTabla->get($tabla, collect())->pluck('registro_id')->filter()->unique()->values()->all();

        $cursadaDeNota = self::cursadasDeNotas($ids('evaluaciones'));
        $cursadas = self::cursadas([...$ids('inscripcion_materias'), ...array_values($cursadaDeNota)]);
        $usuarios = self::usuarios([...$ids('users'), ...$ids('model_has_roles')]);   // en model_has_roles, el registro es el usuario
        $preinscripciones = self::preinscripciones($ids('preinscripciones'));
        $inscripciones = self::inscripciones($ids('inscripciones'));
        $asistencias = self::asistencias($ids('asistencias'));
        $clases = self::clases($ids('clases'));

        $observaciones = self::observaciones($ids('observaciones'));

        $datos = [];
        foreach ($filas as $f) {
            $datos[$f['id']] = match ($f['tabla']) {
                'users', 'model_has_roles' => $usuarios[$f['registro_id']] ?? self::deLoGuardado($f),
                'observaciones'            => $observaciones[$f['registro_id']] ?? [],
                'preinscripciones'         => $preinscripciones[$f['registro_id']] ?? [],
                'inscripciones'            => $inscripciones[$f['registro_id']] ?? [],
                'inscripcion_materias'     => $cursadas[$f['registro_id']] ?? [],
                'evaluaciones'             => $cursadas[$cursadaDeNota[$f['registro_id']] ?? null] ?? [],
                'asistencias'              => $asistencias[$f['registro_id']] ?? [],
                'clases'                   => $clases[$f['registro_id']] ?? [],
                default                    => [],
            };
        }

        return $datos;
    }

    /** No consulta si no hay nada que buscar */
    private static function si(array $ids, callable $consulta): array
    {
        $ids = array_values(array_unique($ids));

        return $ids ? $consulta($ids) : [];
    }

    /** Si el usuario ya no está en la base, el nombre que tenía en ese momento */
    private static function deLoGuardado(array $f): array
    {
        $v = [...$f['antes'], ...$f['despues']];

        return isset($v['nombre'], $v['apellido']) ? ['persona' => "{$v['nombre']} {$v['apellido']}"] : [];
    }

    private static function usuarios(array $ids): array
    {
        return self::si($ids, fn ($ids) => DB::table('users')->whereIn('id', $ids)->get(['id', 'apellido', 'nombre'])
            ->mapWithKeys(fn ($u) => [$u->id => ['persona' => "{$u->nombre} {$u->apellido}"]])->all());
    }

    /** #200: el asunto y, si es de un curso, cuál. No se busca el detalle ni la respuesta */
    private static function observaciones(array $ids): array
    {
        return self::si($ids, fn ($ids) => DB::table('observaciones as o')
            ->leftJoin('cursos as c', 'c.id', '=', 'o.curso_id')
            ->leftJoin('planes_estudio as pl', 'pl.id', '=', 'c.plan_id')
            ->leftJoin('sedes as s', 's.id', '=', 'c.sede_id')
            ->whereIn('o.id', $ids)->get(['o.id', 'o.asunto', 'pl.nombre as plan', 's.nombre as sede', 'c.turno'])
            ->mapWithKeys(fn ($o) => [$o->id => array_filter(['asunto' => $o->asunto, 'plan' => $o->plan, 'sede' => $o->sede, 'turno' => $o->turno])])->all());
    }

    private static function preinscripciones(array $ids): array
    {
        return self::si($ids, fn ($ids) => DB::table('preinscripciones as p')
            ->join('cursos as c', 'c.id', '=', 'p.curso_id')
            ->join('planes_estudio as pl', 'pl.id', '=', 'c.plan_id')
            ->join('sedes as s', 's.id', '=', 'c.sede_id')
            ->whereIn('p.id', $ids)->get(['p.id', 'p.apellido', 'p.nombre', 'pl.nombre as plan', 's.nombre as sede', 'c.turno'])
            ->mapWithKeys(fn ($p) => [$p->id => ['persona' => "{$p->nombre} {$p->apellido}",
                'plan' => $p->plan, 'sede' => $p->sede, 'turno' => $p->turno]])->all());
    }

    private static function inscripciones(array $ids): array
    {
        return self::si($ids, fn ($ids) => DB::table('inscripciones as i')
            ->join('users as u', 'u.id', '=', 'i.alumno_id')
            ->join('cursos as c', 'c.id', '=', 'i.curso_id')
            ->join('planes_estudio as pl', 'pl.id', '=', 'c.plan_id')
            ->join('sedes as s', 's.id', '=', 'c.sede_id')
            ->whereIn('i.id', $ids)->get(['i.id', 'u.apellido', 'u.nombre', 'pl.nombre as plan', 's.nombre as sede', 'c.turno'])
            ->mapWithKeys(fn ($i) => [$i->id => ['persona' => "{$i->nombre} {$i->apellido}",
                'plan' => $i->plan, 'sede' => $i->sede, 'turno' => $i->turno]])->all());
    }

    /** Un alumno cursando una materia (inscripcion_materias) */
    private static function cursadas(array $ids): array
    {
        return self::si($ids, fn ($ids) => DB::table('inscripcion_materias as im')
            ->join('inscripciones as i', 'i.id', '=', 'im.inscripcion_id')
            ->join('users as u', 'u.id', '=', 'i.alumno_id')
            ->join('materias as m', 'm.id', '=', 'im.materia_id')
            ->join('cursos as c', 'c.id', '=', 'i.curso_id')
            ->join('planes_estudio as pl', 'pl.id', '=', 'c.plan_id')
            ->whereIn('im.id', $ids)->get(['im.id', 'u.apellido', 'u.nombre', 'm.nombre as materia', 'pl.nombre as plan'])
            ->mapWithKeys(fn ($r) => [$r->id => ['persona' => "{$r->nombre} {$r->apellido}",
                'plan' => $r->plan, 'materia' => $r->materia]])->all());
    }

    /**
     * A qué alumno y materia corresponde cada nota (nota → inscripcion_materias).
     * Una nota borrada ya no está en su tabla: se saca de lo que la auditoría guardó al cargarla o al borrarla.
     */
    private static function cursadasDeNotas(array $ids): array
    {
        $cursadas = self::si($ids, fn ($ids) => DB::table('evaluaciones')->whereIn('id', $ids)
            ->pluck('inscripcion_materia_id', 'id')->all());

        $borradas = self::si(array_diff($ids, array_keys($cursadas)), fn ($ids) => DB::table('auditoria')
            ->where('tabla', 'evaluaciones')->whereIn('accion', ['alta', 'baja'])->whereIn('registro_id', $ids)
            ->get(['registro_id', 'valores_anteriores', 'valores_nuevos'])
            ->mapWithKeys(fn ($r) => [$r->registro_id => json_decode($r->valores_nuevos ?? $r->valores_anteriores ?? '[]', true)['inscripcion_materia_id'] ?? null])
            ->filter()->all());

        return $cursadas + $borradas;
    }

    /** #177: una clase no es de una persona: se cuenta con la materia y el curso */
    private static function clases(array $ids): array
    {
        return self::si($ids, fn ($ids) => DB::table('clases as cl')
            ->join('curso_profesores as cp', 'cp.id', '=', 'cl.curso_profesor_id')
            ->join('materias as m', 'm.id', '=', 'cp.materia_id')
            ->join('cursos as c', 'c.id', '=', 'cp.curso_id')
            ->join('planes_estudio as pl', 'pl.id', '=', 'c.plan_id')
            ->join('sedes as s', 's.id', '=', 'c.sede_id')
            ->whereIn('cl.id', $ids)->get(['cl.id', 'cl.fecha', 'm.nombre as materia', 'pl.nombre as plan', 's.nombre as sede', 'c.turno'])
            ->mapWithKeys(fn ($r) => [$r->id => ['plan' => $r->plan, 'sede' => $r->sede, 'turno' => $r->turno,
                'materia' => $r->materia, 'clase' => Carbon::parse($r->fecha)]])->all());
    }

    private static function asistencias(array $ids): array
    {
        return self::si($ids, fn ($ids) => DB::table('asistencias as a')
            ->join('inscripciones as i', 'i.id', '=', 'a.inscripcion_id')
            ->join('users as u', 'u.id', '=', 'i.alumno_id')
            ->join('clases as cl', 'cl.id', '=', 'a.clase_id')
            ->join('curso_profesores as cp', 'cp.id', '=', 'cl.curso_profesor_id')
            ->join('materias as m', 'm.id', '=', 'cp.materia_id')
            ->whereIn('a.id', $ids)->get(['a.id', 'u.apellido', 'u.nombre', 'm.nombre as materia', 'cl.fecha'])
            ->mapWithKeys(fn ($r) => [$r->id => ['persona' => "{$r->nombre} {$r->apellido}",
                'materia' => $r->materia, 'clase' => Carbon::parse($r->fecha)]])->all());
    }
}
