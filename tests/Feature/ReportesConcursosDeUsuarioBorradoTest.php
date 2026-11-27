<?php

namespace Tests\Feature;

use App\Http\Controllers\Reports\ReportsController;
use App\Models\Concurso;
use App\Models\OffererCompany;
use App\Models\Participante;
use App\Models\Producto;
use Slim\Http\Environment;
use Slim\Http\Request;
use Slim\Http\Response;
use Tests\Support\ConUsuarioBorradoTestCase;

/**
 * Reportes de la empresa (adjudicados) con una licitación de un usuario dado de baja.
 */
class ReportesConcursosDeUsuarioBorradoTest extends ConUsuarioBorradoTestCase
{
    /** @var Concurso */
    protected $adjudicadoDelBorrado;

    protected function setUp(): void
    {
        parent::setUp();

        $proveedor = OffererCompany::create(['business_name' => 'Proveedor SRL']);

        $this->adjudicadoDelBorrado = $this->crearConcurso($this->borrado, 'Adjudicada de Bruno', ['adjudicado' => true]);
        $producto = Producto::create([
            'id_concurso' => $this->adjudicadoDelBorrado->id,
            'nombre' => 'Tornillos',
            'targetcost' => 100,
            'eliminado' => 0,
        ]);
        Participante::create([
            'id_concurso' => $this->adjudicadoDelBorrado->id,
            'id_offerer' => $proveedor->id,
            'adjudicacion' => 1,
        ]);
        $this->adjudicadoDelBorrado->adjudicacion_items = json_encode([[
            'itemId' => $producto->id,
            'itemNombre' => 'Tornillos',
            'oferenteId' => $proveedor->id,
            'cotUnitaria' => 90,
            'cantidad' => 10,
            'unidad' => 'u',
            'fecha' => '2026-12-01',
        ]]);
        $this->adjudicadoDelBorrado->save();

        $this->actingAs($this->activo, 'supervisor');
    }

    protected function request()
    {
        return Request::createFromEnvironment(Environment::mock([
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/reportes',
        ]));
    }

    protected function filaDe(array $list, $concursoId)
    {
        foreach ($list as $fila) {
            if ((int) $fila['Id'] === (int) $concursoId) {
                return $fila;
            }
        }
        return null;
    }

    public function test_reporte_de_adjudicados_incluye_la_licitacion_del_usuario_borrado()
    {
        $json = $this->jsonOf($this->controller(ReportsController::class)->listAdj($this->request(), new Response()));

        $this->assertTrue($json['success'], (string) $json['message']);
        $fila = $this->filaDe($json['data']['list'], $this->adjudicadoDelBorrado->id);
        $this->assertNotNull($fila, 'La licitación adjudicada del usuario borrado no aparece en el reporte');
        $this->assertSame('Bruno Borrado', $fila['Detalles'][0]['userAdj']);
    }

    // filterAdj() no se cubre: usa array_key_exists() sobre un stdClass, que anda en
    // PHP 7.4 (producción) pero es TypeError en PHP 8, con el que corren estos tests.
}
