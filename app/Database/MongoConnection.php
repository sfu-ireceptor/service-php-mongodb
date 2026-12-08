<?php

namespace App\Database;

use MongoDB\Laravel\Connection;

// MongoDB connection that keeps _id in query results (see MongoGrammar)
class MongoConnection extends Connection
{
    protected function getDefaultQueryGrammar()
    {
        return new MongoGrammar($this);
    }
}
