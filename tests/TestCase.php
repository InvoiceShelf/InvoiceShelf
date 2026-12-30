<?php

namespace Tests;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JMac\Testing\Traits\AdditionalAssertions;

abstract class TestCase extends BaseTestCase
{
    use AdditionalAssertions;

    protected function setUp(): void
    {
        parent::setUp();

        Factory::guessFactoryNamesUsing(function (string $modelName) {
            // We can also customise where our factories live too if we want:
            $namespace = 'Database\\Factories\\';

            // Here we are getting the model name from the class namespace
            $modelName = Str::afterLast($modelName, '\\');

            // Finally we'll build up the full class path where
            // Laravel will find our model factory
            return $namespace.$modelName.'Factory';
        });
    }

    /**
     * Factories and seeders count on the first row of a table being number 1.
     * The in-memory SQLite database starts over for every test; MariaDB and
     * PostgreSQL undo the rows of the last test but go on counting.
     */
    protected function setUpTraits()
    {
        if (RefreshDatabaseState::$migrated && ! DB::connection() instanceof SQLiteConnection) {
            $this->countFromOne();
        }

        return parent::setUpTraits();
    }

    private function countFromOne(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $counted = DB::select('SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() AND auto_increment > 1');

            // Goes back to the highest row there is, so this never collides.
            foreach ($counted as $table) {
                DB::statement('ALTER TABLE '.DB::getQueryGrammar()->wrapTable($table->name).' AUTO_INCREMENT = 1');
            }

            return;
        }

        $columns = DB::select("SELECT table_name, column_name FROM information_schema.columns WHERE table_schema = 'public' AND column_default LIKE 'nextval(%'");

        foreach ($columns as $column) {
            DB::statement("SELECT setval(pg_get_serial_sequence('\"{$column->table_name}\"', '{$column->column_name}'), COALESCE((SELECT MAX(\"{$column->column_name}\") FROM \"{$column->table_name}\"), 0) + 1, false)");
        }
    }
}
