<?php

namespace Tests\Feature;

use App\Http\Controllers\Offerer\ConcursoController as OffererConcursoController;
use App\Http\Controllers\Proposal\EconomicProposalController;
use App\Http\Controllers\Proposal\TechnicalProposalController;
use App\Models\Concurso;
use App\Models\OffererCompany;
use App\Models\Participante;
use App\Models\Producto;
use App\Models\ProposalStatus;
use App\Models\ProposalType;
use App\Models\User;
use App\Models\UserType;
use App\Services\EmailService;
use Slim\Http\Environment;
use Slim\Http\Request;
use Slim\Http\Response;
use Tests\Support\ConUsuarioBorradoTestCase;

/**
 * Envío de propuestas técnica/económica y declinación del proveedor:
 * a quién se avisa y qué pasa si el mail falla.
 */
class PropuestasYDeclinacionMailsTest extends ConUsuarioBorradoTestCase
{
    /** @var User */
    protected $usuarioProveedor;

    protected function setUp(): void
    {
        parent::setUp();

        UserType::create(['id' => 6, 'code' => 'offerer', 'description' => 'Proveedor']);
        ProposalType::query()->insert([
            ['id' => 1, 'code' => ProposalType::CODES['technical']],
            ['id' => 2, 'code' => ProposalType::CODES['economic']],
        ]);
        ProposalStatus::query()->insert(['id' => 1, 'code' => ProposalStatus::CODES['pending']]);

        $proveedor = OffererCompany::create(['business_name' => 'Proveedor SRL']);
        $this->usuarioProveedor = User::create([
            'type_id' => 6, 'status_id' => 1, 'offerer_company_id' => $proveedor->id,
            'username' => 'prov', 'password' => 'x', 'first_name' => 'Pedro', 'last_name' => 'Proveedor',
            'email' => 'pedro@proveedor.test',
        ]);

        foreach ([$this->concursoDelBorrado, $this->concursoDelActivo] as $concurso) {
            Participante::create([
                'id_concurso' => $concurso->id,
                'id_offerer' => $proveedor->id,
                'etapa_actual' => 'tecnica-pendiente',
                'ronda_tecnica' => 1,
            ]);
        }

        $this->actingAs($this->usuarioProveedor, 'offerer');
    }

    protected function post(array $body)
    {
        return Request::createFromEnvironment(Environment::mock([
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/test',
        ]))->withParsedBody($body);
    }

    protected function participante(Concurso $concurso)
    {
        return Participante::where('id_concurso', $concurso->id)->first();
    }

    // --- Propuesta técnica ---

    protected function enviarTecnica(Concurso $concurso)
    {
        return $this->jsonOf($this->controller(TechnicalProposalController::class)->send(
            $this->post([
                'ConcursoId' => json_encode($concurso->id),
                'Entity' => json_encode([
                    'comentario' => 'Propuesta técnica',
                    'documents' => [['action' => 'upload', 'type_id' => 1, 'filename' => 'tecnica.pdf']],
                ]),
            ]),
            new Response()
        ));
    }

    public function test_tecnica_de_creador_borrado_no_le_avisa_y_se_guarda()
    {
        $json = $this->enviarTecnica($this->concursoDelBorrado);

        $this->assertTrue($json['success'], (string) $json['message']);
        $this->assertNotContains('bruno@cliente.test', EmailService::allRecipients());
        $this->assertSame(['pedro@proveedor.test'], EmailService::allRecipients(), 'Solo la confirmación al proveedor');
        $this->assertSame('tecnica-presentada', $this->participante($this->concursoDelBorrado)->etapa_actual);
    }

    public function test_tecnica_avisa_a_evaluadores_activos_y_saltea_evaluadores_borrados()
    {
        $concurso = Concurso::find($this->concursoDelBorrado->id);
        $concurso->ficha_tecnica_usuario_evalua = $this->activo->id . ',' . $this->borrado->id . ',999999';
        $concurso->save();

        $json = $this->enviarTecnica($concurso);

        $this->assertTrue($json['success'], (string) $json['message']);
        $this->assertSame(['ana@cliente.test', 'pedro@proveedor.test'], EmailService::allRecipients());
    }

    public function test_tecnica_de_creador_activo_le_avisa()
    {
        $json = $this->enviarTecnica($this->concursoDelActivo);

        $this->assertTrue($json['success'], (string) $json['message']);
        $this->assertSame(['ana@cliente.test', 'pedro@proveedor.test'], EmailService::allRecipients());
    }

    public function test_tecnica_si_falla_el_mail_la_propuesta_queda_enviada()
    {
        // Comportamiento actual (a propósito): el mail fallido no revierte la
        // propuesta técnica. Ver TODO en TechnicalProposalController::send.
        EmailService::$failFor = ['ana@cliente.test'];

        $json = $this->enviarTecnica($this->concursoDelActivo);

        $this->assertTrue($json['success']);
        $this->assertSame('tecnica-presentada', $this->participante($this->concursoDelActivo)->etapa_actual);
        $this->assertNotNull(
            \App\Models\Proposal::where('participante_id', $this->participante($this->concursoDelActivo)->id)->first(),
            'La propuesta técnica tiene que quedar guardada'
        );
    }

    // --- Propuesta económica ---

    protected function enviarEconomica(Concurso $concurso)
    {
        $producto = Producto::create([
            'id_concurso' => $concurso->id, 'nombre' => 'Tornillos',
            'cantidad' => 10, 'oferta_minima' => 10, 'eliminado' => 0,
        ]);

        return $this->jsonOf($this->controller(EconomicProposalController::class)->send(
            $this->post([
                'Data' => json_encode([
                    'IdConcurso' => $concurso->id,
                    'IsSobrecerrado' => true,
                    'IsGo' => false,
                    'EconomicProposal' => [
                        'comment' => 'Propuesta económica',
                        'PlazoPago' => '30',
                        'values' => [[
                            'product_id' => $producto->id, 'cotizacion' => 90, 'cantidad' => 10,
                            'fecha' => 30, 'measurement_name' => 'u',
                        ]],
                        'documents' => [['action' => 'upload', 'type_id' => 1, 'filename' => 'economica.pdf']],
                    ],
                ]),
            ]),
            new Response()
        ));
    }

    public function test_economica_de_creador_borrado_no_le_avisa_y_se_guarda()
    {
        $json = $this->enviarEconomica($this->concursoDelBorrado);

        $this->assertTrue($json['success'], (string) $json['message']);
        $this->assertSame(['pedro@proveedor.test'], EmailService::allRecipients(), 'Solo la confirmación al proveedor');
        $this->assertSame('economica-presentada', $this->participante($this->concursoDelBorrado)->etapa_actual);
    }

    public function test_economica_de_creador_activo_le_avisa()
    {
        $json = $this->enviarEconomica($this->concursoDelActivo);

        $this->assertTrue($json['success'], (string) $json['message']);
        $this->assertSame(['ana@cliente.test', 'pedro@proveedor.test'], EmailService::allRecipients());
    }

    // --- Declinación: con creador activo, un fallo de mail sigue revirtiendo ---

    public function test_declinacion_con_creador_activo_y_mail_fallido_se_revierte()
    {
        EmailService::$failFor = ['ana@cliente.test'];

        $json = $this->jsonOf($this->controller(OffererConcursoController::class)->declination(
            $this->post(['Data' => json_encode(['IdConcurso' => $this->concursoDelActivo->id, 'reason' => 'Sin stock'])]),
            new Response()
        ));

        $this->assertFalse($json['success']);
        $this->assertNull($this->participante($this->concursoDelActivo)->reasonDeclination);
    }
}
