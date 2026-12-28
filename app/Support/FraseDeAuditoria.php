<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * #205: cuenta cada movimiento de la auditoría como lo contaría una persona, para quien no tiene
 * conocimientos técnicos (el Auditor y la dirección).
 *
 * Reglas: nombre y después apellido; verbos de todos los días; si algo cambió, se dice cómo era y
 * cómo quedó; no se supone nada que no esté guardado; los textos no dependen del género.
 * Para sumar un movimiento nuevo: agregar su caso en el método de su tabla. Si falta, sale una frase general.
 */
class FraseDeAuditoria
{
    private const NADIE = 'una persona que ya no figura en el sistema';

    private const EVALUACIONES = [
        'parcial' => 'el parcial', 'recuperatorio' => 'el recuperatorio',
        'trabajo_practico' => 'el trabajo práctico', 'final' => 'el final',
    ];

    private const ASISTENCIA = [
        'presente' => 'presente', 'ausente' => 'ausente',
        'tarde' => 'con llegada tarde', 'justificado' => 'con falta justificada',
    ];

    private const MATERIA = ['cursando' => 'en curso', 'acreditada' => 'aprobada', 'pendiente' => 'pendiente', 'libre' => 'libre'];

    private const DATOS = ['apellido' => 'el apellido', 'nombre' => 'el nombre', 'dni' => 'el DNI', 'email' => 'el correo'];

    private const ETIQUETAS = ['asunto' => 'Asunto', 'plan' => 'Curso', 'sede' => 'Sede', 'turno' => 'Turno', 'materia' => 'Materia', 'clase' => 'Clase'];

    private string $quien;

    private string $persona;

    /** @var array<int, array{que: string, era: string, ahora: string}> */
    private array $cambios = [];

    private function __construct(private readonly array $fila, private readonly array $datos)
    {
        $this->quien = $fila['actor'] ?? 'El sistema';
        $this->persona = $datos['persona'] ?? self::NADIE;
    }

    /**
     * @param  iterable<array>  $filas  renglones de RegistroDeAuditoria::buscar()
     * @return array<int, array{titulo: string, frase: string, completa: string, quien: string, cambios: array, datos: array<string, string>}>
     */
    public static function deRegistros(iterable $filas): array
    {
        $datos = NombresDeAuditoria::deRegistros($filas);

        $textos = [];
        foreach ($filas as $f) {
            $textos[$f['id']] = self::de($f, $datos[$f['id']] ?? []);
        }

        return $textos;
    }

    /** Un renglón, con los datos que devuelve NombresDeAuditoria */
    public static function de(array $fila, array $datos): array
    {
        $yo = new self($fila, $datos);

        [$titulo, $frase] = match ($fila['tabla']) {
            'observaciones'        => $yo->observacion(),
            'preinscripciones'     => $yo->preinscripcion(),
            'inscripciones'        => $yo->inscripcion(),
            'inscripcion_materias' => $yo->materia(),
            'evaluaciones'         => $yo->nota(),
            'asistencias'          => $yo->asistencia(),
            'clases'               => $yo->clase(),
            'users'                => $yo->usuario(),
            'model_has_roles'      => $yo->rol(),
            default                => null,
        } ?? $yo->general();
        $frase = ucfirst($frase);

        return [
            'titulo'   => $titulo,
            'frase'    => $frase,
            'completa' => self::cuando($fila['fecha']).', '.self::minuscula($frase),
            'quien'    => $yo->desdeLaWeb() ? $yo->persona.' (desde la página web)' : $yo->quien,
            'cambios'  => $yo->cambios,
            'datos'    => $yo->ordenados(),
        ];
    }

    // ── Una función por tabla: devuelve [título, frase] o null si el movimiento no está previsto ──

    /** #200: la observación del Auditor o la respuesta del Administrador (sin el contenido) */
    private function observacion(): ?array
    {
        $asunto = "«{$this->ahora('asunto')}»";

        return match (true) {
            $this->fila['accion'] === 'alta' => ['Observación enviada', "{$this->quien} envió una observación{$this->en('plan')}: {$asunto}."],
            $this->ahora('estado') === 'resuelta' => ['Observación respondida', "{$this->quien} respondió la observación {$asunto} y la marcó como resuelta."],
            default => null,
        };
    }

