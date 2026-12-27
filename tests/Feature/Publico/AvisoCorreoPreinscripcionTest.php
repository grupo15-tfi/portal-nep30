<?php

namespace Tests\Feature\Publico;

use App\Events\PreinscripcionRecibida;
use App\Livewire\Admin\Preinscripciones\Index as AdminPreinscripciones;
use App\Livewire\Publico\Preinscripcion;
use App\Models\Preinscripcion as Solicitud;
use App\Models\User;
use App\Support\Correo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * #189: las pantallas no prometen un correo que puede no salir.
 * Con MAIL_MAILER «log» o «array» el envío está desactivado: no se menciona ningún envío.
 * Con el envío activo el texto es condicional («te vamos a enviar una copia»).
 * El código de seguimiento se ve siempre, en la preinscripción pendiente y en la lista de espera.
 */
class AvisoCorreoPreinscripcionTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([PreinscripcionRecibida::class]);
    }

    private function confirmacion(string $mailer, string $plan)
    {
        config(['mail.default' => $mailer]);
        $curso = DB::table('v_oferta_publica')->where('plan', 'like', "%{$plan}%")->first();

        $componente = Livewire::test(Preinscripcion::class, ['curso' => $curso]);
        foreach ([
            'apellido' => 'Gómez', 'nombre' => 'María Laura', 'dni' => '40.123.456',
            'fecha_nacimiento' => '2000-04-15', 'telefono' => '370 4123456', 'email' => 'maria.gomez@gmail.com',
            'acepta_privacidad' => true,
        ] as $campo => $valor) {
            $componente->set($campo, $valor);
        }

        return $componente->call('enviar')->assertHasNoErrors();
    }

    public static function resultados(): array
    {
        return ['pendiente' => ['Informática', 'Recibimos tu preinscripción'], 'lista de espera' => ['Peluquería', 'Quedaste en la lista de espera']];
    }

    public function test_el_correo_esta_activo_salvo_con_log_o_array(): void
    {
        foreach (['log' => false, 'array' => false, 'smtp' => true, 'resend' => true] as $mailer => $activo) {
            config(['mail.default' => $mailer]);
            $this->assertSame($activo, Correo::activo(), "mailer {$mailer}");
        }
    }

    #[DataProvider('resultados')]
    public function test_con_el_correo_desactivado_muestra_el_codigo_y_no_menciona_ningun_envio(string $plan, string $titulo): void
    {
        $this->confirmacion('log', $plan)
            ->assertSee($titulo)
            ->assertSee('Tu código de seguimiento')
            ->assertSee('PRE-'.now()->year.'-')
            ->assertSee('Guardalo')
            ->assertDontSee('m***@gmail.com')
            ->assertDontSee('Te vamos a enviar')
            ->assertDontSee('te lo mandamos')
            ->assertDontSee('te avisa por correo');
    }

    #[DataProvider('resultados')]
    public function test_con_el_correo_activo_el_texto_es_condicional(string $plan, string $titulo): void
    {
        $this->confirmacion('smtp', $plan)
            ->assertSee($titulo)
            ->assertSee('Tu código de seguimiento')
            ->assertSee('PRE-'.now()->year.'-')
            ->assertSee('Te vamos a enviar una copia a m***@gmail.com')
            ->assertSee('revisá la carpeta de correo no deseado o comunicate con la sede')
            ->assertDontSee('te lo mandamos')
            ->assertDontSee('maria.gomez@gmail.com');
    }

    public function test_la_pendiente_dice_que_la_secretaria_se_comunica_por_telefono_o_correo(): void
    {
        $this->confirmacion('log', 'Informática')
            ->assertSee('se va a comunicar con vos por teléfono o por correo');
    }

    public function test_el_inicio_y_el_formulario_no_prometen_un_correo(): void
    {
        $curso = DB::table('v_oferta_publica')->first();

        $this->get(route('inicio'))->assertOk()->assertDontSee('Te confirmamos por correo');
        $this->get(route('preinscripcion.crear', $curso->curso_id))->assertOk()
            ->assertDontSee('te confirmamos por correo')
            ->assertSee('te damos un código de seguimiento');
    }

    public function test_en_el_admin_aprobar_rechazar_y_dar_de_alta_no_dicen_que_se_envio_un_correo_si_esta_desactivado(): void
    {
        Notification::fake();
        config(['mail.default' => 'log']);
        $admin = User::factory()->conRol('administrador')->create();
        $p = Solicitud::where('dni', '30000005')->firstOrFail();

        Livewire::actingAs($admin)->test(AdminPreinscripciones::class)
            ->assertDontSee('Se le envía un correo')
            ->call('aprobar', $p->id)->assertHasNoErrors()
            ->assertSee(AdminPreinscripciones::CORREO_DESACTIVADO)
            ->assertDontSee('Se le envió');
    }

    public function test_en_el_admin_con_el_correo_activo_se_avisa_que_se_envia(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp']);
        $admin = User::factory()->conRol('administrador')->create();
        $p = Solicitud::where('dni', '30000005')->firstOrFail();

        Livewire::actingAs($admin)->test(AdminPreinscripciones::class)
            ->assertSeeHtml('Se le envía un correo.')
            ->call('aprobar', $p->id)->assertHasNoErrors()
            ->assertSee('Se le envía un aviso por correo.')
            ->assertDontSee(AdminPreinscripciones::CORREO_DESACTIVADO);

        // El rechazo y el alta usan el mismo texto condicional (sobreElCorreo)
        $this->assertSame('Se le envía el motivo por correo.', AdminPreinscripciones::sobreElCorreo('Se le envía el motivo por correo.'));
        config(['mail.default' => 'array']);
        $this->assertSame(AdminPreinscripciones::CORREO_DESACTIVADO, AdminPreinscripciones::sobreElCorreo('Se le envía el motivo por correo.'));
    }
}
