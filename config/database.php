<?php

$manager = new MongoDB\Driver\Manager(
    "mongodb://localhost:27017"
);

$database = "siparkir_db";
function getNextId($collection) {
    global $manager, $database;

    $command = new MongoDB\Driver\Command([
        'findAndModify' => 'counters',
        'query' => ['_id' => $collection],
        'update' => [
            '$inc' => ['seq' => 1]
        ],
        'new' => true,
        'upsert' => true
    ]);

    $result = $manager->executeCommand(
        $database,
        $command
    )->toArray();

    return $result[0]->value->seq;
}