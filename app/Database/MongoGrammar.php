<?php

namespace App\Database;

use MongoDB\Laravel\Query\Grammar;
use stdClass;

// laravel-mongodb 5 renames a document's top-level _id to id in query results.
// The API responses and the app code (e.g. $row['_id']) expect _id, as in
// laravel-mongodb 3, so keep it as _id and let the parent prepare the rest.
class MongoGrammar extends Grammar
{
    public function prepareFieldsForResult(array|object $values, bool $root = true): array|object
    {
        if ($root && is_array($values) && array_key_exists('_id', $values)) {
            $id = $values['_id'];
            unset($values['_id']);

            return ['_id' => $id] + parent::prepareFieldsForResult($values, $root);
        }

        if ($root && $values instanceof stdClass && property_exists($values, '_id')) {
            $id = $values->_id;
            unset($values->_id);

            return (object) (['_id' => $id] + get_object_vars(parent::prepareFieldsForResult($values, $root)));
        }

        return parent::prepareFieldsForResult($values, $root);
    }
}