    private function preinscripcion(): ?array
    {
        $curso = $this->en('plan');

        if ($this->fila['accion'] === 'alta') {
            $hizo = $this->desdeLaWeb()
                ? "{$this->persona} se preinscribió{$curso} desde la página web."
                : "{$this->quien} cargó la preinscripción de {$this->persona}{$curso}.";

            return $this->ahora('estado') === 'en_espera'
                ? ['Preinscripción en lista de espera', "{$hizo} Como no había lugar, quedó en lista de espera."]
                : ['Preinscripción nueva', $hizo];
        }

        // #199: estaba aprobada y se dejó sin efecto (no es lo mismo que rechazar una nueva)
        if ($this->antes('estado') === 'aprobada' && $this->ahora('estado') === 'rechazada') {
            return ['Aprobación anulada', "{$this->quien} anuló la aprobación de la preinscripción de {$this->persona}{$curso}.".$this->motivo('observacion')];
        }

        if ($this->cambio('estado')) {
            return match ($this->ahora('estado')) {
                'aprobada'  => ['Preinscripción aprobada', "{$this->quien} aprobó la preinscripción de {$this->persona}{$curso}."],
                'rechazada' => ['Preinscripción rechazada', "{$this->quien} rechazó la preinscripción de {$this->persona}{$curso}.".$this->motivo('observacion')],
                'pendiente' => ['Salió de la lista de espera', "La preinscripción de {$this->persona}{$curso} salió de la lista de espera y quedó pendiente de revisión."],
                'en_espera' => ['Pasó a la lista de espera', "La preinscripción de {$this->persona}{$curso} pasó a la lista de espera."],
                default     => null,
            };
        }

        if ($this->cambio('documentacion_en') || $this->cambio('documentacion_obs')) {
            $nota = $this->ahora('documentacion_obs') ? " Dejó esta nota: «{$this->ahora('documentacion_obs')}»." : '';

            return match (true) {
                ! $this->ahora('documentacion_en') => ['Documentación sin presentar', "{$this->quien} quitó la marca de documentación presentada de {$this->persona}."],
                ! $this->antes('documentacion_en') => ['Documentación presentada', "{$this->quien} anotó que {$this->persona} presentó la documentación".($curso ? ' para '.$this->datos['plan'] : '').".{$nota}"],
                default                            => ['Documentación actualizada', "{$this->quien} actualizó lo anotado sobre la documentación de {$this->persona}.{$nota}"],
            };
        }

        if ($this->cambio('avisado_en')) {
            return ['Aviso a la persona', "{$this->quien} anotó que le avisó a {$this->persona}, que estaba en lista de espera".($curso ? ' para '.$this->datos['plan'] : '').'.'];
        }

        return null;
    }

    private function inscripcion(): ?array
    {
        $curso = isset($this->datos['plan']) ? "l curso de {$this->datos['plan']}" : ' un curso';   // «en el curso de…», «del curso de…»
        $en = isset($this->datos['plan']) ? 'en e'.$curso : 'en'.$curso;

        if ($this->fila['accion'] === 'alta') {
            $donde = isset($this->datos['sede'], $this->datos['turno'])
                ? ' Va a cursar en '.self::sede($this->datos['sede']).", en el turno {$this->datos['turno']}." : '';

            return ['Inscripción nueva', "{$this->quien} anotó a {$this->persona} {$en}.{$donde}"];
        }

        return match ($this->cambio('estado') ? $this->ahora('estado') : null) {
            'baja'       => ['Baja del curso', "{$this->quien} dio de baja a {$this->persona} de{$curso}.".$this->motivo('motivo_baja')],
            'activa'     => ['Vuelta al curso', "{$this->quien} volvió a anotar a {$this->persona} {$en}."],
            'finalizada' => ['Curso terminado', isset($this->datos['plan'])
                ? "Se marcó como terminado el curso de {$this->datos['plan']} de {$this->persona}."
                : "Se marcó como terminado un curso de {$this->persona}."],
            default      => null,
        };
    }

