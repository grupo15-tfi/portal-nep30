<?php

namespace App\Livewire\Auditor;

use App\Queries\EstadisticasAlumnos as Consulta;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * #162: «Estadísticas de alumnos» por carrera, en el Inicio del Auditor y del Administrador.
 * Solo lectura (sin crear, editar ni borrar), como Auditor\Sedes y Auditoria\Registro.
 * Filtros: período lectivo (por defecto, el activo) y sede (opcional). El PDF usa los mismos filtros.
 * Uso: <livewire:auditor.estadisticas-alumnos ruta-pdf="admin.estadisticas.pdf" />
 */
class EstadisticasAlumnos extends Component
{
    /** Ruta del PDF del rol que mira (admin.estadisticas.pdf o auditor.estadisticas.pdf) */
    public string $rutaPdf;

    #[Url(as: 'periodo', except: null)]
    public ?int $periodoId = null;

    #[Url(as: 'sede', except: null)]
    public ?int $sedeId = null;

    public function mount(string $rutaPdf): void
    {
        $this->rutaPdf = $rutaPdf;

        $periodos = Consulta::periodos();
        if ($this->periodoId === null || ! isset($periodos[$this->periodoId])) {
            $this->periodoId = Consulta::periodoPorDefecto();
        }
    }

    /** Al cambiar de período, la sede elegida puede no tener cursos: se vuelve a «Todas» */
    public function updatedPeriodoId(): void
    {
        if ($this->periodoId && $this->sedeId && ! isset(Consulta::sedes($this->periodoId)[$this->sedeId])) {
            $this->sedeId = null;
        }
    }

    public function render()
    {
        $periodos = Consulta::periodos();
        $periodo = $this->periodoId && isset($periodos[$this->periodoId]) ? $this->periodoId : null;
        $sedes = $periodo ? Consulta::sedes($periodo) : [];
        $sede = $this->sedeId && isset($sedes[$this->sedeId]) ? $this->sedeId : null;

        return view('livewire.auditor.estadisticas-alumnos', [
            'periodos' => $periodos,
            'sedes'    => $sedes,
            'planes'   => $periodo ? Consulta::porPlan($periodo, $sede) : [],
            'total'    => $periodo ? Consulta::total($periodo, $sede) : null,
            'abandono' => Consulta::clasesDeAbandono(),
            'urlPdf'   => $periodo ? route($this->rutaPdf, array_filter(['periodo' => $periodo, 'sede' => $sede])) : null,
            'filtros'  => ($periodo ? 'Período '.$periodos[$periodo] : '').($sede ? ' · '.$sedes[$sede] : ' · Todas las sedes'),
        ]);
    }
}
