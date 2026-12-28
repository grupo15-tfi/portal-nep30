<?php

namespace App\Livewire\Admin\Correcciones;

use App\Actions\Asistencia\CorregirAsistencia;
use App\Actions\Asistencia\CorregirClase;
use App\Actions\Correcciones\VentanaDeCorreccion;
use App\Actions\Notas\GuardarNota;
use App\Actions\Notas\ReabrirModulo;
use App\Models\Asistencia;
use App\Models\Clase;
use App\Models\Curso;
use App\Models\Evaluacion;
use App\Models\InscripcionMateria;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * #177: «Correcciones». El administrador corrige notas, asistencias y clases ya cargadas.
 *   - Cargado hoy: se corrige directamente.
 *   - Días anteriores: está cerrado; hay que indicar quién de la dirección autorizó y el motivo.
 * Lo anterior se muestra recién al elegir un curso, un alumno o una fecha: si no, la lista sería enorme.
 * Cada corrección queda en la auditoría con el valor anterior y el nuevo.
 */
class Index extends Component
{
    use WithPagination;

    public const POR_PAGINA = 15;

    /** hoy | anteriores (según el día en que se cargó) */
    #[Url(except: 'hoy')]
    public string $ver = 'hoy';

    #[Url(except: '')]
    public string $cursoId = '';

    /** Apellido, nombre o DNI del alumno */
    public string $buscar = '';

    /** Fecha de la evaluación o de la clase */
    public string $dia = '';

    public ?string $aviso = null;

    // Ventana de corrección: 'nota', 'asistencia', 'clase' o 'modulo' (reabrirlo)
    public ?string $corrigiendo = null;

    public ?int $registroId = null;

    /** Se cargó otro día: la ventana pide la autorización */
    public bool $cerrado = false;

    public string $autorizo = '';

    public string $motivo = '';

    // Nota (mismos nombres que las claves de error de GuardarNota). «fecha» se usa también en la clase
    public string $tipo = '';

    public string $nota = '';

    public string $fecha = '';

    // Asistencia y clase
    public string $estado = '';

    public string $tema = '';

    public function updated(string $propiedad): void
    {
        if (in_array($propiedad, ['ver', 'cursoId', 'buscar', 'dia'], true)) {
            foreach (['notas', 'asistencias', 'clases', 'modulos'] as $pagina) {
                $this->resetPage($pagina);
            }
        }
    }

    public function corregirNota(int $id): void
    {
        $ev = Evaluacion::findOrFail($id);

        $this->abrir('nota', $ev);
        $this->tipo = $ev->tipo;
        $this->nota = rtrim(rtrim(number_format((float) $ev->nota, 2, ',', ''), '0'), ',');
        $this->fecha = $ev->fecha->format('Y-m-d');
    }

    public function corregirAsistencia(int $id): void
    {
        $a = Asistencia::findOrFail($id);

        $this->abrir('asistencia', $a);
        $this->estado = $a->estado;
    }

    public function corregirClase(int $id): void
    {
        $clase = Clase::findOrFail($id);

        $this->abrir('clase', $clase);
        $this->fecha = $clase->fecha->format('Y-m-d');
        $this->tema = (string) $clase->tema;
        $this->estado = $clase->estado;
    }

    public function reabrirModulo(int $id): void
    {
        $this->abrir('modulo', InscripcionMateria::findOrFail($id), 'updated_at');
    }

    private function abrir(string $que, Evaluacion|Asistencia|Clase|InscripcionMateria $registro, string $campo = 'created_at'): void
    {
        $this->cerrar();
        $this->aviso = null;
        $this->corrigiendo = $que;
        $this->registroId = $registro->id;
        $this->cerrado = ! VentanaDeCorreccion::abierto($registro, $campo);
    }

    public function guardar(): void
    {
        $autorizacion = ['autorizo' => $this->autorizo, 'motivo' => $this->motivo];   // solo cuenta si está cerrado
        $this->resetErrorBag();

        if ($this->corrigiendo === 'nota') {
            $ev = Evaluacion::findOrFail($this->registroId);
            $this->cerrado = ! VentanaDeCorreccion::abierto($ev);   // pudo pasar la medianoche con la ventana abierta
            GuardarNota::ejecutar([
                'inscripcion_materia_id' => $ev->inscripcion_materia_id,
                'tipo'                   => $this->tipo,
                'nota'                   => str_replace(',', '.', trim($this->nota)),
                'fecha'                  => $this->fecha,
            ], $ev, $autorizacion);
            $this->aviso = 'Se corrigió la nota. El cambio quedó en la auditoría.';
        } elseif ($this->corrigiendo === 'asistencia') {
            $a = Asistencia::findOrFail($this->registroId);
            $this->cerrado = ! VentanaDeCorreccion::abierto($a);
            CorregirAsistencia::ejecutar($a, $this->estado, $autorizacion);
            $this->aviso = 'Se corrigió la asistencia. El cambio quedó en la auditoría.';
        } elseif ($this->corrigiendo === 'clase') {
            $clase = Clase::findOrFail($this->registroId);
            $this->cerrado = ! VentanaDeCorreccion::abierto($clase);
            CorregirClase::ejecutar($clase, [
                'fecha'  => $this->fecha,
                'tema'   => trim($this->tema) === '' ? null : trim($this->tema),
                'estado' => $this->estado,
            ], $autorizacion);
            $this->aviso = 'Se corrigió la clase. El cambio quedó en la auditoría.'
                .($clase->wasChanged('estado') && $clase->estado === 'dictada' ? ' Si falta la asistencia, el profesor la puede cargar desde esa clase.' : '');
        } elseif ($this->corrigiendo === 'modulo') {
            $im = InscripcionMateria::findOrFail($this->registroId);
            $this->cerrado = ! VentanaDeCorreccion::abierto($im, 'updated_at');
            ReabrirModulo::ejecutar($im, $autorizacion);
            $this->aviso = 'Se reabrió el módulo. El profesor ya puede cerrarlo de nuevo. El cambio quedó en la auditoría.';
        }

        $this->cerrar();
    }

