<?php

namespace Tests\Feature;

use App\Http\Controllers\Dashboard\DashboardController;
use App\Models\OffererCompany;
use App\Models\Participante;
use App\Models\User;
use Slim\Http\Environment;
use Slim\Http\Request;
use Slim\Http\Response;
use Tests\Support\ConUsuarioBorradoTestCase;

/**
 * Tablero de supervisores (type_id 8 y 5): DashboardController::getConcursoBaseQueryPorUsuario.
 */
class DashboardConcursosDeUsuarioBorradoTest extends ConUsuarioBorradoTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $proveedor = OffererCompany::create(['business_name' => 'Proveedor SRL']);
        foreach ([$this->concursoDelBorrado, $this->concursoDelActivo] as $concurso) {
            Participante::create([
                'id_concurso' => $concurso->id,
                'id_offerer' => $proveedor->id,
                'etapa_actual' => Participante::ETAPAS['invitacion-pendiente'],
            ]);
        }
    }

    protected function idsEnInvitaciones()
    {
        $response = $this->controller(DashboardController::class)->list(
            Request::createFromEnvironment(Environment::mock(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/dashboard'])),
            new Response()
        );
        $json = $this->jsonOf($response);
        $this->assertTrue($json['success'], (string) $json['message']);

        $ids = array_map(function ($fila) {
            return (int) $fila['id'];
        }, $json['data']['list']['Invitaciones']);
        sort($ids);
        return $ids;
    }

    /** @dataProvider tiposSupervisor */
    public function test_tablero_de_supervisor_incluye_licitaciones_de_usuarios_borrados($typeId)
    {
        $this->activo->type_id = $typeId;
        $this->activo->save();
        $this->actingAs($this->activo, 'supervisor');

        $this->assertSame(
            [(int) $this->concursoDelActivo->id, (int) $this->concursoDelBorrado->id],
            $this->idsEnInvitaciones()
        );
    }

    public function tiposSupervisor()
    {
        return ['supervisor (8)' => [8], 'type_id 5' => [5]];
    }

    public function test_tablero_de_supervisor_no_incluye_licitaciones_de_otra_empresa()
    {
        $otraEmpresa = \App\Models\CustomerCompany::create(['business_name' => 'Otra SA', 'timeZone' => 'UTC']);
        $ajeno = User::create([
            'type_id' => 8, 'status_id' => 1, 'customer_company_id' => $otraEmpresa->id,
            'username' => 'ajeno', 'password' => 'x', 'first_name' => 'Aje', 'last_name' => 'No',
            'email' => 'ajeno@otra.test',
        ]);
        $concursoAjeno = $this->crearConcurso($ajeno, 'Ajena');
        Participante::create([
            'id_concurso' => $concursoAjeno->id,
            'id_offerer' => 1,
            'etapa_actual' => Participante::ETAPAS['invitacion-pendiente'],
        ]);
        $ajeno->delete();

        $this->actingAs($this->activo, 'supervisor');

        $this->assertNotContains((int) $concursoAjeno->id, $this->idsEnInvitaciones());
    }
}
