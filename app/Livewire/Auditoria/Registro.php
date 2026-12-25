<?php

namespace App\Livewire\Auditoria;

use App\Queries\RegistroDeAuditoria;
use App\Support\FraseDeAuditoria;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * HU16 (#123): pantalla «Auditoría». Muestra el registro de la tabla `auditoria` con filtros y,
 * en una ventana emergente, el detalle de cada movimiento, contado en lenguaje simple (#205).
 * La usan el Administrador (admin.auditoria) y el Auditor (auditor.auditoria, HU18): es la misma
 * pantalla, solo cambia la ruta. Solo lectura: no hay botones para crear, editar ni borrar.
 * Los datos salen de RegistroDeAuditoria::buscar() (#122); acá no se consulta la base por otro lado.
 */
class Registro extends Component
{
    use WithPagination;

    /** Filtros (mismos nombres que los de RegistroDeAuditoria::buscar) */
    public string $tabla = '';

    public string $accion = '';

    public string $usuario = '';

    public string $desde = '';

    public string $hasta = '';

    /** Renglón abierto en la ventana «Ver detalle» */
    public ?int $detalleId = null;

    /** Al cambiar un filtro, volver a la primera página */
    public function updated(string $propiedad): void
    {
        if (in_array($propiedad, ['tabla', 'accion', 'usuario', 'desde', 'hasta'], true)) {
            $this->resetPage();
        }
    }

    public function limpiar(): void
    {
        $this->reset('tabla', 'accion', 'usuario', 'desde', 'hasta');
        $this->resetPage();
    }

    public function verDetalle(int $id): void
    {
        $this->detalleId = $id;
    }

    public function cerrar(): void
    {
        $this->detalleId = null;
    }

    public function hayFiltros(): bool
    {
        return $this->tabla !== '' || $this->accion !== '' || trim($this->usuario) !== ''
            || $this->desde !== '' || $this->hasta !== '';
    }

    public function render()
    {
        $registros = RegistroDeAuditoria::buscar([
            'tabla'   => array_key_exists($this->tabla, RegistroDeAuditoria::TABLAS) ? $this->tabla : null,
            'accion'  => array_key_exists($this->accion, RegistroDeAuditoria::ACCIONES) ? $this->accion : null,
            'usuario' => $this->usuario,
            'desde'   => $this->desde ?: null,
            'hasta'   => $this->hasta ?: null,
        ]);

        // Cada movimiento contado en lenguaje simple (#205): una consulta por tabla, no por renglón
        $textos = FraseDeAuditoria::deRegistros($registros->items());

        return view('livewire.auditoria.registro', [
            'registros' => $registros,
            'textos'    => $textos,
            // El detalle es de un renglón de la página que se está viendo
            'detalle'   => $this->detalleId ? collect($registros->items())->firstWhere('id', $this->detalleId) : null,
        ]);
    }
}
