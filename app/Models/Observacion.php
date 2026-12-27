<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * #200: una observación del Auditor y la respuesta del Administrador (una sola).
 * Se crea con RegistrarObservacion y se responde con ResponderObservacion: ahí están los permisos.
 * La base no deja cambiar el texto original ni borrarla (trg_obs_bu y trg_obs_bd).
 */
class Observacion extends Model
{
    protected $table = 'observaciones';

    public const ESTADOS = ['pendiente' => 'Pendiente', 'resuelta' => 'Resuelta'];

    protected $fillable = ['autor_id', 'curso_id', 'asunto', 'detalle'];

    protected $attributes = ['estado' => 'pendiente'];

    protected $casts = ['respondida_en' => 'datetime', 'leida_en' => 'datetime'];

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id')->withTrashed();
    }

    public function respondidaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'respondida_por')->withTrashed();
    }

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class);
    }

    public function respuestaNueva(): bool
    {
        return $this->estado === 'resuelta' && $this->leida_en === null;
    }

    public function nombreDelCurso(): string
    {
        return $this->curso ? self::describir($this->curso) : 'General';
    }

    /** «Peluquería · Sede Central · turno tarde · 2026» */
    public static function describir(Curso $c): string
    {
        $p = $c->periodoLectivo;
        $periodo = $p ? $p->anio.($p->cuatrimestre ? " ({$p->cuatrimestre}.º cuatrimestre)" : '') : null;

        return implode(' · ', array_filter([$c->planEstudio->nombre, $c->sede->nombre, 'turno '.$c->turno, $periodo]));
    }
}