    private function materia(): ?array
    {
        $materia = $this->materiaCorta() ?? 'una materia';
        $nota = self::numero($this->ahora('nota_final'));

        if ($this->cambio('nota_final') && $this->antes('nota_final') !== null) {
            $this->anotar('Nota final', self::numero($this->antes('nota_final')), $nota ?? 'Sin nota');
        }

        // La administración reabrió un módulo ya cerrado
        if (in_array($this->antes('estado'), ['acreditada', 'pendiente'], true) && $this->ahora('estado') === 'cursando') {
            $tenia = self::numero($this->antes('nota_final'));

            return ['Módulo reabierto', "{$this->quien} reabrió {$materia} de {$this->persona}, que figuraba «".(self::MATERIA[$this->antes('estado')] ?? $this->antes('estado')).'»'
                .($tenia ? " con un {$tenia}" : '').'.'.$this->autorizacion()];
        }

        if ($this->cambio('estado')) {
            $antes = self::MATERIA[$this->antes('estado')] ?? $this->antes('estado');
            $ahora = self::MATERIA[$this->ahora('estado')] ?? $this->ahora('estado');

            return match ($this->ahora('estado')) {
                'acreditada' => ['Materia aprobada', "{$this->persona} aprobó {$materia}".($nota ? " con un {$nota}." : '.')],
                'libre'      => ['Materia libre', "{$this->persona} quedó libre en {$materia}."],
                default      => ['Cambio en una materia', "Cambió la situación de {$this->persona} en {$materia}: figuraba «{$antes}» y ahora figura «{$ahora}»."],
            };
        }

        if ($this->cambio('nota_final')) {
            return ['Nota final', match (true) {
                $nota === null                         => "Se quitó la nota final de {$this->persona} en {$materia}. Tenía un ".self::numero($this->antes('nota_final')).'.',
                $this->antes('nota_final') === null    => "{$this->persona} quedó con un {$nota} como nota final en {$materia}.",
                default                                => "Cambió la nota final de {$this->persona} en {$materia}: tenía un ".self::numero($this->antes('nota_final'))." y ahora tiene un {$nota}.",
            }];
        }

        return null;
    }

    private function nota(): ?array
    {
        $tipo = $this->ahora('tipo') ?? $this->antes('tipo');
        $en = 'en '.(self::EVALUACIONES[$tipo] ?? 'una evaluación').($this->materiaCorta() ? ' de '.$this->materiaCorta() : '');
        $era = self::numero($this->antes('nota'));
        $es = self::numero($this->ahora('nota'));

        if ($this->fila['accion'] === 'alta') {
            return ['Nota cargada', "{$this->quien} le puso un {$es} a {$this->persona} {$en}."];
        }
        if ($this->fila['accion'] === 'baja') {
            return ['Nota borrada', "{$this->quien} borró la nota de {$this->persona} {$en}.".($era ? " Tenía un {$era}." : '')];
        }

        $partes = [];
        if ($this->cambio('nota') && $era !== $es) {
            $partes[] = "tenía un {$era} y ahora tiene un {$es}";
            $this->anotar('Nota', $era, $es);
        }
        if ($this->cambio('tipo')) {
            $antes = self::EVALUACIONES[$this->antes('tipo')] ?? $this->antes('tipo');
            $ahora = self::EVALUACIONES[$this->ahora('tipo')] ?? $this->ahora('tipo');
            $partes[] = "figuraba como {$antes} y ahora figura como {$ahora}";
            $this->anotar('Evaluación', ucfirst($antes), ucfirst($ahora));
        }
        if ($this->cambio('fecha')) {
            $antes = self::dia($this->antes('fecha'));
            $ahora = self::dia($this->ahora('fecha'));
            $partes[] = "la fecha era el {$antes} y ahora es el {$ahora}";
            $this->anotar('Fecha', $antes, $ahora);
        }

        return $partes
            ? ['Nota corregida', "{$this->quien} corrigió la nota de {$this->persona} {$en}: ".self::lista($partes).'.'.$this->autorizacion()]
            : ['Nota guardada sin cambios', "{$this->quien} volvió a guardar la nota de {$this->persona} {$en}, sin cambiarla."];
    }

    private function asistencia(): ?array
    {
        if (! $this->cambio('estado')) {
            return null;
        }
        $antes = self::ASISTENCIA[$this->antes('estado')] ?? $this->antes('estado');
        $ahora = self::ASISTENCIA[$this->ahora('estado')] ?? $this->ahora('estado');
        $clase = isset($this->datos['clase']) ? ' en la clase del '.self::dia($this->datos['clase']) : '';
        $clase .= $clase && $this->materiaCorta() ? ' de '.$this->materiaCorta() : '';
        $this->anotar('Asistencia', ucfirst($antes), ucfirst($ahora));

        return ['Asistencia corregida', "{$this->quien} corrigió la asistencia de {$this->persona}{$clase}: figuraba {$antes} y ahora figura {$ahora}.".$this->autorizacion()];
    }

