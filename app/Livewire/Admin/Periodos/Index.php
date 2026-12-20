<?php

namespace App\Livewire\Admin\Periodos;

use App\Models\PeriodoLectivo;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * #187: alta, edición y cierre de períodos lectivos desde el admin,
 * para que la escuela pueda abrir un año (o un cuatrimestre) sin pedir un
 * comando en el servidor. No se borran: un período con cursos tiene clave
 * foránea, alcanza con cerrarlo para que deje de ofrecerse en Cursos.
 */
class Index extends Component
{
    // El formulario se abre en la ventana emergente, como en Sedes y Cursos (#73)
    public bool $ventanaAbierta = false;

    // null = alta; con valor = edición de ese período
    public ?int $periodoId = null;

    public string $anio = '';
    public string $cuatrimestre = '';   // '' = anual
    public string $fechaInicio = '';
    public string $fechaFin = '';
    public string $estado = 'activo';

    /** Reglas alineadas con los CHECK y el índice único de periodos_lectivos */
    protected function rules(): array
    {
        return [
            'anio'         => ['required', 'integer', 'between:2020,2100'],
            'cuatrimestre' => [
                'nullable',
                Rule::in(['1', '2']),
                // uq_periodo (anio + cuatrimestre). Con el cuatrimestre vacío (anual)
                // esta regla no corre y la base tampoco lo controla, porque dos NULL
                // no son iguales: ese caso lo cubre existeAnualRepetido().
                Rule::unique('periodos_lectivos', 'cuatrimestre')
                    ->where('anio', (int) $this->anio)
                    ->ignore($this->periodoId),
            ],
            'fechaInicio'  => ['required', 'date_format:Y-m-d'],
            'fechaFin'     => ['required', 'date_format:Y-m-d', 'after:fechaInicio'],
            'estado'       => ['required', Rule::in(['activo', 'cerrado'])],
        ];
    }

    protected function messages(): array
    {
        return [
            'cuatrimestre.unique' => 'Ya existe un período para ese año y cuatrimestre.',
            'fechaFin.after'      => 'La fecha de fin tiene que ser posterior a la de inicio.',
            'anio.between'        => 'El año tiene que estar entre 2020 y 2100.',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'anio' => 'año', 'fechaInicio' => 'fecha de inicio', 'fechaFin' => 'fecha de fin',
        ];
    }

    public function guardar(): void
    {
        $this->validate();

        if ($this->cuatrimestre === '' && $this->existeAnualRepetido()) {
            $this->addError('cuatrimestre', 'Ya existe un período anual para ese año.');

            return;
        }

        $datos = [
            'anio'         => (int) $this->anio,
            'cuatrimestre' => $this->cuatrimestre === '' ? null : (int) $this->cuatrimestre,
            'fecha_inicio' => $this->fechaInicio,
            'fecha_fin'    => $this->fechaFin,
            'estado'       => $this->estado,
        ];

        if ($this->periodoId) {
            PeriodoLectivo::findOrFail($this->periodoId)->update($datos);
            session()->flash('ok', 'Período actualizado.');
        } else {
            PeriodoLectivo::create($datos);
            session()->flash('ok', 'Período creado. Ya se puede elegir en Cursos.');
        }

        $this->limpiar();
    }

    /** Período anual (sin cuatrimestre) del mismo año, que la regla unique no ve */
    private function existeAnualRepetido(): bool
    {
        return PeriodoLectivo::where('anio', (int) $this->anio)
            ->whereNull('cuatrimestre')
            ->when($this->periodoId, fn ($q) => $q->whereKeyNot($this->periodoId))
            ->exists();
    }

    /** «Nuevo período»: abre la ventana con el año que viene sugerido */
    public function nuevo(): void
    {
        $this->limpiar();
        $this->anio = (string) ((int) (PeriodoLectivo::max('anio') ?? now()->year) + 1);
        $this->ventanaAbierta = true;
    }

    public function editar(int $id): void
    {
        $periodo = PeriodoLectivo::findOrFail($id);

        $this->periodoId    = $periodo->id;
        $this->anio         = (string) $periodo->anio;
        $this->cuatrimestre = $periodo->cuatrimestre ? (string) $periodo->cuatrimestre : '';
        $this->fechaInicio  = $periodo->fecha_inicio->format('Y-m-d');
        $this->fechaFin     = $periodo->fecha_fin->format('Y-m-d');
        $this->estado       = $periodo->estado;

        $this->resetValidation();
        $this->ventanaAbierta = true;
    }

    /** Cierra o reabre el período. Cerrado, deja de aparecer en el formulario de Cursos. */
    public function cambiarEstado(int $id): void
    {
        $periodo = PeriodoLectivo::findOrFail($id);
        $periodo->estado = $periodo->estado === 'activo' ? 'cerrado' : 'activo';
        $periodo->save();

        session()->flash('ok', $periodo->estado === 'cerrado'
            ? 'Período cerrado. Ya no se ofrece para cursos nuevos.'
            : 'Período reabierto.');
    }

    /** Cierra la ventana y vacía el formulario (Cancelar, Esc o después de guardar) */
    public function limpiar(): void
    {
        $this->reset(['ventanaAbierta', 'periodoId', 'anio', 'cuatrimestre', 'fechaInicio', 'fechaFin', 'estado']);
        $this->resetValidation();
    }

    public function render()
    {
        return view('livewire.admin.periodos.index', [
            'periodos' => PeriodoLectivo::withCount('cursos')
                ->orderByDesc('anio')
                ->orderBy('cuatrimestre')
                ->get(),
        ]);
    }
}
