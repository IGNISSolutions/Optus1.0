<?php

namespace Tests\Feature;

use App\Http\Controllers\Customer\ConcursoController;
use App\Models\Concurso;
use App\Models\Producto;
use Slim\Http\Environment;
use Slim\Http\Request;
use Slim\Http\Response;
use Tests\Support\ConUsuarioBorradoTestCase;

/**
 * Caso 6246: una licitación copiada de otra que estaba en 2.ª ronda heredaba
 * ronda_actual y la fecha de 2.ª ronda. Al editarla, storeBidding usaba esa
 * fecha vieja como fecha económica (ignorando FechaLimiteEconomicas) y la
 * validación respondía 422.
 */
class CopiaLicitacionRondasTest extends ConUsuarioBorradoTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->capsule->table('tipo_convocatoria')->insert(['id' => 1]);
        $this->capsule->table('monedas')->insert(['id' => 1]);
        $this->capsule->table('measurements')->insert(['id' => 1, 'name' => 'Unidad']);

        $this->actingAs($this->activo, 'customer');
    }

    /** Una licitación completa (lo que pide la validación) del usuario activo. */
    protected function licitacion(array $extra = [])
    {
        $concurso = $this->crearConcurso($this->activo, 'Licitación copiable', array_merge([
            'ronda_actual' => 1,
            'segunda_ronda_habilita' => 'no',
            'area_sol' => 'Compras',
            'tipo_convocatoria' => 1,
            'moneda' => 1,
            'tipo_licitacion' => 'compra',
            'finalizar_si_oferentes_completaron_economicas' => 'no',
            'ofertas_parciales_permitidas' => 'no',
            'aceptacion_terminos' => 'no',
            'ficha_tecnica_incluye' => 'no',
            'concurso_fiscalizado' => 'no',
        ], $extra));

        Producto::create([
            'id_concurso' => $concurso->id,
            'id_usuario' => $this->activo->id,
            'nombre' => 'Item',
            'cantidad' => 10,
            'oferta_minima' => 1,
            'unidad' => 1,
            'eliminado' => 0,
        ]);

        return $concurso;
    }

    /** Lo que el front recibe para crear (copia si viene id) o editar. */
    protected function formulario($action, Concurso $concurso)
    {
        $request = Request::createFromEnvironment(Environment::mock([
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => '/test',
        ]));
        $data = $this->jsonOf($this->controller(ConcursoController::class)->editOrCreate(
            $request,
            new Response(),
            ['action' => $action, 'type' => 'sobrecerrado', 'id' => $concurso->id]
        ));
        $this->assertTrue($data['success'], (string) $data['message']);

        return $data['data']['list'];
    }

    /** Guarda la edición como lo hace el front: el formulario vuelve como Entity. */
    protected function guardarEdicion(Concurso $concurso, array $entity)
    {
        $entity['concurso_fiscalizado'] = 'no';
        $entity['OferentesAInvitar'] = [99];

        $request = Request::createFromEnvironment(Environment::mock([
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/test',
        ]))->withParsedBody(['Entity' => json_encode($entity)]);

        return $this->jsonOf($this->controller(ConcursoController::class)->store(
            $request,
            new Response(),
            ['type' => 'sobrecerrado', 'id' => $concurso->id]
        ));
    }

    protected function fecha($value)
    {
        return $value ? $value->format('Y-m-d H:i:s') : null;
    }

    public function testLaCopiaSaleSinRondaActualNiFechasDeRonda()
    {
        $original = $this->licitacion([
            'ronda_actual' => 3,
            'segunda_ronda_habilita' => 'si',
            'segunda_ronda_fecha_limite' => '2025-10-03 15:31:00',
            'tercera_ronda_fecha_limite' => '2025-10-10 15:31:00',
        ]);

        $copia = $this->formulario('create', $original);

        $this->assertSame('Licitación copiable', $copia['Nombre'], 'la copia sí arrastra los datos comunes');
        $this->assertSame('no', $copia['ronda_actual']);
        $this->assertSame('', $copia['segunda_ronda_fecha']);
        $this->assertSame('', $copia['tercera_ronda_fecha_limite']);
        $this->assertSame('', $copia['cuarta_ronda_fecha_limite']);
        $this->assertSame('', $copia['quita_ronda_fecha_limite']);
    }

    public function testEdicionEnRonda1GuardaLaFechaEconomicaCargadaAunqueVengaUnaFechaDeRonda()
    {
        $concurso = $this->licitacion();

        $entity = $this->formulario('edit', $concurso);
        // Lo que mandaba el front de la 6246: fecha de 2.ª ronda heredada y ronda_actual tocado.
        $entity['segunda_ronda_fecha'] = '03-10-2025 15:31';
        $entity['ronda_actual'] = 2;
        $entity['FechaLimiteEconomicas'] = '30-12-2026 18:00';

        $data = $this->guardarEdicion($concurso, $entity);

        $this->assertTrue($data['success'], (string) $data['message']);
        $concurso = Concurso::find($concurso->id);
        $this->assertSame('2026-12-30 18:00:00', $this->fecha($concurso->fecha_limite_economicas));
        $this->assertNull($concurso->segunda_ronda_fecha_limite, 'no se guarda la fecha de una ronda no alcanzada');
        $this->assertSame(1, (int) $concurso->ronda_actual);
    }

    public function testCaso6246LaEdicionYaNoDa422()
    {
        // Estado de la 6246 en producción: ronda 1 con la fecha de 2.ª ronda de la 779.
        $concurso = $this->licitacion([
            'segunda_ronda_fecha_limite' => '2025-10-03 15:31:00',
        ]);

        $entity = $this->formulario('edit', $concurso);
        $this->assertSame('03-10-2025 15:31', $entity['segunda_ronda_fecha'], 'el formulario trae la fecha heredada');
        $entity['FechaLimiteEconomicas'] = '29-12-2026 18:00';

        $data = $this->guardarEdicion($concurso, $entity);

        $this->assertTrue($data['success'], (string) $data['message']);
        $this->assertSame('2026-12-29 18:00:00', $this->fecha(Concurso::find($concurso->id)->fecha_limite_economicas));
    }

    public function testLicitacionEnRonda2SigueUsandoSuFechaDeSegundaRonda()
    {
        $concurso = $this->licitacion([
            'ronda_actual' => 2,
            'segunda_ronda_habilita' => 'si',
            'segunda_ronda_fecha_limite' => '2026-12-28 18:00:00',
            'fecha_limite_economicas' => '2026-12-28 18:00:00',
        ]);

        $entity = $this->formulario('edit', $concurso);
        $this->assertSame(2, (int) $entity['ronda_actual']);
        $entity['segunda_ronda_fecha'] = '29-12-2026 18:00';
        // Aunque FechaLimiteEconomicas venga con otro valor, manda la fecha de la ronda alcanzada.
        $entity['FechaLimiteEconomicas'] = '20-12-2026 18:00';

        $data = $this->guardarEdicion($concurso, $entity);

        $this->assertTrue($data['success'], (string) $data['message']);
        $concurso = Concurso::find($concurso->id);
        $this->assertSame('2026-12-29 18:00:00', $this->fecha($concurso->fecha_limite_economicas));
        $this->assertSame('2026-12-29 18:00:00', $this->fecha($concurso->segunda_ronda_fecha_limite));
    }

    public function testNuevaRondaYDespuesEdicionMantienenLaFechaDeLaNuevaRonda()
    {
        $concurso = $this->licitacion();

        $request = Request::createFromEnvironment(Environment::mock([
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/test',
        ]))->withParsedBody(['Data' => json_encode([
            'ConcursoId' => $concurso->id,
            'NewRoundDate' => '28-12-2026 18:00',
            'NuevaFechaCierreMuroConsulta' => null,
            'CommentNewRound' => 'Mejoren precios',
        ])]);
        $data = $this->jsonOf($this->controller(ConcursoController::class)->sendSecondRound($request, new Response()));
        $this->assertTrue($data['success'], (string) $data['message']);

        $concurso = Concurso::find($concurso->id);
        $this->assertSame(2, (int) $concurso->ronda_actual);
        $this->assertSame('2026-12-28 18:00:00', $this->fecha($concurso->fecha_limite_economicas));
        $this->assertSame('2026-12-28 18:00:00', $this->fecha($concurso->segunda_ronda_fecha_limite));

        // Editar sin tocar nada conserva la fecha de la 2.ª ronda como fecha económica.
        $entity = $this->formulario('edit', $concurso);
        $this->assertSame('28-12-2026 18:00', $entity['segunda_ronda_fecha']);
        $data = $this->guardarEdicion($concurso, $entity);

        $this->assertTrue($data['success'], (string) $data['message']);
        $concurso = Concurso::find($concurso->id);
        $this->assertSame('2026-12-28 18:00:00', $this->fecha($concurso->fecha_limite_economicas));
        $this->assertSame('2026-12-28 18:00:00', $this->fecha($concurso->segunda_ronda_fecha_limite));
    }

    public function testLicitacionEnRonda2NoGuardaFechasDeRondasPosteriores()
    {
        $concurso = $this->licitacion([
            'ronda_actual' => 2,
            'segunda_ronda_habilita' => 'si',
            'segunda_ronda_fecha_limite' => '2026-12-28 18:00:00',
            'fecha_limite_economicas' => '2026-12-28 18:00:00',
        ]);

        $entity = $this->formulario('edit', $concurso);
        $entity['tercera_ronda_fecha_limite'] = '30-12-2026 18:00';

        $data = $this->guardarEdicion($concurso, $entity);

        $this->assertTrue($data['success'], (string) $data['message']);
        $concurso = Concurso::find($concurso->id);
        $this->assertSame('2026-12-28 18:00:00', $this->fecha($concurso->fecha_limite_economicas));
        $this->assertNull($concurso->tercera_ronda_fecha_limite);
    }
}
