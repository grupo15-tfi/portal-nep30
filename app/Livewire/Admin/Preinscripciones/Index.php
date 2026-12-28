<?php

namespace App\Livewire\Admin\Preinscripciones;

use App\Models\Curso;
use App\Models\Preinscripcion;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;
use App\Actions\Alumnos\DarDeAlta;
use App\Actions\Preinscripciones\AnularAprobacion;
use App\Actions\Preinscripciones\AprobarPreinscripcion;
use App\Actions\Preinscripciones\RechazarPreinscripcion;
use App\Actions\Preinscripciones\RegistrarDocumentacion;
use App\Actions\Preinscripciones\RegistrarAviso;
use App\Support\Correo;


/**
 * HU09 (#87): el administrador revisa las preinscripciones (HU04) y la lista de espera.
 * Las acciones (aprobar, rechazar, alta y aviso) son de Benitez (#86); contrato en #83.
 * Privacidad: el listado no muestra domicilio ni correo; solo el detalle.
 */
class Index extends Component
{
    use WithPagination;

    /** Filtros. '' = todos los estados. Arranca en «pendiente»: es lo que hay que revisar. */
    public string $estado = 'pendiente';

    public ?int $cursoId = null;

    public string $buscar = '';

    /** Ventanas emergentes */
    public ?int $verId = null;

    public ?int $rechazarId = null;

    /** #199: ventana «Anular aprobación» (usa el mismo campo «motivo») */
    public ?int $anularId = null;

    public string $motivo = '';

    public ?string $aviso = null;

    /** #107: ventana «Documentación» (preinscripción elegida, casilla y observación) */
    public ?int $documentacionId = null;

    public bool $presentada = false;

    public string $observacionDoc = '';

    public const ESTADOS = [
        'pendiente' => 'Pendiente',
        'en_espera' => 'En espera',
        'aprobada'  => 'Aprobada',
        'rechazada' => 'Rechazada',
    ];

    public const NIVELES = [
        'sin_escolaridad'       => 'Sin escolaridad',
        'primaria_incompleta'   => 'Primaria incompleta',
        'primaria_completa'     => 'Primaria completa',
        'secundaria_incompleta' => 'Secundaria incompleta',
        'secundaria_completa'   => 'Secundaria completa',
        'superior'              => 'Superior',
    ];

    /** Al cambiar un filtro, volver a la primera página */
    public function updated(string $propiedad): void
    {
        if (in_array($propiedad, ['estado', 'cursoId', 'buscar'], true)) {
            $this->resetPage();
        }
    }

    public function ver(int $id): void
    {
        $this->verId = $id;
    }

    public function abrirRechazo(int $id): void
    {
        $this->verId = null;
        $this->rechazarId = $id;
        $this->motivo = '';
        $this->resetErrorBag();
    }

    /** #199 */
    public function abrirAnulacion(int $id): void
    {
        $this->cerrar();
        $this->anularId = $id;
    }

    public function cerrar(): void
    {
        $this->reset('verId', 'rechazarId', 'anularId', 'motivo', 'documentacionId', 'presentada', 'observacionDoc');
        $this->resetErrorBag();
    }

    /** #107: abre la ventana con lo que ya está registrado */
    public function abrirDocumentacion(int $id): void
    {
        $p = Preinscripcion::findOrFail($id);
        $this->verId = null;
        $this->documentacionId = $p->id;
        $this->presentada = $p->documentacionPresentada();
        $this->observacionDoc = (string) $p->documentacion_obs;
        $this->resetErrorBag();
    }
 
    public function guardarDocumentacion(): void
    {
        $p = Preinscripcion::findOrFail($this->documentacionId);
        RegistrarDocumentacion::ejecutar($p, $this->presentada, $this->observacionDoc);

        $this->aviso = $this->presentada
            ? "Documentación de {$p->apellido}, {$p->nombre} registrada. Ya se le puede dar el alta."
            : "Se desmarcó la documentación de {$p->apellido}, {$p->nombre}.";
        $this->cerrar();
    }

    public function aprobar(int $id): void
    {
        $p = Preinscripcion::findOrFail($id);
        AprobarPreinscripcion::ejecutar($p);

        $this->cerrar();
        $this->aviso = "Preinscripción de {$p->apellido}, {$p->nombre} aprobada. ".self::sobreElCorreo('Se le envía un aviso por correo.');
    }

