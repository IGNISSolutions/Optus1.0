<?php

namespace Tests\Feature;

use App\Models\Concurso;
use App\Models\CustomerCompany;
use App\Models\User;
use Tests\Support\ConUsuarioBorradoTestCase;

/**
 * Incidente: al borrar (soft delete) un usuario, las licitaciones que creó
 * dejaban de verse para toda su empresa.
 */
class ConcursosDeUsuarioBorradoTest extends ConUsuarioBorradoTestCase
{
    public function test_la_relacion_de_la_empresa_incluye_licitaciones_de_usuarios_borrados()
    {
        $ids = $this->empresa->getAllConcursosByCompany()->pluck('concursos.id')->sort()->values()->all();

        $this->assertSame(
            [$this->concursoDelActivo->id, $this->concursoDelBorrado->id],
            array_map('intval', $ids)
        );
        $this->assertNotNull($this->empresa->getAllConcursosByCompany()->find($this->concursoDelBorrado->id));
    }

    public function test_la_relacion_no_trae_licitaciones_de_otra_empresa()
    {
        $otra = CustomerCompany::create(['business_name' => 'Otra SA', 'timeZone' => 'UTC']);
        $ajeno = User::create([
            'type_id' => 1, 'status_id' => 1, 'customer_company_id' => $otra->id,
            'username' => 'ajeno', 'password' => 'x', 'first_name' => 'Aje', 'last_name' => 'No',
            'email' => 'ajeno@otra.test',
        ]);
        $concursoAjeno = $this->crearConcurso($ajeno, 'Ajena');
        $ajeno->delete();

        $this->assertNull($this->empresa->getAllConcursosByCompany()->find($concursoAjeno->id));
    }

    public function test_cliente_devuelve_al_usuario_borrado()
    {
        $concurso = Concurso::find($this->concursoDelBorrado->id);

        $this->assertNotNull($concurso->cliente);
        $this->assertSame('Bruno Borrado', $concurso->cliente->full_name);
        $this->assertTrue($concurso->cliente->trashed());
    }

    public function test_cliente_notificable_es_null_para_usuario_borrado()
    {
        $delBorrado = Concurso::find($this->concursoDelBorrado->id);
        $delActivo = Concurso::find($this->concursoDelActivo->id);

        $this->assertNull($delBorrado->clienteNotificable());
        $this->assertSame([], $delBorrado->clienteEmailsNotificables());

        $this->assertSame($this->activo->id, $delActivo->clienteNotificable()->id);
        $this->assertSame(['ana@cliente.test'], $delActivo->clienteEmailsNotificables());
    }
}
