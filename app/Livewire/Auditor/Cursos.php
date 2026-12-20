<?php

namespace App\Livewire\Auditor;

use App\Models\Curso;
use App\Models\PeriodoLectivo;
use App\Models\Sede;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * #178: el Auditor consulta los cursos, de solo lectura, con filtros.
 * La misma lista sirve para «Asistencia y notas» (#180): cambia a qué parte del curso lleva «Ver».
 */
class Cursos extends Component
{
    /** 'cursos' (abre alumnos y profesores) o 'asistencia' (abre la asistencia del curso) */
    public string $modo = 'cursos';

    #[Url(except: '')]
    public string $sede = '';

    #[Url(except: '')]
    public string $periodo = '';

    #[Url(except: '')]
    public string $estado = '';

    #[Url(except: '')]
    public string $buscar = '';

    public function mount(string $modo = 'cursos'): void
    {
        $this->modo = $modo === 'asistencia' ? 'asistencia' : 'cursos';
    }

    public function limpiar(): void
    {
        $this->reset(['sede', 'periodo', 'estado', 'buscar']);
    }

    public function render()
    {
        $cursos = Curso::query()
            ->join('v_cupos_disponibles as v', 'v.curso_id', '=', 'cursos.id')
            ->select('cursos.*', 'v.inscriptos')
            ->selectSub(
                DB::table('curso_profesores')->whereColumn('curso_profesores.curso_id', 'cursos.id')->selectRaw('COUNT(DISTINCT profesor_id)'),
                'profesores'
            )
            ->with(['sede', 'planEstudio', 'periodoLectivo'])
            ->when($this->sede !== '', fn ($q) => $q->where('cursos.sede_id', (int) $this->sede))
            ->when($this->periodo !== '', fn ($q) => $q->where('cursos.periodo_id', (int) $this->periodo))
            ->when($this->estado !== '', fn ($q) => $q->where('cursos.estado', $this->estado))
            ->when(trim($this->buscar) !== '', fn ($q) => $q->whereHas('planEstudio',
                fn ($p) => $p->where('nombre', 'like', '%'.trim($this->buscar).'%')))
            ->orderByDesc('cursos.periodo_id')
            ->orderBy('cursos.id')
            ->get()
            ->sortBy(fn (Curso $c) => [$c->periodoLectivo->anio * -1, $c->sede->nombre, $c->planEstudio->nombre, $c->turno])
            ->values();

        return view('livewire.auditor.cursos', [
            'cursos'   => $cursos,
            'sedes'    => Sede::orderBy('nombre')->get(['id', 'nombre']),
            'periodos' => PeriodoLectivo::orderByDesc('anio')->orderBy('cuatrimestre')->get(),
            'destino'  => $this->modo === 'asistencia' ? 'asistencia' : 'personas',
        ]);
    }
}
