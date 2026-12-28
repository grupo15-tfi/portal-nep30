<?php

namespace App\Livewire\Auditor;

use App\Actions\Observaciones\MarcarRespuestaLeida;
use App\Actions\Observaciones\RegistrarObservacion;
use App\Models\Curso;
use App\Models\Observacion;
use App\Queries\CampanitaDeObservaciones;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** #200: el Auditor ve sus observaciones (solo las suyas), escribe una nueva y lee las respuestas. */
class Observaciones extends Component
{
    use WithPagination;

    public const POR_PAGINA = 15;

    #[Url(except: '')]
    public string $estado = '';

    public ?string $aviso = null;

    public bool $nueva = false;

    public ?int $verId = null;

    // Mismos nombres que las claves de error de RegistrarObservacion
    public string $asunto = '';

    public string $curso_id = '';

    public string $detalle = '';

    /** También en cada pedido de Livewire, no solo al entrar por la ruta */
    public function boot(): void
    {
        abort_unless(Auth::user()?->hasRole('auditor'), 403);
    }

    public function updatedEstado(): void
    {
        $this->resetPage();
    }

    public function escribir(): void
    {
        $this->cerrar();
        $this->aviso = null;
        $this->nueva = true;
    }

    public function enviar(): void
    {
        RegistrarObservacion::ejecutar($this->only('asunto', 'curso_id', 'detalle'));

        $this->cerrar();
        $this->reset('estado');
        $this->resetPage();
        $this->aviso = 'Se envió la observación. Te avisamos cuando la administración la responda.';
    }

    public function ver(int $id): void
    {
        $this->cerrar();
        $observacion = $this->mias()->findOrFail($id);
        $this->verId = $observacion->id;

        MarcarRespuestaLeida::ejecutar($observacion);
        $this->dispatch('observaciones-total', total: CampanitaDeObservaciones::cuantas(Auth::user()));
    }

    public function cerrar(): void
    {
        $this->reset('nueva', 'verId', 'asunto', 'curso_id', 'detalle');
        $this->resetErrorBag();
    }

    private function mias()
    {
        return Observacion::where('autor_id', Auth::id())->with(['curso.planEstudio', 'curso.sede', 'curso.periodoLectivo', 'respondidaPor']);
    }

    public function render()
    {
        return view('livewire.auditor.observaciones', [
            'observaciones' => $this->mias()
                ->when(isset(Observacion::ESTADOS[$this->estado]), fn ($q) => $q->where('estado', $this->estado))
                ->latest()->orderByDesc('id')->paginate(self::POR_PAGINA),
            'abierta' => $this->verId ? $this->mias()->find($this->verId) : null,
            'cursos'  => $this->nueva
                ? Curso::with(['planEstudio', 'sede', 'periodoLectivo'])->get()->mapWithKeys(fn ($c) => [$c->id => Observacion::describir($c)])->sort()
                : collect(),
        ]);
    }
}
