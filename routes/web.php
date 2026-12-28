<?php
use App\Http\Controllers\EstadisticasPdfController;
use App\Http\Controllers\Campus\HistorialPdfController;
use App\Http\Controllers\Campus\ArchivosDeTareasController;
use App\Http\Controllers\OfertaController;
use App\Http\Controllers\Profesor\MisMateriasController;
use App\Http\Controllers\SedesController;
use App\Http\Controllers\SedesMapaController;
use App\Http\Controllers\SitioController;
use App\Models\CursoProfesor;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// ---------- HU01 (#11): sitio público (sin iniciar sesión) ----------
Route::get('/', [SitioController::class, 'inicio'])->name('inicio');
Route::get('/historia', [SitioController::class, 'seccion'])->defaults('clave', 'historia')->name('historia');
Route::get('/contacto', [SitioController::class, 'seccion'])->defaults('clave', 'contacto')->name('contacto');
Route::get('/privacidad', [SitioController::class, 'seccion'])->defaults('clave', 'privacidad')->name('privacidad');
Route::get('/noticias', [SitioController::class, 'noticias'])->name('noticias.index');
Route::get('/noticias/{slug}', [SitioController::class, 'noticia'])->name('noticias.show');

// ---------- HU02 (#44): oferta educativa por sede y calendario académico (públicas) ----------
Route::get('/oferta', [OfertaController::class, 'index'])->name('oferta');
Route::get('/oferta/{curso}', [OfertaController::class, 'curso'])->whereNumber('curso')->name('oferta.curso');
Route::get('/calendario', [OfertaController::class, 'calendario'])->name('calendario');

// ---------- HU04 (#52): formulario de preinscripción (público). Lo guarda Preinscribir de #51. ----------
Route::get('/preinscripcion/{curso}', [OfertaController::class, 'preinscripcion'])->whereNumber('curso')
    ->middleware('throttle:30,1')->name('preinscripcion.crear'); // #53: máximo 30 por minuto por IP

// ---------- HU03 (#49): página del mapa de sedes (pública) ----------
Route::get('/sedes', SedesMapaController::class)->name('sedes.mapa');

// ---------- HU03 (#48): datos de sedes y sede más cercana (públicas, JSON para el mapa) ----------
// throttle:30,1 = como máximo 30 pedidos por minuto desde la misma IP
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/sedes/datos', [SedesController::class, 'datos'])->name('sedes.datos');
    Route::get('/sedes/cercanas', [SedesController::class, 'cercanas'])->name('sedes.cercanas');
    // HU03 (#50): localidades con sedes activas, alternativa cuando no se encuentra el domicilio
    Route::get('/sedes/localidades', [SedesController::class, 'localidades'])->name('sedes.localidades');
});

// HU05: inicio de sesión. El nombre "login" es adonde Laravel manda a los invitados.
Route::view('/login', 'auth.login')->middleware('guest')->name('login');

// Cierre de sesión: invalida la sesión y el token CSRF para que no se puedan reutilizar
Route::post('/logout', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect('/login');
})->middleware('auth')->name('logout');

// HU06 (#16): perfil propio, para los cuatro roles (solo con sesión iniciada)
Route::view('/perfil', 'perfil')->middleware('auth')->name('perfil');

// Paneles por rol: cada grupo exige sesión iniciada y el rol correspondiente.
// Las rutas nuevas de cada rol van dentro de su grupo (URL /<prefijo>/..., nombre <rol>.<ruta>).

Route::middleware(['auth', 'role:administrador'])->prefix('admin')->name('admin.')->group(function () {
    
    // HU07 (#9): rutas de sedes, cursos y planes van acá

    Route::get('/inicio', fn () => view('panel.inicio'))->name('inicio');
    Route::view('/cursos', 'admin.cursos')->name('cursos');
    Route::view('/planes', 'admin.planes')->name('planes');
    Route::view('/sedes', 'admin.sedes')->name('sedes');
    // #177: correcciones de notas, asistencias y clases (solo el administrador)
    Route::view('/correcciones', 'admin.correcciones')->name('correcciones');
    // #187: períodos lectivos (cada curso pertenece a uno)
    Route::view('/periodos', 'admin.periodos')->name('periodos');
    // HU08 (#14): gestión de profesores
    Route::view('/profesores', 'admin.profesores')->name('profesores.index');
    Route::get('/profesores/{profesor}/asignaciones', fn (User $profesor) => view('admin.profesores-asignaciones', ['profesor' => $profesor]))
        ->name('profesores.asignaciones');
    // HU09 (#87): revisión de preinscripciones y lista de espera
    Route::view('/preinscripciones', 'admin.preinscripciones')->name('preinscripciones');
    // HU09 (#88): alumnos inscriptos y baja con motivo
    Route::view('/alumnos', 'admin.alumnos')->name('alumnos');
    // HU10 (#75): noticias, contenidos del sitio y calendario académico
    Route::view('/noticias', 'admin.noticias')->name('noticias');
    Route::view('/contenidos', 'admin.contenidos')->name('contenidos');
    Route::view('/calendario', 'admin.calendario')->name('calendario');
    // HU17 (#126): historial académico en PDF de cualquier inscripción
    Route::get('/alumnos/{inscripcion}/historial', [HistorialPdfController::class, 'admin'])->name('alumnos.historial');
    // HU16 (#123): registro de auditoría
    Route::view('/auditoria', 'admin.auditoria')->name('auditoria');
    // #200: observaciones del Auditor, para responderlas
    Route::view('/observaciones', 'admin.observaciones')->name('observaciones');
    // #162: estadísticas de alumnos por plan en PDF (en pantalla están en el Inicio)
    Route::get('/estadisticas/pdf', EstadisticasPdfController::class)->name('estadisticas.pdf');
});

