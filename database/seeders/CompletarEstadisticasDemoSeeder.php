<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class CompletarEstadisticasDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'demo'])) {
            throw new RuntimeException(
                'Este seeder solo se puede ejecutar en local o demo.'
            );
        }

        // Las escrituras de demostración no se atribuyen a una sesión de usuario.
        DB::statement('SET @app_usuario_id = NULL, @app_ip = NULL');

        $periodoId = DB::table('periodos_lectivos')
            ->where('anio', 2026)
            ->whereNull('cuatrimestre')
            ->value('id');

        if (! $periodoId) {
            throw new RuntimeException('No se encontró el período anual 2026.');
        }

        $profesorId = User::role('profesor')
            ->where('email', 'profesor@nep30.test')
            ->value('id');

        if (! $profesorId) {
            throw new RuntimeException('No se encontró profesor@nep30.test.');
        }

        // Solo se toca la sede de prueba y su anexo: nunca las sedes reales.
        $sedesDemo = DB::table('sedes')
            ->where('nombre', 'like', '%(prueba)')
            ->pluck('id');

        if ($sedesDemo->isEmpty()) {
            throw new RuntimeException('No se encontraron las sedes de prueba.');
        }

        $cursos = DB::table('cursos as c')
            ->join('planes_estudio as p', 'p.id', '=', 'c.plan_id')
            ->where('c.periodo_id', $periodoId)
            ->whereIn('c.sede_id', $sedesDemo)
            ->get([
                'c.id as curso_id',
                'p.nombre as plan',
            ]);

        if ($cursos->isEmpty()) {
            throw new RuntimeException('No se encontraron cursos del período 2026.');
        }

        // Asegura que cada materia tenga una asignación válida y cinco clases.
        $clasesPorCursoYMateria = [];

        foreach ($cursos as $curso) {
            $materias = DB::table('materias')
                ->where('plan_id', DB::table('cursos')
                    ->where('id', $curso->curso_id)
                    ->value('plan_id'))
                ->orderBy('id')
                ->get(['id']);

            foreach ($materias as $indice => $materia) {
                $asignacionId = DB::table('curso_profesores')
                    ->where('curso_id', $curso->curso_id)
                    ->where('materia_id', $materia->id)
                    ->where('profesor_id', $profesorId)
                    ->value('id');

                if (! $asignacionId) {
                    $asignacionId = DB::table('curso_profesores')->insertGetId([
                        'curso_id' => $curso->curso_id,
                        'materia_id' => $materia->id,
                        'profesor_id' => $profesorId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $clasesPorCursoYMateria[$curso->curso_id][$materia->id] = [];

                for ($dia = 2; $dia <= 6; $dia++) {
                    $fecha = sprintf('2026-11-%02d', $dia);
                    $horaInicio = sprintf('%02d:00:00', 8 + ($indice * 2));

                    DB::table('clases')->updateOrInsert(
                        [
                            'curso_profesor_id' => $asignacionId,
                            'fecha' => $fecha,
                            'hora_inicio' => $horaInicio,
                        ],
                        [
                            'hora_fin' => sprintf('%02d:00:00', 12 + ($indice * 2)),
                            'tema' => "Clase demo {$dia}",
                            'estado' => 'dictada',
                            'updated_at' => now(),
                            'created_at' => now(),
                        ]
                    );

                    $claseId = DB::table('clases')
                        ->where('curso_profesor_id', $asignacionId)
                        ->where('fecha', $fecha)
                        ->where('hora_inicio', $horaInicio)
                        ->value('id');

                    $clasesPorCursoYMateria[$curso->curso_id][$materia->id][] =
                        (int) $claseId;
                }
            }
        }

        // Crea los alumnos ficticios que falten (la base puede tener solo la carga vieja).
        $this->crearAlumnosFaltantes($periodoId, $sedesDemo->all());

        // Distribuye el género entre los 90 alumnos ficticios existentes.
        $alumnos = User::role('alumno')
            ->where('email', 'like', 'alumno%@nep30.test')
            ->orderBy('id')
            ->get(['id']);

        if ($alumnos->count() !== 90) {
            throw new RuntimeException(
                "Se esperaban 90 alumnos; se encontraron {$alumnos->count()}."
            );
        }

        foreach ($alumnos as $indice => $alumno) {
            $genero = match (true) {
                $indice < 30 => 'mujer',
                $indice < 60 => 'varon',
                default => 'no_informa',
            };

            DB::table('users')
                ->where('id', $alumno->id)
                ->update(['genero' => $genero]);
        }

        // Conserva las bajas existentes. Entre el resto distribuye:
        // 20 aprobados, 10 desaprobados, 8 abandonos y los demás cursando.
        $inscripciones = DB::table('inscripciones as i')
            ->join('cursos as c', 'c.id', '=', 'i.curso_id')
            ->where('c.periodo_id', $periodoId)
            ->whereIn('c.sede_id', $sedesDemo)
            ->whereIn('i.alumno_id', User::where('email', 'like', 'alumno%@nep30.test')->pluck('id'))
            ->orderBy('i.id')
            ->get([
                'i.id',
                'i.alumno_id',
                'i.curso_id',
                'i.estado',
            ]);

        $categoriaPorInscripcion = [];
        $indiceAcademico = 0;

        foreach ($inscripciones as $inscripcion) {
            if ($inscripcion->estado === 'baja') {
                $categoriaPorInscripcion[$inscripcion->id] = 'baja';
                continue;
            }

            $categoriaPorInscripcion[$inscripcion->id] = match (true) {
                $indiceAcademico < 20 => 'aprobado',
                $indiceAcademico < 30 => 'desaprobado',
                $indiceAcademico < 38 => 'abandono',
                default => 'cursando',
            };

            $indiceAcademico++;
        }

        foreach ($inscripciones as $inscripcion) {
            $categoria = $categoriaPorInscripcion[$inscripcion->id];
            $materias = DB::table('inscripcion_materias')
                ->where('inscripcion_id', $inscripcion->id)
                ->orderBy('materia_id')
                ->get(['id', 'materia_id']);

            foreach ($materias as $indiceMateria => $materia) {
                $esMateriaDesaprobada =
                    $categoria === 'desaprobado' && $indiceMateria === 0;

                $estadoMateria = match (true) {
                    $categoria === 'aprobado' => 'acreditada',
                    $esMateriaDesaprobada => 'libre',
                    default => 'cursando',
                };

                DB::table('inscripcion_materias')
                    ->where('id', $materia->id)
                    ->update([
                        'estado' => $estadoMateria,
                        'nota_final' => match (true) {
                            $categoria === 'aprobado' => 8,
                            $esMateriaDesaprobada => 4,
                            default => null,
                        },
                        'fecha_acreditacion' => $categoria === 'aprobado'
                            ? '2026-11-30'
                            : null,
                        'updated_at' => now(),
                    ]);

                $clases = $clasesPorCursoYMateria[$inscripcion->curso_id]
                    [$materia->materia_id] ?? [];

                foreach ($clases as $indiceClase => $claseId) {
                    $estadoAsistencia = match ($categoria) {
                        'aprobado' => 'presente',
                        'abandono' => 'ausente',
                        default => match (($inscripcion->id + $indiceClase) % 5) {
                            0 => 'ausente',
                            1 => 'justificado',
                            2 => 'tarde',
                            default => 'presente',
                        },
                    };

                    DB::table('asistencias')->updateOrInsert(
                        [
                            'clase_id' => $claseId,
                            'inscripcion_id' => $inscripcion->id,
                        ],
                        [
                            'estado' => $estadoAsistencia,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]
                    );
                }
            }
        }

        $this->command?->info(
            'Datos estadísticos demo completados.'
        );
    }

    /**
     * Crea los alumnos demo 3 al 90 que todavía no existan, con su inscripción
     * y sus materias. Se puede repetir: lo que ya existe no se duplica.
     */
    private function crearAlumnosFaltantes(int $periodoId, array $sedesDemo): void
    {
        $sedeId = DB::table('sedes')
            ->where('nombre', 'Sede Central (prueba)')
            ->value('id');

        if (! $sedeId) {
            throw new RuntimeException('No se encontró la Sede Central (prueba).');
        }

        $curso = fn (string $plan) => DB::table('cursos as c')
            ->join('planes_estudio as p', 'p.id', '=', 'c.plan_id')
            ->where('c.periodo_id', $periodoId)
            ->whereIn('c.sede_id', $sedesDemo)
            ->where('p.nombre', $plan)
            ->orderBy('c.id')
            ->first(['c.id', 'c.plan_id']);

        $cursoInfo = $curso('Operador de Informática para la Administración y Gestión');
        $cursoAlfa = $curso('Primaria para adultos: Alfabetización');

        if (! $cursoInfo || ! $cursoAlfa) {
            throw new RuntimeException(
                'Faltan los cursos demo de Informática o Alfabetización.'
            );
        }

        $materias = fn (int $planId, array $nombres) => DB::table('materias')
            ->where('plan_id', $planId)
            ->whereIn('nombre', $nombres)
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $materiasInfo = $materias($cursoInfo->plan_id, [
            'Módulo 1: Ofimática',
            'Módulo 2: Gestión administrativa',
        ]);
        $materiasAlfa = $materias($cursoAlfa->plan_id, ['Lengua', 'Matemática']);

        if (count($materiasInfo) !== 2 || count($materiasAlfa) !== 2) {
            throw new RuntimeException('Faltan las materias demo.');
        }

        // La carga vieja deja cupos de 20 y 25; para 90 alumnos hacen falta 50 por curso.
        // Solo se tocan los dos cursos demo y nunca se baja un cupo.
        DB::table('cursos')
            ->whereIn('id', [$cursoInfo->id, $cursoAlfa->id])
            ->where('cupo', '<', 50)
            ->update(['cupo' => 50, 'updated_at' => now()]);

        $creados = 0;

        for ($i = 3; $i <= 90; $i++) {
            $numero = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $email = "alumno{$numero}@nep30.test";

            $alumno = User::where('email', $email)->first();

            if (! $alumno) {
                $alumno = User::create([
                    'dni' => (string) (30000100 + $i),
                    'apellido' => 'Prueba',
                    'nombre' => ($i % 2 === 0 ? 'Alumna' : 'Alumno')." Demo {$i}",
                    'email' => $email,
                    'password' => Hash::make('password'),
                    'sede_id' => $sedeId,
                    'fecha_nacimiento' => '2000-05-10',
                    'genero' => null, // lo asigna más abajo este mismo seeder
                    'activo' => $i % 10 !== 0,
                ]);

                $alumno->forceFill(['email_verified_at' => now()])->save();
                $alumno->assignRole('alumno');
                $creados++;
            }

            $esInfo = $i % 2 === 0;
            $cursoId = $esInfo ? $cursoInfo->id : $cursoAlfa->id;
            $materiasCurso = $esInfo ? $materiasInfo : $materiasAlfa;
            $esBaja = $i > 80;

            $inscripcionId = DB::table('inscripciones')
                ->where('alumno_id', $alumno->id)
                ->where('curso_id', $cursoId)
                ->value('id');

            if (! $inscripcionId) {
                $inscripcionId = DB::table('inscripciones')->insertGetId([
                    'alumno_id' => $alumno->id,
                    'curso_id' => $cursoId,
                    'fecha_inscripcion' => '2026-03-02',
                    'estado' => $esBaja ? 'baja' : 'activa',
                    'fecha_baja' => $esBaja ? '2026-05-01' : null,
                    'motivo_baja' => $esBaja
                        ? 'Baja de prueba para demostración'
                        : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            foreach ($materiasCurso as $materiaId) {
                DB::table('inscripcion_materias')->updateOrInsert(
                    [
                        'inscripcion_id' => $inscripcionId,
                        'materia_id' => $materiaId,
                    ],
                    [
                        'estado' => 'cursando',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }
        }

        $this->command?->info("Alumnos demo creados: {$creados}.");
    }
}