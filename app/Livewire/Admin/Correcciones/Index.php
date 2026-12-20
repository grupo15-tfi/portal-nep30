<?php

namespace App\Livewire\Admin\Correcciones;

use App\Actions\Asistencia\CorregirAsistencia;
use App\Actions\Correcciones\VentanaDeCorreccion;
use App\Actions\Notas\GuardarNota;
use App\Models\Asistencia;
use App\Models\Curso;
use App\Models\Evaluacion;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * #177: «Correcciones del día». El administrador corrige notas y asistencias cargadas HOY.
 * Lo cargado otro día ya está cerrado y no aparece (la base tampoco lo deja cambiar).
 * Cada corrección queda en la auditoría con el valor anterior y el nuevo.
 */
class Index extends Component
{
    #[Url(except: '')]
    public string $cursoId = '';

    public ?string $aviso = null;

    // Ventana de corrección: 'nota' o 'asistencia'
    public ?string $corrigiendo = null;
    public ?int $registroId = null;

    // Nota (mismos nombres que las claves de error de GuardarNota)
    public string $tipo = '';
    public string $nota = '';
    public string $fecha = '';

    // Asistencia
    public string $estado = '';

    public function corregirNota(int $id): void
    {
        $ev = $this->notasDeHoy()->findOrFail($id);

        $this->cerrar();
        $this->corrigiendo = 'nota';
        $this->registroId = $ev->id;
        $this->tipo = $ev->tipo;
        $this->nota = rtrim(rtrim(number_format((float) $ev->nota, 2, ',', ''), '0'), ',');
        $this->fecha = $ev->fecha->format('Y-m-d');
    }

    public function corregirAsistencia(int $id): void
    {
        $a = $this->asistenciasDeHoy()->findOrFail($id);

        $this->cerrar();
        $this->corrigiendo = 'asistencia';
        $this->registroId = $a->id;
        $this->estado = $a->estado;
    }

    public function guardar(): void
    {
        if ($this->corrigiendo === 'nota') {
            $ev = Evaluacion::findOrFail($this->registroId);
            GuardarNota::ejecutar([
                'inscripcion_materia_id' => $ev->inscripcion_materia_id,
                'tipo'                   => $this->tipo,
                'nota'                   => str_replace(',', '.', trim($this->nota)),
                'fecha'                  => $this->fecha,
            ], $ev);
            $this->aviso = 'Se corrigió la nota. El cambio quedó en la auditoría.';
        } elseif ($this->corrigiendo === 'asistencia') {
            CorregirAsistencia::ejecutar(Asistencia::findOrFail($this->registroId), $this->estado);
            $this->aviso = 'Se corrigió la asistencia. El cambio quedó en la auditoría.';
        }

        $this->cerrar();
    }

    public function cerrar(): void
    {
        $this->reset(['corrigiendo', 'registroId', 'tipo', 'nota', 'fecha', 'estado']);
        $this->resetErrorBag();
    }

    /** Notas cargadas hoy (las únicas que todavía se pueden corregir) */
    private function notasDeHoy()
    {
        return Evaluacion::query()
            ->whereDate('evaluaciones.created_at', today())
            ->when($this->cursoId !== '', fn ($q) => $q->whereHas('inscripcionMateria.inscripcion',
                fn ($i) => $i->where('curso_id', (int) $this->cursoId)));
    }

    /** Asistencias cargadas hoy */
    private function asistenciasDeHoy()
    {
        return Asistencia::query()
            ->whereDate('asistencias.created_at', today())
            ->when($this->cursoId !== '', fn ($q) => $q->whereHas('inscripcion',
                fn ($i) => $i->where('curso_id', (int) $this->cursoId)));
    }

    public function render()
    {
        return view('livewire.admin.correcciones.index', [
            'notas'       => $this->notasDeHoy()
                ->with(['inscripcionMateria.materia', 'inscripcionMateria.inscripcion.alumno', 'inscripcionMateria.inscripcion.curso.planEstudio', 'cargadaPor'])
                ->orderByDesc('evaluaciones.created_at')->get(),
            'asistencias' => $this->asistenciasDeHoy()
                ->with(['clase.cursoProfesor.materia', 'inscripcion.alumno', 'inscripcion.curso.planEstudio'])
                ->orderByDesc('asistencias.created_at')->get(),
            'cursos'      => Curso::with(['planEstudio', 'sede'])->where('estado', 'activo')->get()
                ->mapWithKeys(fn (Curso $c) => [$c->id => $c->planEstudio->nombre.' · '.$c->sede->nombre.' · '.ucfirst($c->turno)])
                ->sort(),
            'tipos'       => Evaluacion::TIPOS,
            'estados'     => Asistencia::ESTADOS,
            'regla'       => VentanaDeCorreccion::SOLO_ADMINISTRACION,
        ]);
    }
}