    public function cerrar(): void
    {
        $this->reset(['corrigiendo', 'registroId', 'cerrado', 'autorizo', 'motivo', 'tipo', 'nota', 'fecha', 'estado', 'tema']);
        $this->resetErrorBag();
    }

    /** Lo de días anteriores se lista recién con algún filtro */
    private function faltaFiltrar(): bool
    {
        return $this->ver !== 'hoy' && $this->cursoId === '' && trim($this->buscar) === '' && $this->dia === '';
    }

    /** Filtros en común a las tres listas: según el día de la carga, lo más reciente primero */
    private function filtrar(Builder $q, string $campo = 'created_at'): Builder
    {
        $creado = $q->getModel()->qualifyColumn($campo);

        return $q
            ->when($this->faltaFiltrar(), fn ($q) => $q->whereRaw('1 = 0'))
            ->when($this->ver === 'hoy',
                fn ($q) => $q->where($creado, '>=', today()),
                fn ($q) => $q->where(fn ($q) => $q->where($creado, '<', today())->orWhereNull($creado)))
            ->latest($creado)->orderByDesc($q->getModel()->getQualifiedKeyName());
    }

    /** De un curso y de un alumno (sobre la inscripción) */
    private function deLaInscripcion(Builder $i): void
    {
        $texto = trim($this->buscar);

        $i->when($this->cursoId !== '', fn ($q) => $q->where('curso_id', (int) $this->cursoId))
            ->when($texto !== '', fn ($q) => $q->whereHas('alumno', fn ($a) => $a->where(fn ($w) => $w
                ->where('dni', 'like', $texto.'%')
                ->orWhere('apellido', 'like', "%{$texto}%")
                ->orWhere('nombre', 'like', "%{$texto}%"))));
    }

    private function notas()
    {
        return $this->filtrar(Evaluacion::query())
            ->whereHas('inscripcionMateria.inscripcion', fn ($i) => $this->deLaInscripcion($i))
            ->when($this->dia !== '', fn ($q) => $q->whereDate('fecha', $this->dia))
            ->with(['inscripcionMateria.materia', 'inscripcionMateria.inscripcion.alumno', 'inscripcionMateria.inscripcion.curso.planEstudio', 'cargadaPor'])
            ->paginate(self::POR_PAGINA, pageName: 'notas');
    }

    private function asistencias()
    {
        return $this->filtrar(Asistencia::query())
            ->whereHas('inscripcion', fn ($i) => $this->deLaInscripcion($i))
            ->when($this->dia !== '', fn ($q) => $q->whereHas('clase', fn ($c) => $c->whereDate('fecha', $this->dia)))
            ->with(['clase.cursoProfesor.materia', 'inscripcion.alumno', 'inscripcion.curso.planEstudio'])
            ->paginate(self::POR_PAGINA, pageName: 'asistencias');
    }

    /** Una clase no es de un alumno: si se busca uno, no se muestran */
    private function clases()
    {
        return $this->filtrar(Clase::query())
            ->when(trim($this->buscar) !== '', fn ($q) => $q->whereRaw('1 = 0'))
            ->when($this->cursoId !== '', fn ($q) => $q->whereHas('cursoProfesor', fn ($cp) => $cp->where('curso_id', (int) $this->cursoId)))
            ->when($this->dia !== '', fn ($q) => $q->whereDate('fecha', $this->dia))
            ->with(['cursoProfesor.materia', 'cursoProfesor.curso.planEstudio', 'cursoProfesor.profesor'])
            ->paginate(self::POR_PAGINA, pageName: 'clases');
    }

    /** Módulos cerrados, según el día en que se cerraron. No tienen fecha de clase: con ese filtro no se muestran */
    private function modulos()
    {
        return $this->filtrar(InscripcionMateria::query(), 'updated_at')
            ->whereIn('estado', ['acreditada', 'pendiente'])
            ->whereHas('inscripcion', fn ($i) => $this->deLaInscripcion($i))
            ->when($this->dia !== '', fn ($q) => $q->whereRaw('1 = 0'))
            ->with(['materia', 'inscripcion.alumno', 'inscripcion.curso.planEstudio'])
            ->paginate(self::POR_PAGINA, pageName: 'modulos');
    }

    public function render()
    {
        return view('livewire.admin.correcciones.index', [
            'notas'         => $this->notas(),
            'asistencias'   => $this->asistencias(),
            'clases'        => $this->clases(),
            'modulos'       => $this->modulos(),
            'faltaFiltrar'  => $this->faltaFiltrar(),
            'cursos'        => Curso::with(['planEstudio', 'sede'])->where('estado', 'activo')->get()
                ->mapWithKeys(fn (Curso $c) => [$c->id => $c->planEstudio->nombre.' · '.$c->sede->nombre.' · '.ucfirst($c->turno)])
                ->sort(),
            'tipos'         => Evaluacion::TIPOS,
            'estados'       => Asistencia::ESTADOS,
            'estadosClase'  => Clase::ESTADOS,
        ]);
    }
}