    /** #177: el administrador corrigió la fecha, el tema o el estado de una clase */
    private function clase(): ?array
    {
        $partes = [];
        if ($this->cambio('estado')) {
            $partes[] = "figuraba como {$this->antes('estado')} y ahora figura como {$this->ahora('estado')}";
            $this->anotar('Clase', ucfirst($this->antes('estado')), ucfirst($this->ahora('estado')));
        }
        if ($this->cambio('fecha')) {
            [$antes, $ahora] = [self::dia($this->antes('fecha')), self::dia($this->ahora('fecha'))];
            $partes[] = "la fecha era el {$antes} y ahora es el {$ahora}";
            $this->anotar('Fecha', $antes, $ahora);
        }
        if ($this->cambio('tema')) {
            [$antes, $ahora] = [$this->antes('tema') ?? 'Sin tema', $this->ahora('tema') ?? 'Sin tema'];
            $partes[] = "el tema era «{$antes}» y ahora es «{$ahora}»";
            $this->anotar('Tema', $antes, $ahora);
        }
        if (! $partes) {
            return null;
        }
        $materia = $this->materiaCorta() ? ' de '.$this->materiaCorta() : '';

        return ['Clase corregida', "{$this->quien} corrigió la clase del ".self::dia($this->antes('fecha'))."{$materia}: ".self::lista($partes).'.'.$this->autorizacion()];
    }

    /** #177: si se corrigió algo cargado otro día, quién lo autorizó y por qué */
    private function autorizacion(): string
    {
        $autorizo = trim((string) $this->ahora('autorizo'));

        return $autorizo === '' ? '' : " Como se había cargado otro día, lo autorizó {$autorizo}.".$this->motivo('motivo_correccion');
    }

    private function usuario(): ?array
    {
        if ($this->fila['accion'] === 'alta') {
            return ['Cuenta nueva', "{$this->quien} le creó una cuenta a {$this->persona} para que pueda entrar al campus."];
        }

        $propio = $this->fila['usuario_id'] !== null && $this->fila['usuario_id'] === $this->fila['registro_id'];
        $frases = [];

        if ($this->cambio('deleted_at')) {
            $frases[] = $this->ahora('deleted_at')
                ? ['Cuenta eliminada', "{$this->quien} eliminó la cuenta de {$this->persona}."]
                : ['Cuenta recuperada', "{$this->quien} recuperó la cuenta de {$this->persona}, que estaba eliminada."];
        } elseif ($this->cambio('activo')) {
            $frases[] = $this->ahora('activo')
                ? ['Cuenta activada', "{$this->quien} volvió a activar la cuenta de {$this->persona}."]
                : ['Cuenta desactivada', "{$this->quien} desactivó la cuenta de {$this->persona}. Ya no puede entrar al campus."];
        }

        $partes = [];
        foreach (self::DATOS as $campo => $texto) {
            if ($this->cambio($campo)) {
                $antes = $this->antes($campo) ?? 'vacío';
                $ahora = $this->ahora($campo) ?? 'vacío';
                $partes[] = "{$texto} era {$antes} y ahora es {$ahora}";
                $this->anotar(ucfirst(preg_replace('/^el /', '', $texto)), $antes, $ahora);
            }
        }
        if ($partes) {
            $frases[] = ['Datos corregidos', ($propio ? "{$this->persona} corrigió sus datos: " : "{$this->quien} corrigió los datos de {$this->persona}: ").self::lista($partes).'.'];
        }

        // Sin sesión iniciada (por ejemplo, «Olvidé mi contraseña») no se sabe quién fue: no se supone
        if ($this->ahora('password_cambiada')) {
            $frases[] = ['Contraseña cambiada', match (true) {
                $propio                        => "{$this->persona} cambió su contraseña.",
                $this->fila['actor'] === null  => "Se cambió la contraseña de {$this->persona}.",
                default                        => "{$this->quien} cambió la contraseña de {$this->persona}.",
            }];
        }

        return $frases ? [$frases[0][0], implode(' ', array_column($frases, 1))] : null;
    }

    private function rol(): ?array
    {
        $rol = ucfirst((string) ($this->ahora('rol') ?? $this->antes('rol')));

        return match (true) {
            $rol === ''                       => null,
            $this->fila['accion'] === 'alta'  => ['Acceso agregado', "{$this->quien} le dio a {$this->persona} acceso como {$rol}."],
            $this->fila['accion'] === 'baja'  => ['Acceso quitado', "{$this->quien} le quitó a {$this->persona} el acceso como {$rol}."],
            default                           => null,
        };
    }

