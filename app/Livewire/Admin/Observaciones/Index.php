<?php

namespace App\Livewire\Admin\Observaciones;

use App\Actions\Observaciones\ResponderObservacion;
use App\Models\Curso;
use App\Models\Observacion;
use App\Queries\CampanitaDeObservaciones;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** #200: el Administrador ve todas las observaciones del Auditor y las responde (una sola vez). */
class Index extends Component
{
    use WithPagination;

    public const POR_PAGINA = 15;

    #[Url(except: '')]
    public string $estado = '';

    /** '' = todos, 'general' = sin curso, o el id del curso */
    #[Url(except: '')]
    public string $cursoId = '';

    public ?string $aviso = null;

    public ?int $verId = null;

    public string $respuesta = '';

    /** También en cada pedido de Livewire, no solo al entrar por la ruta */
    public function boot(): void
    {
        abort_unless(Auth::user()?->hasRole('administrador'), 403);
    }

    public function updated(string $propiedad): void
    {
        if (in_array($propiedad, ['estado', 'cursoId'], true)) {
            $this->resetPage();
        }
    }

    public function ver(int $id): void
    {
        $this->cerrar();
        $this->aviso = null;
        $this->verId = Observacion::findOrFail($id)->id;
    }

    public function responder(): void
    {
        ResponderObservacion::ejecutar(Observacion::findOrFail($this->verId), $this->respuesta);

        $this->cerrar();
        $this->aviso = 'Se guardó la respuesta. La observación quedó resuelta.';
        $this->dispatch('observaciones-total', total: CampanitaDeObservaciones::cuantas(Auth::user()));
    }

    public function cerrar(): void
    {
        $this->reset('verId', 'respuesta');
        $this->resetErrorBag();
    }

    public function render()
    {
        $con = ['autor', 'curso.planEstudio', 'curso.sede', 'curso.periodoLectivo', 'respondidaPor'];

        return view('livewire.admin.observaciones.index', [
            'observaciones' => Observacion::with($con)
                ->when(isset(Observacion::ESTADOS[$this->estado]), fn ($q) => $q->where('estado', $this->estado))
                ->when($this->cursoId === 'general', fn ($q) => $q->whereNull('curso_id'))
                ->when(ctype_digit($this->cursoId), fn ($q) => $q->where('curso_id', (int) $this->cursoId))
                // Primero las pendientes, de la más vieja a la más nueva; después las resueltas, la última primero
                ->orderByRaw("estado = 'pendiente' DESC")
                ->orderByRaw("CASE WHEN estado = 'pendiente' THEN id END")
                ->orderByDesc('respondida_en')->orderByDesc('id')
                ->paginate(self::POR_PAGINA),
            'abierta' => $this->verId ? Observacion::with($con)->find($this->verId) : null,
            'cursos'  => Curso::with(['planEstudio', 'sede', 'periodoLectivo'])
                ->whereIn('id', Observacion::whereNotNull('curso_id')->select('curso_id'))->get()
                ->mapWithKeys(fn ($c) => [$c->id => Observacion::describir($c)])->sort(),
        ]);
    }
}
