<?php

namespace App\Livewire\Profesor;

use App\Actions\Notas\CerrarModulo;
use App\Actions\Notas\GuardarNota;
use App\Models\CursoProfesor;
use App\Models\Evaluacion;
use App\Models\Inscripcion;
use App\Models\InscripcionMateria;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * HU11 (#91): el profesor carga y corrige las notas de una de sus materias.
 * Solo su asignación (si no, 403). Guarda con GuardarNota (#89, contrato en #84):
 * la pantalla no valida ni guarda por su cuenta; los errores quedan dentro de la ventana.
 */
class Notas extends Component
{
    /** Los tipos salen del modelo (#89): una sola lista para validar y para mostrar */
    public const TIPOS = Evaluacion::TIPOS;

    public const ESTADOS = [
        'cursando'   => 'Cursando',
        'acreditada' => 'Acreditada',
        'pendiente'  => 'Pendiente',
        'libre'      => 'Libre',
    ];

    public CursoProfesor $cursoProfesor;

    public ?string $aviso = null;

    // ---------- Ventana: los nombres coinciden con las claves de error de GuardarNota ----------
    public bool $ventanaAbierta = false;


    public ?int $inscripcion_materia_id = null;

    public string $tipo = 'parcial';

    public string $nota = '';

    public string $fecha = '';

    // ---------- Ventana «Cerrar módulo»: la nota final la decide el profesor ----------
    public ?int $cierreId = null;

    public string $nota_final = '';

    public function mount(CursoProfesor $cursoProfesor): void
    {
        // Solo el profesor de esta asignación (la base también lo controla con trg_eval_bi)
        abort_unless($cursoProfesor->profesor_id === auth()->id(), 403);

        $this->cursoProfesor = $cursoProfesor->load(['materia', 'curso.planEstudio', 'curso.sede']);
    }

    /** «Cargar nota» para un alumno */
    public function nueva(int $inscripcionMateriaId): void
    {
        $im = $this->deEstaMateria()->findOrFail($inscripcionMateriaId);

        $this->cerrar();
        $this->inscripcion_materia_id = $im->id;
        $this->fecha = today()->format('Y-m-d');
        $this->ventanaAbierta = true;
    }

    public function cerrar(): void
    {
        $this->reset(['ventanaAbierta', 'inscripcion_materia_id', 'tipo', 'nota', 'fecha', 'cierreId', 'nota_final']);
        $this->resetErrorBag();
    }

    public function abrirCierre(int $inscripcionMateriaId): void
    {
        $im = $this->deEstaMateria()->findOrFail($inscripcionMateriaId);

        $this->cerrar();
        $this->aviso = null;
        $this->cierreId = $im->id;
    }

    public function cerrarModulo(): void
    {
        $nota = self::numero($this->nota_final);
        if ($nota === null) {
            throw ValidationException::withMessages(['nota_final' => 'Escribí la nota final, de 1 a 10.']);
        }

        $im = CerrarModulo::ejecutar($this->deEstaMateria()->findOrFail($this->cierreId), $nota);

        $this->aviso = 'Se cerró el módulo de '.$im->inscripcion->alumno->nombreCompleto().' con un '.self::formatoNota($im->nota_final)
            .': quedó '.mb_strtolower(self::ESTADOS[$im->estado]).'.';
        $this->cerrar();
    }

    /** «7,50» → 7.5; null si no es un número */
    private static function numero(string $texto): ?float
    {
        $texto = str_replace(',', '.', trim($texto));

        return is_numeric($texto) ? (float) $texto : null;
    }

    public function guardar(): void
    {
        // #177: el profesor solo carga notas nuevas; las correcciones las hace la administración
        $evaluacion = GuardarNota::ejecutar([
            'inscripcion_materia_id' => $this->inscripcion_materia_id,
            'tipo'                   => $this->tipo,
            'nota'                   => str_replace(',', '.', trim($this->nota)),
            'fecha'                  => $this->fecha,
        ]);

        $alumno = InscripcionMateria::with('inscripcion.alumno')->find($evaluacion->inscripcion_materia_id)->inscripcion->alumno;
        $this->aviso = 'Se cargó la nota de '.$alumno->nombreCompleto().': '
            .self::TIPOS[$evaluacion->tipo].' '.self::formatoNota($evaluacion->nota).'.';

        $this->cerrar();
    }

    /** Materias de los alumnos de este curso que corresponden a esta asignación */
    private function deEstaMateria()
    {
        return InscripcionMateria::query()
            ->where('inscripcion_materias.materia_id', $this->cursoProfesor->materia_id)
            ->whereHas('inscripcion', fn ($q) => $q->where('curso_id', $this->cursoProfesor->curso_id));
    }

    /** 8.5 → «8,50» → «8,5»; 7 → «7» */
    public static function formatoNota(mixed $nota): string
    {
        return $nota === null || $nota === '' ? '—' : rtrim(rtrim(number_format((float) $nota, 2, ',', '.'), '0'), ',');
    }

    public function render()
    {
        $filas = $this->deEstaMateria()
            ->with('inscripcion.alumno')
            ->get()
            ->sortBy(fn (InscripcionMateria $im) => $im->inscripcion->alumno->nombreCompleto())
            ->values();

        $evaluaciones = Evaluacion::whereIn('inscripcion_materia_id', $filas->pluck('id'))
            ->orderBy('fecha')->orderBy('id')
            ->get()
            ->groupBy('inscripcion_materia_id');

        $elegida = $this->inscripcion_materia_id ? $filas->firstWhere('id', $this->inscripcion_materia_id) : null;

        $cierre = $this->cierreId ? $filas->firstWhere('id', $this->cierreId) : null;
        $final = self::numero($this->nota_final);

        return view('livewire.profesor.notas', [
            'cierre'       => $cierre,
            'asistencia'   => $cierre ? CerrarModulo::asistencia($cierre) : null,
            // null: todavía no escribió una nota válida; []: acredita
            'loQueFalta'   => $cierre && $final !== null && $final >= 1 && $final <= 10 && round($final, 2) === $final ? CerrarModulo::loQueFalta($cierre, $final) : null,
            'filas'        => $filas,
            'evaluaciones' => $evaluaciones,
            'elegida'      => $elegida,
        ]);
    }
}
