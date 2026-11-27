<?php

namespace Tests\Feature;

use App\Http\Controllers\Customer\ConcursoController;
use Slim\Http\Environment;
use Slim\Http\Request;
use Slim\Http\Response;
use Tests\Support\ConUsuarioBorradoTestCase;

/**
 * Vistas del cliente (monitor, listado por tipo, detalle) con una licitación
 * creada por un usuario que después fue dado de baja.
 */
class MonitorConcursosDeUsuarioBorradoTest extends ConUsuarioBorradoTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // type_id 8 (supervisor): ve todas las licitaciones de su empresa
        $this->actingAs($this->activo, 'supervisor');
    }

    protected function request($method = 'GET', $uri = '/')
    {
        return Request::createFromEnvironment(Environment::mock([
            'REQUEST_METHOD' => $method,
            'REQUEST_URI' => $uri,
        ]));
    }

    /** @return array<int, array> todas las filas del monitor, de todas las listas */
    protected function filasDelMonitor(array $list)
    {
        $filas = [];
        foreach ($list as $nombre => $items) {
            if ($nombre === 'DEBUG' || !is_array($items)) {
                continue;
            }
            foreach ($items as $item) {
                $filas[] = $item;
            }
        }
        return $filas;
    }

    protected function filaDe(array $filas, $concursoId)
    {
        foreach ($filas as $fila) {
            if ((int) ($fila['Id'] ?? 0) === (int) $concursoId) {
                return $fila;
            }
        }
        return null;
    }

    public function test_monitor_muestra_la_licitacion_del_usuario_borrado()
    {
        $result = $this->controller(ConcursoController::class)->listDoFilter();

        $this->assertTrue($result['success'], (string) $result['message']);
        $fila = $this->filaDe($this->filasDelMonitor($result['list']), $this->concursoDelBorrado->id);

        $this->assertNotNull($fila, 'La licitación del usuario borrado no aparece en el monitor');
        $this->assertSame('Bruno Borrado', $fila['UsuarioSolicitante']);
        $this->assertSame('Empresa Cliente SA', $fila['Solicitante']);
        $this->assertNotNull($this->filaDe($this->filasDelMonitor($result['list']), $this->concursoDelActivo->id));
    }

    public function test_buscador_del_monitor_encuentra_por_nombre_del_usuario_borrado()
    {
        $result = $this->controller(ConcursoController::class)->listDoFilter((object) ['searchTerm' => 'Bruno']);

        $this->assertTrue($result['success'], (string) $result['message']);
        $filas = $this->filasDelMonitor($result['list']);
        $this->assertNotNull($this->filaDe($filas, $this->concursoDelBorrado->id));
        $this->assertNull($this->filaDe($filas, $this->concursoDelActivo->id));
    }

    public function test_buscador_del_monitor_tolera_una_licitacion_huerfana()
    {
        // Huérfana real: id_cliente apunta a un usuario que ya no existe en la tabla.
        $huerfana = $this->crearConcurso($this->activo, 'Huérfana');
        $huerfana->id_cliente = 999999;
        $huerfana->save();

        $result = $this->controller(ConcursoController::class)->listDoFilter((object) ['searchTerm' => 'Ana']);

        $this->assertTrue($result['success'], (string) $result['message']);
        $this->assertNotNull($this->filaDe($this->filasDelMonitor($result['list']), $this->concursoDelActivo->id));
    }

    public function test_listado_por_tipo_muestra_la_licitacion_y_creado_por()
    {
        $response = $this->controller(ConcursoController::class)->typeList(
            $this->request('GET', '/concursos/cliente/sobrecerrado'),
            new Response(),
            ['type' => 'sobrecerrado']
        );
        $json = $this->jsonOf($response);

        $this->assertTrue($json['success'], (string) $json['message']);
        $fila = $this->filaDe($json['data']['list'], $this->concursoDelBorrado->id);
        $this->assertNotNull($fila, 'La licitación del usuario borrado no aparece en el listado por tipo');
        $this->assertSame('Bruno Borrado', $fila['creadoPor']);
    }

    /** @dataProvider pasosDelDetalle */
    public function test_detalle_de_la_licitacion_del_usuario_borrado($step)
    {
        // detail() agrega una línea de depuración a public/password_debug.txt
        // (archivo versionado): se guarda y se restaura para no ensuciar el repo.
        $debugFile = __DIR__ . '/../../public/password_debug.txt';
        $debugContenido = file_exists($debugFile) ? file_get_contents($debugFile) : null;

        try {
            $response = $this->controller(ConcursoController::class)->detail(
                $this->request('GET', '/concursos/cliente/sobrecerrado/' . $this->concursoDelBorrado->id . '/' . $step),
                new Response(),
                ['id' => $this->concursoDelBorrado->id, 'type' => 'sobrecerrado', 'step' => $step]
            );
        } finally {
            if ($debugContenido === null) {
                @unlink($debugFile);
            } else {
                file_put_contents($debugFile, $debugContenido);
            }
        }
        $json = $this->jsonOf($response);

        $this->assertTrue($json['success'], (string) $json['message']);
        $this->assertSame((int) $this->concursoDelBorrado->id, (int) $json['data']['list']['IdConcurso']);
        $this->assertSame('Empresa Cliente SA', $json['data']['list']['Solicitante']);
        $this->assertSame('Bruno Borrado', $json['data']['list']['Administrador']);
    }

    public function pasosDelDetalle()
    {
        return [
            'convocatoria-oferentes' => ['convocatoria-oferentes'],
            'chat-muro-consultas' => ['chat-muro-consultas'],
        ];
    }
}