    public function rechazar(): void
    {
        $p = Preinscripcion::findOrFail($this->rechazarId);
        RechazarPreinscripcion::ejecutar($p, trim($this->motivo));

        $this->cerrar();
        $this->aviso = "Preinscripción de {$p->apellido}, {$p->nombre} rechazada. ".self::sobreElCorreo('Se le envía el motivo por correo.');
    }

    /** #199: la aprobada que no se dio de alta queda rechazada, con el motivo */
    public function anular(): void
    {
        $p = AnularAprobacion::ejecutar(Preinscripcion::findOrFail($this->anularId), $this->motivo);

        $this->cerrar();
        $this->aviso = "Se anuló la aprobación de {$p->apellido}, {$p->nombre}. ".self::sobreElCorreo('Se le envía el motivo por correo.');
    }

    public function darDeAlta(int $id): void
    {
        $p = Preinscripcion::findOrFail($id);
        DarDeAlta::ejecutar($p);

        $this->aviso = "{$p->apellido}, {$p->nombre} quedó inscripto en el curso. ".self::sobreElCorreo('Se le envía el correo para crear su contraseña.');
    }

    /** Texto sobre el correo del aviso. #189: si el envío está desactivado, no se dice que se mandó. */
    public const CORREO_DESACTIVADO = 'El envío de correos está desactivado: avisale por teléfono.';

    public static function sobreElCorreo(string $siEstaActivo): string
    {
        return Correo::activo() ? $siEstaActivo : self::CORREO_DESACTIVADO;
    }

    public function registrarAviso(int $id): void
    {
        $p = Preinscripcion::findOrFail($id);
        RegistrarAviso::ejecutar($p);

        $this->aviso = "Aviso a {$p->apellido}, {$p->nombre} registrado.";
    }

    public function render()
    {
        $texto = trim($this->buscar);

        $preinscripciones = Preinscripcion::with(['curso.sede', 'curso.planEstudio', 'inscripcion'])
            ->when($this->estado !== '', fn ($q) => $q->where('estado', $this->estado))
            ->when($this->cursoId, fn ($q) => $q->where('curso_id', $this->cursoId))
            ->when($texto !== '', fn ($q) => $q->where(function ($w) use ($texto) {
                $w->where('dni', 'like', "%{$texto}%")
                  ->orWhere('apellido', 'like', "%{$texto}%")
                  ->orWhere('nombre', 'like', "%{$texto}%");
            }))
            ->orderBy('created_at')   // por orden de llegada
            ->orderBy('id')
            ->paginate(15);

        // Lista de espera: solo cuando hay un curso elegido. La vista SQL ya ordena por llegada.
        $espera = $this->cursoId
            ? DB::table('v_lista_espera')->where('curso_id', $this->cursoId)->orderBy('posicion')->get()
            : collect();

        $cursoElegido = $this->cursoId ? Curso::with(['sede', 'planEstudio'])->find($this->cursoId) : null;

        return view('livewire.admin.preinscripciones.index', [
            'preinscripciones' => $preinscripciones,
            'cursos'           => Curso::with(['sede', 'planEstudio'])->get()
                ->mapWithKeys(fn (Curso $c) => [$c->id => $this->nombreCurso($c)])
                ->sort(),
            'espera'           => $espera,
            'cursoElegido'     => $cursoElegido,
            'disponibles'      => $cursoElegido?->cupo_disponible,
            'detalle'          => $this->verId ? Preinscripcion::with(['curso.sede', 'curso.planEstudio', 'inscripcion', 'documentacionRegistradaPor'])->find($this->verId) : null,
            'aDocumentar'      => $this->documentacionId ? Preinscripcion::find($this->documentacionId) : null,
            'aRechazar'        => $this->rechazarId ? Preinscripcion::find($this->rechazarId) : null,
            'aAnular'          => $this->anularId ? Preinscripcion::find($this->anularId) : null,
            'correoActivo'     => Correo::activo(), // #189
        ]);
    }

    public function nombreCurso(Curso $curso): string
    {
        return "{$curso->planEstudio->nombre} · {$curso->sede->nombre} · turno {$curso->turno}";
    }
}