<?php

namespace App\Models\Relations;

use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * HasManyThrough que no filtra los modelos intermedios dados de baja (soft delete).
 *
 * Equivale a `->withTrashedParents()` de Laravel 6+, que no existe en
 * illuminate/database 5.8: ahí HasManyThrough agrega siempre
 * `<intermedia>.deleted_at IS NULL` al hacer el join (performJoin y las
 * consultas de existencia), según throughParentSoftDeletes().
 *
 * Se usa para que las licitaciones de un usuario borrado sigan visibles
 * para su empresa (CustomerCompany -> users -> concursos).
 */
class HasManyThroughWithTrashedParents extends HasManyThrough
{
    public function throughParentSoftDeletes()
    {
        return false;
    }
}
