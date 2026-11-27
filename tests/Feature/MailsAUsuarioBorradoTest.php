<?php

namespace Tests\Feature;

use App\Http\Controllers\Adjudication\AdjudicationController;
use App\Http\Controllers\Chat\ChatController;
use App\Http\Controllers\Offerer\ConcursoController as OffererConcursoController;
use App\Models\Concurso;
use App\Models\OffererCompany;
use App\Models\Participante;
use App\Models\User;
use App\Models\UserType;
use App\Services\EmailService;
use Slim\Http\Environment;
use Slim\Http\Request;
use Slim\Http\Response;
use Tests\Support\ConUsuarioBorradoTestCase;

/**
 * Con cliente() incluyendo usuarios dados de baja, ningún mail tiene que
 * volver a llegarle al creador borrado (EmailService falso, ver tests/Support).
 */
class MailsAUsuarioBorradoTest extends ConUsuarioBorradoTestCase
{
    /** @var OffererCompany */
    protected $proveedor;
    /** @var User */
    protected $usuarioProveedor;

    protected function setUp(): void
    {
        parent::setUp();

        UserType::create(['id' => 6, 'code' => 'offerer', 'description' => 'Proveedor']);
        $this->proveedor = OffererCompany::create(['business_name' => 'Proveedor SRL']);
        $this->usuarioProveedor = User::create([
            'type_id' => 6, 'status_id' => 1, 'offerer_company_id' => $this->proveedor->id,
            'username' => 'prov', 'password' => 'x', 'first_name' => 'Pedro', 'last_name' => 'Proveedor',
            'email' => 'pedro@proveedor.test',
        ]);

        foreach ([$this->concursoDelBorrado, $this->concursoDelActivo] as $concurso) {
            Participante::create([
                'id_concurso' => $concurso->id,
                'id_offerer' => $this->proveedor->id,
                'adjudicacion' => 1,
                'etapa_actual' => 'economica-pendiente',
            ]);
        }
    }

    protected function post(array $body)
    {
        return Request::createFromEnvironment(Environment::mock([
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/test',
        ]))->withParsedBody($body);
    }

    protected function assertNingunMailAlBorrado()
    {
        $this->assertNotContains('bruno@cliente.test', EmailService::allRecipients(), 'Se le mandó un mail al usuario dado de baja');
    }

    // --- Muro de consultas: aviso al creador (ChatController::sendEmailsCustomers) ---

    protected function sendEmailsCustomers(Concurso $concurso)
    {
        $method = new \ReflectionMethod(ChatController::class, 'sendEmailsCustomers');
        $method->setAccessible(true);
        return $method->invoke($this->controller(ChatController::class), $concurso, $this->usuarioProveedor, new EmailService(), 'tecnica');
    }

    public function test_muro_de_consultas_no_avisa_al_creador_borrado()
    {
        $result = $this->sendEmailsCustomers(Concurso::find($this->concursoDelBorrado->id));

        $this->assertTrue($result['success'], 'Sin destinatarios no debe fallar (si falla se revierte la consulta del proveedor)');
        $this->assertSame([], EmailService::$sent);
    }

    public function test_muro_de_consultas_avisa_a_aprobadores_activos_pero_no_al_creador_borrado()
    {
        $concurso = Concurso::find($this->concursoDelBorrado->id);
        $concurso->usuario_califica_reputacion = (string) $this->activo->id;
        $concurso->save();

        $result = $this->sendEmailsCustomers($concurso);

        $this->assertTrue($result['success']);
        $this->assertSame(['ana@cliente.test'], EmailService::allRecipients());
    }

    public function test_muro_de_consultas_sigue_avisando_al_creador_activo()
    {
        $result = $this->sendEmailsCustomers(Concurso::find($this->concursoDelActivo->id));

        $this->assertTrue($result['success']);
        $this->assertSame(['ana@cliente.test'], EmailService::allRecipients());
    }

    // --- Proveedor acepta/rechaza la adjudicación (AdjudicationController) ---

    protected function rechazarAdjudicacion(Concurso $concurso)
    {
        $this->actingAs($this->usuarioProveedor, 'offerer');
        return $this->jsonOf($this->controller(AdjudicationController::class)->acceptOrDecline(
            $this->post(['Entity' => json_encode(['IdConcurso' => $concurso->id, 'Action' => 'decline'])]),
            new Response()
        ));
    }

    public function test_respuesta_de_adjudicacion_no_avisa_al_creador_borrado()
    {
        $json = $this->rechazarAdjudicacion($this->concursoDelBorrado);

        $this->assertTrue($json['success'], (string) $json['message']);
        $this->assertNingunMailAlBorrado();
        $this->assertSame([], EmailService::$sent);
    }

    public function test_respuesta_de_adjudicacion_sigue_avisando_al_creador_activo()
    {
        $json = $this->rechazarAdjudicacion($this->concursoDelActivo);

        $this->assertTrue($json['success'], (string) $json['message']);
        $this->assertSame(['ana@cliente.test'], EmailService::allRecipients());
    }

    // --- Proveedor declina participar (Offerer\ConcursoController::declination) ---

    protected function declinar(Concurso $concurso)
    {
        $this->actingAs($this->usuarioProveedor, 'offerer');
        return $this->jsonOf($this->controller(OffererConcursoController::class)->declination(
            $this->post(['Data' => json_encode(['IdConcurso' => $concurso->id, 'reason' => 'Sin stock'])]),
            new Response()
        ));
    }

    public function test_declinacion_no_avisa_al_creador_borrado_y_no_se_revierte()
    {
        $json = $this->declinar($this->concursoDelBorrado);

        $this->assertTrue($json['success'], (string) $json['message']);
        $this->assertSame([], EmailService::$sent);
        $participante = Participante::where('id_concurso', $this->concursoDelBorrado->id)->first();
        $this->assertSame('Sin stock', $participante->reasonDeclination);
    }

    public function test_declinacion_sigue_avisando_al_creador_activo()
    {
        $json = $this->declinar($this->concursoDelActivo);

        $this->assertTrue($json['success'], (string) $json['message']);
        $this->assertSame(['ana@cliente.test'], EmailService::allRecipients());
    }
}