Route::middleware(['auth', 'role:profesor'])->prefix('profesor')->name('profesor.')->group(function () {
    Route::get('/inicio', fn () => view('panel.inicio'))->name('inicio');
    // HU08 (#54): las materias que tiene asignadas
    Route::get('/materias', MisMateriasController::class)->name('materias');
    // HU11 (#91): cargar y corregir notas de una de sus materias (el componente da 403 si no es suya)
    Route::get('/materias/{cursoProfesor}/notas', fn (CursoProfesor $cursoProfesor) => view('profesor.notas', ['cursoProfesor' => $cursoProfesor]))
        ->name('notas');
    // HU13 (#94): tomar y corregir asistencia de una de sus materias
    Route::get('/materias/{cursoProfesor}/asistencia', fn (CursoProfesor $cursoProfesor) => view('profesor.asistencia', ['cursoProfesor' => $cursoProfesor]))
        ->name('asistencia');
    // HU12 (#120): publicar tareas y revisar entregas
    Route::view('/tareas', 'profesor.tareas')->name('tareas');
    // Historias del rol Profesor: sus rutas van acá
});

Route::middleware(['auth', 'role:alumno'])->prefix('alumno')->name('alumno.')->group(function () {
    Route::get('/inicio', fn () => view('panel.inicio'))->name('inicio');
    // HU11 (#91): sus notas, solo las propias
    Route::view('/notas', 'alumno.notas')->name('notas');
    // HU13 (#94): su asistencia por materia
    Route::view('/asistencia', 'alumno.asistencia')->name('asistencia');
    // HU12 (#120): sus tareas y entregas
    Route::view('/tareas', 'alumno.tareas')->name('tareas');
    // HU17 (#126): su historial académico en PDF (solo de una inscripción propia)
    Route::get('/historial/{inscripcion}/pdf', [HistorialPdfController::class, 'alumno'])->name('historial.pdf');
    // HU17 (#127): su historial académico
    Route::view('/historial', 'alumno.historial')->name('historial');
    // Historias del rol Alumno: sus rutas van acá
});

// HU12 (#119, #203): ver y descargar los archivos de tareas y entregas. Las controla el controlador (profesor de la asignación o alumno del curso).
Route::middleware('auth')->prefix('campus')->group(function () {
    Route::get('/tareas/{tarea}/archivo', [ArchivosDeTareasController::class, 'consigna'])->name('tareas.archivo');
    Route::get('/tareas/{tarea}/ver', [ArchivosDeTareasController::class, 'verConsigna'])->name('tareas.ver');
    Route::get('/entregas/{entrega}/archivo', [ArchivosDeTareasController::class, 'entrega'])->name('entregas.archivo');
    Route::get('/entregas/{entrega}/ver', [ArchivosDeTareasController::class, 'verEntrega'])->name('entregas.ver');
});

Route::middleware(['auth', 'role:auditor'])->prefix('auditor')->name('auditor.')->group(function () {
    Route::get('/inicio', fn () => view('panel.inicio'))->name('inicio');
    // HU18 (#129): resumen por sede, de solo lectura (la pantalla es de #130)
    Route::view('/sedes', 'auditor.sedes')->name('sedes');
    // HU18 (#123, desde #129): el registro de auditoría, la misma pantalla de la HU16
    Route::view('/auditoria', 'auditor.auditoria')->name('auditoria');
    // #162: estadísticas de alumnos por plan en PDF (en pantalla están en el Inicio)
    Route::get('/estadisticas/pdf', EstadisticasPdfController::class)->name('estadisticas.pdf');
    // #178, #179 y #180: cursos, con sus alumnos, profesores, asistencia, notas y entregas (solo lectura)
    Route::get('/cursos', fn () => view('auditor.cursos', ['modo' => 'cursos']))->name('cursos');
    Route::get('/cursos/{curso}', fn (\App\Models\Curso $curso) => view('auditor.curso', ['curso' => $curso]))->name('cursos.ver');
    Route::get('/asistencia', fn () => view('auditor.cursos', ['modo' => 'asistencia']))->name('asistencia');
    // #200: sus observaciones y las respuestas (lo único que escribe el Auditor)
    Route::view('/observaciones', 'auditor.observaciones')->name('observaciones');
    // Historias del rol Auditor: sus rutas van acá
});

// HU06 (#15): recuperación y creación de contraseña (sin sesión)
Route::view('/olvide-mi-contrasena', 'auth.olvide-contrasena')->middleware('guest')->name('password.request');
Route::get('/restablecer/{token}', fn (string $token) => view('auth.restablecer-contrasena', ['token' => $token]))
    ->middleware('guest')->name('password.reset');
