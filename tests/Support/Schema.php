<?php

namespace Tests\Support;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Schema\Blueprint;

/**
 * Esquema mínimo en sqlite generado a partir de los modelos ($fillable, $dates,
 * timestamps y soft deletes). Las tablas legacy de producción (concursos, etc.)
 * no tienen migraciones en el repo, así que se reconstruyen sólo con lo que
 * los modelos declaran. Sqlite es de tipado dinámico: alcanza para los tests.
 */
class Schema
{
    /** Columnas extra que el código usa pero los modelos no declaran. */
    const EXTRA_COLUMNS = [
        'concursos_tipo_operaciones' => ['nombre'],
        'plantilla_precalificacion_tecnica' => ['nombre'],
        'plantilla_precalificacion_tecnica_concurso' => ['id_concurso'],
        // tablas pivote de belongsToMany (sin modelo propio)
        'offerers_customers' => ['customer_id', 'offerer_id'],
        'types_groups' => ['type_id', 'group_id'],
    ];

    /** @return string[] todas las clases de modelo de app/Models */
    public static function modelClasses()
    {
        $classes = [];
        foreach (glob(__DIR__ . '/../../app/Models/*.php') as $file) {
            $class = 'App\\Models\\' . basename($file, '.php');
            if ($class === 'App\\Models\\Model' || !class_exists($class)) {
                continue;
            }
            $reflection = new \ReflectionClass($class);
            if ($reflection->isAbstract() || !$reflection->isSubclassOf(\Illuminate\Database\Eloquent\Model::class)) {
                continue;
            }
            $classes[] = $class;
        }
        return $classes;
    }

    public static function create(Capsule $capsule)
    {
        // Une las columnas de todos los modelos que comparten tabla.
        $tables = [];
        foreach (self::modelClasses() as $class) {
            /** @var \Illuminate\Database\Eloquent\Model $model */
            $model = new $class;
            $table = $model->getTable();
            if (!isset($tables[$table])) {
                $tables[$table] = ['key' => $model->getKeyName(), 'columns' => [], 'dates' => []];
            }
            $tables[$table]['columns'] = array_merge($tables[$table]['columns'], $model->getFillable(), $model->getDates(), ['deleted_at']);
            $tables[$table]['dates'] = array_merge($tables[$table]['dates'], $model->getDates(), ['deleted_at']);
        }
        foreach (self::EXTRA_COLUMNS as $table => $columns) {
            if (!isset($tables[$table])) {
                $tables[$table] = ['key' => 'id', 'columns' => [], 'dates' => []];
            }
            $tables[$table]['columns'] = array_merge($tables[$table]['columns'], $columns);
        }

        $schema = $capsule->schema();
        foreach ($tables as $table => $def) {
            $columns = array_unique($def['columns']);
            $keyName = $def['key'];
            $dates = array_unique($def['dates']);

            $schema->create($table, function (Blueprint $t) use ($columns, $keyName, $dates) {
                $t->increments($keyName);
                foreach ($columns as $column) {
                    if ($column === $keyName) {
                        continue;
                    }
                    if (in_array($column, $dates, true)) {
                        $t->dateTime($column)->nullable();
                    } elseif ($column === 'id' || substr($column, 0, 3) === 'id_' || substr($column, -3) === '_id') {
                        $t->integer($column)->nullable();
                    } else {
                        $t->text($column)->nullable();
                    }
                }
            });
        }
    }
}