    /** Un movimiento que todavía no tiene su frase: se cuenta en general, sin nombres internos */
    private function general(): array
    {
        return ['Otro cambio', isset($this->datos['persona'])
            ? "{$this->quien} hizo un cambio en los datos de {$this->persona}."
            : "{$this->quien} hizo un cambio en los datos del sistema."];
    }

    // ── Ayudas ─────────────────────────────────────────────

    private function antes(string $campo): mixed
    {
        return $this->fila['antes'][$campo] ?? null;
    }

    private function ahora(string $campo): mixed
    {
        return $this->fila['despues'][$campo] ?? null;
    }

    private function cambio(string $campo): bool
    {
        return in_array($campo, array_column($this->fila['cambios'], 'campo'), true);
    }

    private function anotar(string $que, string $era, string $ahora): void
    {
        $this->cambios[] = compact('que', 'era', 'ahora');
    }

    /** La preinscripción del sitio público no tiene usuario: la hizo la misma persona */
    private function desdeLaWeb(): bool
    {
        return $this->fila['tabla'] === 'preinscripciones' && $this->fila['accion'] === 'alta' && $this->fila['actor'] === null;
    }

    private function en(string $dato): string
    {
        return isset($this->datos[$dato]) ? ' en '.$this->datos[$dato] : '';
    }

    private function motivo(string $campo): string
    {
        $motivo = trim((string) $this->ahora($campo));

        return $motivo === '' ? '' : ' El motivo fue: «'.rtrim($motivo, '.').'».';
    }

    /** «Módulo 1: Corte y peinado» → «Corte y peinado» (el nombre completo va en los datos) */
    private function materiaCorta(): ?string
    {
        return isset($this->datos['materia']) ? preg_replace('/^Módulo \d+:\s*/u', '', $this->datos['materia']) : null;
    }

    /** @return array<string, string>  etiqueta → valor, para la lista del detalle */
    private function ordenados(): array
    {
        $orden = isset($this->datos['persona']) ? ['Sobre quién' => $this->datos['persona']] : [];
        foreach (self::ETIQUETAS as $campo => $etiqueta) {
            if (isset($this->datos[$campo])) {
                $valor = $this->datos[$campo];
                $orden[$etiqueta] = $valor instanceof Carbon ? $valor->format('d/m/Y') : ($campo === 'turno' ? ucfirst($valor) : $valor);
            }
        }

        return $orden;
    }

    /** 8.00 → «8»; 6.5 → «6,50» */
    private static function numero(mixed $n): ?string
    {
        if (! is_numeric($n)) {
            return null;
        }

        return fmod((float) $n, 1.0) === 0.0 ? (string) (int) $n : number_format((float) $n, 2, ',', '');
    }

    /** «10 de marzo»; con el año si no es el actual */
    private static function dia(mixed $fecha): string
    {
        $f = Carbon::parse($fecha)->locale('es');

        return $f->translatedFormat($f->isCurrentYear() ? 'j \d\e F' : 'j \d\e F \d\e Y');
    }

    /** «El martes 22 de diciembre, a las 22:52» */
    private static function cuando(Carbon $fecha): string
    {
        return 'El '.$fecha->copy()->locale('es')->translatedFormat('l').' '.self::dia($fecha)
            .($fecha->hour === 1 ? ', a la ' : ', a las ').$fecha->format('G:i');
    }

    /** «el Anexo San Isidro», «la Sede Central»; si no empieza así, el nombre solo */
    private static function sede(string $nombre): string
    {
        return match (true) {
            str_starts_with($nombre, 'Anexo') => 'el '.$nombre,
            str_starts_with($nombre, 'Sede')  => 'la '.$nombre,
            default                           => $nombre,
        };
    }

    /** «a; b; y c» (con punto y coma, porque cada parte ya lleva una «y») */
    private static function lista(array $partes): string
    {
        $ultima = array_pop($partes);

        return $partes ? implode('; ', $partes).'; y '.$ultima : $ultima;
    }

    /** Después de la fecha la frase sigue en minúscula, salvo que empiece con el nombre de una persona */
    private static function minuscula(string $frase): string
    {
        return preg_match('/^(El sistema|La preinscripción|Se |Cambió |Una persona)/u', $frase) ? lcfirst($frase) : $frase;
    }
}
