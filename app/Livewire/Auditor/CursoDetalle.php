<?php

namespace App\Livewire\Auditor;

use App\Models\Curso;
use App\Models\CursoProfesor;
use App\Models\Inscripcion;
use App\Models\InscripcionMateria;
use App\Models\Tarea;
use App\Queries\EntregasDeLaTarea;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * #178 y #179: detalle de un curso para el Auditor, de solo lectura.
 *   - personas:   alumnos (con su estado) y profesores (con su materia y estado)
 *   - asistencia: porcentaje de cada alumno activo en cada materia
 *   - notas:      notas, nota final y estado de cada alumno activo en cada materia
 *   - entregas:   por tarea, quién entregó, cuándo y si fue fuera de término
 * No hay ninguna acción que escriba.
 */
class CursoDetalle extends Component
{
    public const PESTANAS = [
        'personas'   => 'Alumnos y profesores',
        'asistencia' => 'Asistencia',
        'notas'      => 'Notas',
        'entregas'   => 'Entregas de tareas',
    ];

    public Curso $curso;

    #[Url(except: 'personas')]
    public string $ver = 'personas';

    /** Tarea elegida en «Entregas» (id como texto: el desplegable manda '' cuando no hay ninguna) */
    #[Url(except: '')]
    public string $tarea = '';

    public function mount(Curso $curso): void
    {
        $this->curso = $curso->load(['sede', 'planEstudio', 'periodoLectivo']);
        if (! array_key_exists($this->ver, self::PESTANAS)) {
            $this->ver = 'personas';
        }
    }

    public function mostrar(string $pestana): void
    {
        $this->ver = array_key_exists($pestana, self::PESTANAS) ? $pestana : 'personas';
    }

    private function inscripciones()
    {
        return Inscripcion::where('curso_id', $this->curso->id)
            ->with(['alumno' => fn ($q) => $q->withTrashed()])
            ->get()
            ->sortBy(fn (Inscripcion $i) => [$i->estado !== 'activa', mb_strtolower($i->alumno->apellido.' '.$i->alumno->nombre)])
            ->values();
    }

    private function materias()
    {
        return $this->curso->materiasDelPlan()->get();   // por ciclo y nombre
    }

    public function render()
    {
        if (! array_key_exists($this->ver, self::PESTANAS)) {
            $this->ver = 'personas';   // ?ver= con un valor que no existe
        }
        $datos = ['pestanas' => self::PESTANAS];

        if ($this->ver === 'personas') {
            $datos['alumnos'] = $this->inscripciones();
            $datos['profesores'] = CursoProfesor::where('curso_id', $this->curso->id)
                ->with(['profesor' => fn ($q) => $q->withTrashed(), 'materia'])
                ->get()
                ->sortBy(fn (CursoProfesor $cp) => [$cp->materia->nombre, $cp->profesor?->apellido])
                ->values();
        }

        if ($this->ver === 'asistencia') {
            $activas = $this->inscripciones()->where('estado', 'activa')->values();
            $datos['alumnos'] = $activas;
            $datos['materias'] = $this->materias();
            $datos['minima'] = (int) $this->curso->planEstudio->asistencia_minima;
            // [inscripcion_id][materia_id] => fila de la vista (clases_dictadas, porcentaje)
            $datos['asistencia'] = DB::table('v_asistencia_porcentaje')
                ->whereIn('inscripcion_id', $activas->pluck('id'))
                ->get()
                ->groupBy('inscripcion_id')
                ->map(fn ($filas) => $filas->keyBy('materia_id'));
        }

        if ($this->ver === 'notas') {
            $activas = $this->inscripciones()->where('estado', 'activa')->values();
            $datos['alumnos'] = $activas;
            $datos['materias'] = $this->materias();
            $datos['notaAprobacion'] = (float) $this->curso->planEstudio->nota_aprobacion;
            // [inscripcion_id][materia_id] => InscripcionMateria con sus evaluaciones
            $datos['notas'] = InscripcionMateria::whereIn('inscripcion_id', $activas->pluck('id'))
                ->with(['evaluaciones' => fn ($q) => $q->orderBy('fecha')])
                ->get()
                ->groupBy('inscripcion_id')
                ->map(fn ($filas) => $filas->keyBy('materia_id'));
        }

        if ($this->ver === 'entregas') {
            $tareas = Tarea::whereHas('cursoProfesor', fn ($q) => $q->where('curso_id', $this->curso->id))
                ->with('cursoProfesor.materia')
                ->orderBy('fecha_entrega')
                ->get();
            $elegida = $tareas->firstWhere('id', (int) $this->tarea);   // solo tareas de este curso
            $datos['tareas'] = $tareas;
            $datos['elegida'] = $elegida;
            $datos['entregas'] = $elegida ? EntregasDeLaTarea::de($elegida) : collect();
        }

        return view('livewire.auditor.curso-detalle', $datos);
    }

    /** «2026 · anual» o «2027 · 1.º cuatrimestre» */
    public static function periodo(Curso $curso): string
    {
        $p = $curso->periodoLectivo;

        return $p->anio.' · '.($p->cuatrimestre ? $p->cuatrimestre.'.º cuatrimestre' : 'anual');
    }

    public static function horario(Curso $curso): string
    {
        $horas = $curso->hora_inicio && $curso->hora_fin
            ? ' · '.substr($curso->hora_inicio, 0, 5).' a '.substr($curso->hora_fin, 0, 5)
            : '';

        return ucfirst($curso->turno).$horas.($curso->dias ? ' ('.$curso->dias.')' : '');
    }
}
