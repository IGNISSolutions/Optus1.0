<?php

namespace Tests\Support;

use App\Models\Concurso;
use App\Models\CustomerCompany;
use App\Models\TipoOperacion;
use App\Models\User;
use App\Models\UserType;

/**
 * Escenario del incidente: una empresa con un usuario activo (Ana) y otro que
 * creó una licitación y después fue dado de baja (Bruno, soft delete).
 */
abstract class ConUsuarioBorradoTestCase extends TestCase
{
    /** @var CustomerCompany */
    protected $empresa;
    /** @var User */
    protected $activo;
    /** @var User */
    protected $borrado;
    /** @var Concurso */
    protected $concursoDelBorrado;
    /** @var Concurso */
    protected $concursoDelActivo;

    protected function setUp(): void
    {
        parent::setUp();

        UserType::create(['id' => 1, 'code' => 'customer', 'description' => 'Cliente']);
        UserType::create(['id' => 8, 'code' => 'supervisor', 'description' => 'Supervisor']);

        TipoOperacion::query()->insert(['id' => 1, 'nombre' => 'Compra']);

        $this->empresa = CustomerCompany::create([
            'business_name' => 'Empresa Cliente SA',
            'cuit' => '30712345678',
            'timeZone' => 'America/Argentina/Buenos_Aires',
            'country' => 'Argentina',
            'first_name' => 'Contacto',
            'last_name' => 'Empresa',
        ]);

        $this->activo = $this->crearUsuario('Ana', 'Activa', 'ana@cliente.test');
        $this->borrado = $this->crearUsuario('Bruno', 'Borrado', 'bruno@cliente.test');

        $this->concursoDelActivo = $this->crearConcurso($this->activo, 'Licitación de Ana');
        $this->concursoDelBorrado = $this->crearConcurso($this->borrado, 'Licitación de Bruno');

        // Baja lógica, igual que UserController::delete
        $this->borrado->delete();
    }

    protected function crearUsuario($nombre, $apellido, $email, $typeId = 8)
    {
        return User::create([
            'type_id' => $typeId,
            'status_id' => 1,
            'customer_company_id' => $this->empresa->id,
            'username' => strtolower($nombre),
            'password' => 'x',
            'first_name' => $nombre,
            'last_name' => $apellido,
            'email' => $email,
        ]);
    }

    protected function crearConcurso(User $creador, $nombre, array $extra = [])
    {
        return Concurso::create(array_merge([
            'id_cliente' => $creador->id,
            'nombre' => $nombre,
            'tipo_concurso' => 'sobrecerrado',
            'tipo_operacion' => 1,
            'adjudicado' => false,
            'fecha_alta' => '2026-11-01 10:00:00',
            'fecha_limite' => '2026-12-31 18:00:00',
            'fecha_limite_economicas' => '2026-12-31 18:00:00',
            'ficha_tecnica_fecha_limite' => '2026-12-20 18:00:00',
            'finalizacion_consultas' => '2026-12-15 18:00:00',
        ], $extra));
    }
}
