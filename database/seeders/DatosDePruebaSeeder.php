<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DatosDePruebaSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'demo', 'testing'])) {
            throw new RuntimeException(
                'DatosDePruebaSeeder solo se puede ejecutar en local, demo o testing.'
            );
        }

        // Si ya existe la sede, no recrear sedes, cursos ni usuarios.
        if (DB::table('sedes')->where('nombre', 'Sede Central (prueba)')->exists()) {
            $this->command?->info(
                'Los datos de prueba ya estaban cargados. No se hicieron cambios.'
            );

            return;
        }

        $ahora = now();
        $ts = ['created_at' => $ahora, 'updated_at' => $ahora];
        $admin = User::role('administrador')->firstOrFail();

        $central = DB::table('sedes')->insertGetId([
            'nombre' => 'Sede Central (prueba)',
            'tipo' => 'central',
            'direccion' => 'Calle de prueba 123',
            'localidad' => 'Formosa',
            'telefono' => '3704 000000',
            'email' => 'sede@nep30.test',
            'latitud' => -26.1775000,
            'longitud' => -58.1781000,
            ...$ts,
        ]);

        $anexo = DB::table('sedes')->insertGetId([
            'nombre' => 'Anexo Barrio Norte (prueba)',
            'tipo' => 'anexo',
            'direccion' => 'Mz. 10 C. 5',
            'localidad' => 'Formosa',
            'latitud' => -26.1600000,
            'longitud' => -58.1900000,
            'observaciones' => 'Funciona en una escuela primaria (dato de prueba)',
            ...$ts,
        ]);

        $periodo = DB::table('periodos_lectivos')->insertGetId([
            'anio' => 2026,
            'cuatrimestre' => null,
            'fecha_inicio' => '2026-03-02',
            'fecha_fin' => '2026-12-11',
            ...$ts,
        ]);

        $plan = fn (string $nombre) => DB::table('planes_estudio')
            ->where('nombre', $nombre)
            ->value('id');

        $peluqueria = $plan('Peluquería');
        $informatica = $plan('Operador de Informática para la Administración y Gestión');
        $alfabetizacion = $plan('Primaria para adultos: Alfabetización');

        $crearMateria = fn (int $planId, string $nombre, ?int $ciclo = null) =>
            DB::table('materias')->insertGetId([
                'plan_id' => $planId,
                'nombre' => $nombre,
                'ciclo' => $ciclo,
                'carga_horaria' => 64,
                ...$ts,
            ]);

        $corte = $crearMateria($peluqueria, 'Módulo 1: Corte y peinado');
        $color = $crearMateria($peluqueria, 'Módulo 2: Coloración');
        $ofimatica = $crearMateria($informatica, 'Módulo 1: Ofimática');
        $gestion = $crearMateria($informatica, 'Módulo 2: Gestión administrativa');
        $lengua = $crearMateria($alfabetizacion, 'Lengua', 1);
        $matematica = $crearMateria($alfabetizacion, 'Matemática', 1);

        $crearCurso = fn (
            int $planId,
            int $sedeId,
            string $turno,
            string $desde,
            string $hasta,
            int $cupo
        ) => DB::table('cursos')->insertGetId([
            'plan_id' => $planId,
            'sede_id' => $sedeId,
            'periodo_id' => $periodo,
            'turno' => $turno,
            'dias' => 'Lunes a viernes',
            'hora_inicio' => $desde,
            'hora_fin' => $hasta,
            'cupo' => $cupo,
            ...$ts,
        ]);

        $cursoPelu = $crearCurso(
            $peluqueria,
            $central,
            'tarde',
            '14:00',
            '18:00',
            2
        );

        // En local/demo hay datos ficticios adicionales; testing conserva los cupos
        // que esperan OfertaTest: Informática 20 y Alfabetización 25.
        $cursoInfo = $crearCurso(
            $informatica,
            $central,
            'mañana',
            '08:00',
            '12:00',
            app()->environment(['local', 'demo']) ? 50 : 20
        );

        $cursoAlfabetizacion = $crearCurso(
            $alfabetizacion,
            $anexo,
            'noche',
            '19:00',
            '22:00',
            app()->environment(['local', 'demo']) ? 50 : 25
        );

        $crearUsuario = function (
            string $dni,
            string $nombre,
            string $email,
            string $rol,
            int $sedeId,
            string $fechaNacimiento = '1990-05-10',
            ?string $genero = null,
            bool $activo = true
        ): User {
            $usuario = User::create([
                'dni' => $dni,
                'apellido' => 'Prueba',
                'nombre' => $nombre,
                'email' => $email,
                'password' => Hash::make('password'),
                'sede_id' => $sedeId,
                'fecha_nacimiento' => $fechaNacimiento,
                'genero' => $genero,
                'activo' => $activo,
            ]);

            $usuario->forceFill(['email_verified_at' => now()])->save();
            $usuario->assignRole($rol);

            return $usuario;
        };

        // AdministradorSeeder ya crea al administrador.
        $profesor = $crearUsuario(
            '20000001',
            'Profesora',
            'profesor@nep30.test',
            'profesor',
            $central
        );

        $alumna = $crearUsuario(
            '30000001',
            'Alumna Uno',
            'alumno@nep30.test',
            'alumno',
            $central
        );

        $alumno2 = $crearUsuario(
            '30000002',
            'Alumno Dos',
            'alumno2@nep30.test',
            'alumno',
            $central
        );

        $crearUsuario(
            '40000001',
            'Auditor',
            'auditor@nep30.test',
            'auditor',
            $central
        );

        // Estas tres asignaciones son parte de los datos base que esperan los tests.
        $cpCorte = $this->crearAsignacion($cursoPelu, $corte, $profesor->id);
        $this->crearAsignacion($cursoPelu, $color, $profesor->id);
        $this->crearAsignacion($cursoInfo, $ofimatica, $profesor->id);

        // Colección anidada: cursoId => materiaId => IDs de clases.
        $clasesDemo = [];

        if (app()->environment(['local', 'demo'])) {
            // Las asignaciones adicionales y la población ampliada son solo para
            // la PC/VPS de demostración. En testing el profesor conserva 3 materias.
            $this->crearAsignacion($cursoInfo, $gestion, $profesor->id);

            $cpLengua = $this->crearAsignacion(
                $cursoAlfabetizacion,
                $lengua,
                $profesor->id
            );

            $cpMatematica = $this->crearAsignacion(
                $cursoAlfabetizacion,
                $matematica,
                $profesor->id
            );

            $this->crearProfesoresDemo(
                $crearUsuario,
                $central,
                $cursoPelu,
                $corte
            );

            $clasesDemo[$cursoInfo][$ofimatica] = $this->crearClasesDemo(
                $this->obtenerAsignacion($cursoInfo, $ofimatica, $profesor->id),
                '08:00'
            );

            $clasesDemo[$cursoInfo][$gestion] = $this->crearClasesDemo(
                $this->obtenerAsignacion($cursoInfo, $gestion, $profesor->id),
                '10:00'
            );

            $clasesDemo[$cursoAlfabetizacion][$lengua] = $this->crearClasesDemo(
                $cpLengua,
                '19:00'
            );

            $clasesDemo[$cursoAlfabetizacion][$matematica] = $this->crearClasesDemo(
                $cpMatematica,
                '21:00'
            );

            $this->crearAlumnosDemo(
                $crearUsuario,
                $central,
                $cursoInfo,
                $cursoAlfabetizacion,
                [$ofimatica, $gestion],
                [$lengua, $matematica],
                $clasesDemo,
                $admin->id
            );
        }

        $preinscribir = fn (User|array $persona, int $cursoId) =>
            DB::table('preinscripciones')->insertGetId([
                'curso_id' => $cursoId,
                'dni' => $persona instanceof User
                    ? $persona->dni
                    : $persona['dni'],
                'apellido' => 'Prueba',
                'nombre' => $persona instanceof User
                    ? $persona->nombre
                    : $persona['nombre'],
                'fecha_nacimiento' => '1995-08-20',
                'genero' => null,
                'email' => $persona instanceof User
                    ? $persona->email
                    : $persona['email'],
                'telefono' => '3704 111111',
                'nivel_educativo' => 'secundaria_incompleta',
                'acepta_privacidad' => true,
                ...$ts,
            ]);

        // Preinscripción aprobada y alta para los dos alumnos base.
        foreach ([$alumna, $alumno2] as $alumno) {
            $preinscripcion = $preinscribir($alumno, $cursoPelu);

            DB::table('preinscripciones')
                ->where('id', $preinscripcion)
                ->update([
                    'estado' => 'aprobada',
                    'revisado_por' => $admin->id,
                    'revisado_en' => $ahora,
                ]);

            $inscripcionId = DB::table('inscripciones')->insertGetId([
                'alumno_id' => $alumno->id,
                'curso_id' => $cursoPelu,
                'preinscripcion_id' => $preinscripcion,
                'fecha_inscripcion' => '2026-03-02',
                ...$ts,
            ]);

            foreach ([$corte, $color] as $materiaId) {
                DB::table('inscripcion_materias')->insert([
                    'inscripcion_id' => $inscripcionId,
                    'materia_id' => $materiaId,
                    ...$ts,
                ]);
            }
        }

        // Peluquería queda completa y el trigger pone estas solicitudes en espera.
        $preinscribir([
            'dni' => '30000003',
            'nombre' => 'Aspirante Uno',
            'email' => 'aspirante1@nep30.test',
        ], $cursoPelu);

        $preinscribir([
            'dni' => '30000004',
            'nombre' => 'Aspirante Dos',
            'email' => 'aspirante2@nep30.test',
        ], $cursoPelu);

        // Una solicitud pendiente para revisar desde el panel.
        $preinscribir([
            'dni' => '30000005',
            'nombre' => 'Aspirante Tres',
            'email' => 'aspirante3@nep30.test',
        ], $cursoInfo);

        if (app()->environment(['local', 'demo'])) {
            $rechazada = $preinscribir([
                'dni' => '30000006',
                'nombre' => 'Aspirante Cuatro',
                'email' => 'aspirante4@nep30.test',
            ], $cursoAlfabetizacion);

            DB::table('preinscripciones')
                ->where('id', $rechazada)
                ->update([
                    'estado' => 'rechazada',
                    'observacion' => 'Documentación incompleta (dato de prueba).',
                    'revisado_por' => $admin->id,
                    'revisado_en' => $ahora,
                ]);
        }

        // Datos de campus base.
        $inscAlumna = DB::table('inscripciones')
            ->where('alumno_id', $alumna->id)
            ->value('id');

        $inscAlumno2 = DB::table('inscripciones')
            ->where('alumno_id', $alumno2->id)
            ->value('id');

        $clasePelu = DB::table('clases')->insertGetId([
            'curso_profesor_id' => $cpCorte,
            'fecha' => '2026-03-09',
            'hora_inicio' => '14:00',
            'hora_fin' => '18:00',
            'tema' => 'Herramientas y técnicas básicas de corte',
            ...$ts,
        ]);

        DB::table('asistencias')->insert([
            [
                'clase_id' => $clasePelu,
                'inscripcion_id' => $inscAlumna,
                'estado' => 'presente',
                ...$ts,
            ],
            [
                'clase_id' => $clasePelu,
                'inscripcion_id' => $inscAlumno2,
                'estado' => 'justificado',
                ...$ts,
            ],
        ]);

        $imAlumna = DB::table('inscripcion_materias')
            ->where([
                'inscripcion_id' => $inscAlumna,
                'materia_id' => $corte,
            ])
            ->value('id');

        DB::table('evaluaciones')->insert([
            'inscripcion_materia_id' => $imAlumna,
            'tipo' => 'parcial',
            'nota' => 8,
            'fecha' => '2026-04-20',
            'cargada_por' => $profesor->id,
            ...$ts,
        ]);

        DB::table('tareas')->insert([
            'curso_profesor_id' => $cpCorte,
            'titulo' => 'Trabajo práctico 1: tipos de corte',
            'consigna' => 'Describir tres tipos de corte con fotos o dibujos.',
            'fecha_entrega' => '2026-12-01 23:59:00',
            ...$ts,
        ]);

        DB::table('avisos')->insert([
            'curso_id' => $cursoPelu,
            'creado_por' => $profesor->id,
            'titulo' => 'Materiales para la próxima clase',
            'mensaje' => 'Traer peine, tijera y capa.',
            ...$ts,
        ]);

        DB::table('eventos')->insert([
            'titulo' => 'Inicio de clases 2026',
            'tipo' => 'institucional',
            'fecha_inicio' => '2026-03-02 08:00:00',
            'publico' => true,
            'creado_por' => $admin->id,
            ...$ts,
        ]);

        DB::table('noticias')->insert([
            'titulo' => 'Abrió la preinscripción 2026',
            'slug' => 'abrio-la-preinscripcion-2026',
            'resumen' => 'Ya podés preinscribirte en línea a los cursos de Formación Profesional.',
            'cuerpo' => 'Noticia de prueba para el sitio público.',
            'estado' => 'publicada',
            'publicada_en' => $ahora,
            'autor_id' => $admin->id,
            ...$ts,
        ]);
    }

    private function crearProfesoresDemo(
        callable $crearUsuario,
        int $central,
        int $cursoPelu,
        int $corte
    ): void {
        for ($i = 2; $i <= 8; $i++) {
            $numero = str_pad((string) $i, 2, '0', STR_PAD_LEFT);

            $profesor = $crearUsuario(
                (string) (20000000 + $i),
                "Profesor Demo {$i}",
                "profesor{$numero}@nep30.test",
                'profesor',
                $central
            );

            $this->crearAsignacion($cursoPelu, $corte, $profesor->id);
        }
    }

    private function crearAlumnosDemo(
        callable $crearUsuario,
        int $central,
        int $cursoInfo,
        int $cursoAlfabetizacion,
        array $materiasInfo,
        array $materiasAlfabetizacion,
        array $clasesDemo,
        int $adminId
    ): void {
        for ($i = 3; $i <= 90; $i++) {
            $numero = str_pad((string) $i, 2, '0', STR_PAD_LEFT);

            // 30 mujeres, 30 varones y 30 agrupados como «Sin dato»,
            // contando los dos alumnos base, cuyo género queda NULL.
            $genero = match (true) {
                $i <= 32 => 'mujer',
                $i <= 62 => 'varon',
                default => 'no_informa',
            };

            $alumno = $crearUsuario(
                (string) (30000100 + $i),
                ($i % 2 === 0 ? 'Alumna' : 'Alumno')." Demo {$i}",
                "alumno{$numero}@nep30.test",
                'alumno',
                $central,
                '2000-05-10',
                $genero,
                $i % 10 !== 0
            );

            $tipo = match (true) {
                $i <= 40 => 'cursando',
                $i <= 62 => 'aprobado',
                $i <= 72 => 'desaprobado',
                $i <= 80 => 'abandono',
                default => 'baja',
            };

            $esInfo = $i % 2 === 0;
            $cursoId = $esInfo ? $cursoInfo : $cursoAlfabetizacion;
            $materias = $esInfo
                ? $materiasInfo
                : $materiasAlfabetizacion;

            $inscripcionId = DB::table('inscripciones')->insertGetId([
                'alumno_id' => $alumno->id,
                'curso_id' => $cursoId,
                'fecha_inscripcion' => '2026-03-02',
                'estado' => $tipo === 'baja' ? 'baja' : 'activa',
                'fecha_baja' => $tipo === 'baja' ? '2026-05-01' : null,
                'motivo_baja' => $tipo === 'baja'
                    ? 'Baja de prueba para demostración'
                    : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($materias as $indice => $materiaId) {
                $esMateriaDesaprobada =
                    $tipo === 'desaprobado' && $indice === 0;

                $estadoMateria = match (true) {
                    $tipo === 'aprobado' => 'acreditada',
                    $esMateriaDesaprobada => 'libre',
                    default => 'cursando',
                };

                DB::table('inscripcion_materias')->insert([
                    'inscripcion_id' => $inscripcionId,
                    'materia_id' => $materiaId,
                    'estado' => $estadoMateria,
                    'nota_final' => match (true) {
                        $tipo === 'aprobado' => 8,
                        $esMateriaDesaprobada => 4,
                        default => null,
                    },
                    'fecha_acreditacion' => $tipo === 'aprobado'
                        ? '2026-10-30'
                        : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $clases = $clasesDemo[$cursoId][$materiaId] ?? [];

                foreach ($clases as $indiceClase => $claseId) {
                    $estadoAsistencia = match ($tipo) {
                        'abandono' => 'ausente',
                        'aprobado' => 'presente',
                        default => match (($i + $indiceClase) % 5) {
                            0 => 'ausente',
                            1 => 'justificado',
                            2 => 'tarde',
                            default => 'presente',
                        },
                    };

                    DB::table('asistencias')->insert([
                        'clase_id' => $claseId,
                        'inscripcion_id' => $inscripcionId,
                        'estado' => $estadoAsistencia,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                if ($tipo === 'aprobado' || $esMateriaDesaprobada) {
                    $inscripcionMateriaId = DB::table('inscripcion_materias')
                        ->where('inscripcion_id', $inscripcionId)
                        ->where('materia_id', $materiaId)
                        ->value('id');

                    DB::table('evaluaciones')->insert([
                        'inscripcion_materia_id' => $inscripcionMateriaId,
                        'tipo' => 'parcial',
                        'nota' => $tipo === 'aprobado' ? 8 : 4,
                        'fecha' => '2026-04-20',
                        'cargada_por' => $adminId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    /**
     * Crea cinco clases de una materia.
     *
     * @return array<int, int>
     */
    private function crearClasesDemo(
        int $cursoProfesorId,
        string $horaInicio
    ): array {
        $clases = [];
        $horaFin = sprintf('%02d:00', ((int) substr($horaInicio, 0, 2)) + 4);

        for ($dia = 1; $dia <= 5; $dia++) {
            $clases[] = DB::table('clases')->insertGetId([
                'curso_profesor_id' => $cursoProfesorId,
                'fecha' => sprintf('2026-06-%02d', $dia),
                'hora_inicio' => $horaInicio,
                'hora_fin' => $horaFin,
                'tema' => "Clase de demostración {$dia}",
                'estado' => 'dictada',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $clases;
    }

    private function crearAsignacion(
        int $cursoId,
        int $materiaId,
        int $profesorId
    ): int {
        $existente = DB::table('curso_profesores')
            ->where([
                'curso_id' => $cursoId,
                'materia_id' => $materiaId,
                'profesor_id' => $profesorId,
            ])
            ->value('id');

        if ($existente) {
            return (int) $existente;
        }

        return DB::table('curso_profesores')->insertGetId([
            'curso_id' => $cursoId,
            'materia_id' => $materiaId,
            'profesor_id' => $profesorId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function obtenerAsignacion(
        int $cursoId,
        int $materiaId,
        int $profesorId
    ): int {
        return (int) DB::table('curso_profesores')
            ->where([
                'curso_id' => $cursoId,
                'materia_id' => $materiaId,
                'profesor_id' => $profesorId,
            ])
            ->value('id');
    }
}