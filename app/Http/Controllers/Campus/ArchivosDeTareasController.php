<?php

namespace App\Http\Controllers\Campus;

use App\Http\Controllers\Controller;
use App\Models\Entrega;
use App\Models\Inscripcion;
use App\Models\Tarea;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * HU12 (#119, #203): la consigna de una tarea y las entregas (disco privado «local»), para ver o descargar.
 * Contrato (#117):
 *   tareas.archivo, tareas.ver     → el profesor de la asignación o un alumno activo del curso
 *   entregas.archivo, entregas.ver → el profesor de la asignación o el alumno dueño (con su inscripción activa)
 * Cualquier otro: 403. Si no hay archivo: 404 (se controla después del permiso, para no revelar nada).
 * «Ver» lo muestra en el navegador: solo PDF, JPG y PNG. Los demás tipos: 404.
 */
class ArchivosDeTareasController extends Controller
{
    public function consigna(Tarea $tarea): StreamedResponse
    {
        return $this->descargar(...$this->archivoDeConsigna($tarea));
    }

    public function verConsigna(Tarea $tarea): StreamedResponse
    {
        return $this->mostrar(...$this->archivoDeConsigna($tarea));
    }

    public function entrega(Entrega $entrega): StreamedResponse
    {
        return $this->descargar(...$this->archivoDeEntrega($entrega));
    }

    public function verEntrega(Entrega $entrega): StreamedResponse
    {
        return $this->mostrar(...$this->archivoDeEntrega($entrega));
    }

    // ── Permisos: los mismos para ver y para descargar ─────

    /** @return array{0: string, 1: string}  ruta en el disco y nombre para la persona */
    private function archivoDeConsigna(Tarea $tarea): array
    {
        $cp = $tarea->cursoProfesor;

        $puede = $cp->profesor_id === Auth::id()
            || Inscripcion::activas()->where('alumno_id', Auth::id())->where('curso_id', $cp->curso_id)->exists();

        abort_unless($puede, 403);

        return $this->archivo($tarea->archivo_ruta, "{$tarea->titulo} - consigna");
    }

    /** @return array{0: string, 1: string} */
    private function archivoDeEntrega(Entrega $entrega): array
    {
        $inscripcion = $entrega->inscripcion;

        $puede = $entrega->tarea->cursoProfesor->profesor_id === Auth::id()
            || ($inscripcion->alumno_id === Auth::id() && $inscripcion->estado === 'activa');

        abort_unless($puede, 403);

        $alumno = $inscripcion->alumno;

        return $this->archivo($entrega->archivo_ruta, "{$entrega->tarea->titulo} - {$alumno->apellido} {$alumno->nombre}");
    }

    /** «TP 1 - Prueba Alumna Uno.pdf», sin los caracteres que no puede llevar un nombre de archivo */
    private function archivo(?string $ruta, string $nombre): array
    {
        abort_unless($ruta && Storage::disk('local')->exists($ruta), 404);

        $limpio = trim(preg_replace('/[\\\\\/:*?"<>|]+/', ' ', $nombre));
        $limpio = preg_replace('/\s+/', ' ', $limpio);

        return [$ruta, $limpio.'.'.pathinfo($ruta, PATHINFO_EXTENSION)];
    }

    // ── Respuestas ─────────────────────────────────────────

    private function descargar(string $ruta, string $nombre): StreamedResponse
    {
        return Storage::disk('local')->download($ruta, $nombre);
    }

    /**
     * El tipo sale de una lista fija y se le pide al navegador que lo respete (nosniff): un archivo
     * con otra cosa adentro no se ejecuta como página. no-store: no queda guardado en la computadora.
     */
    private function mostrar(string $ruta, string $nombre): StreamedResponse
    {
        $tipo = Entrega::TIPOS_QUE_SE_VEN[strtolower(pathinfo($ruta, PATHINFO_EXTENSION))] ?? null;

        abort_unless($tipo, 404);

        return Storage::disk('local')->response($ruta, $nombre, [
            'Content-Type'           => $tipo,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store',
        ]);
    }
}
