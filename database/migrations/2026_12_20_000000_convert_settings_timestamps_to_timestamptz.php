<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Installations created before timestampsTz() hold created_at/updated_at as PostgreSQL
 * `timestamp without time zone`. A value of that type means nothing without knowing
 * the zone it was written in, so convert it to `timestamptz` once, explicitly.
 *
 * Releases before 1.3.2 had Eloquent format these columns from Carbon in the
 * application time zone and send them without an offset, so the stored wall clock is
 * in config('app.timezone'). That zone is named in the conversion instead of trusting
 * the session default, which may differ from it. Other drivers have no naive type to
 * fix and are left alone.
 */
return new class extends Migration
{
    private const COLUMNS = ['created_at', 'updated_at'];

    /**
     * Upper bound for waiting on the table lock and for the ALTER itself. A settings
     * table is small; failing fast beats queueing every reader behind the lock.
     */
    private const TIMEOUT = '5s';

    public function down(): void
    {
        // Intentionally empty: converting back would reintroduce a forbidden type. An
        // earlier release still runs on the converted columns, but writes them without
        // an offset, so its values land in the session zone (see the README).
    }

    public function up(): void
    {
        $connection = DB::connection($this->getConnection());

        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        $table = $this->tableName();
        $schema = Schema::connection($this->getConnection());

        if (! $schema->hasTable($table)) {
            return;
        }

        $naive = $this->naiveColumns($schema->getColumns($table));

        if ($naive === []) {
            return;
        }

        $zone = $this->writeTimeZone();

        $connection->transaction(function () use ($connection, $table, $naive, $zone): void {
            $connection->statement("SET LOCAL lock_timeout = '".self::TIMEOUT."'");
            $connection->statement("SET LOCAL statement_timeout = '".self::TIMEOUT."'");

            $this->convert($connection, $table, $naive, $zone);
        });
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function convert(Connection $connection, string $table, array $columns, string $zone): void
    {
        $grammar = $connection->getQueryGrammar();

        if ($zone === 'UTC') {
            // Written in UTC: with the session in UTC the cast keeps every instant, and
            // PostgreSQL 12+ changes the type without rewriting the table.
            $connection->statement("SET LOCAL TIME ZONE 'UTC'");

            $session = (array) $connection->selectOne("SELECT current_setting('TimeZone') AS zone");

            if (($session['zone'] ?? null) !== 'UTC') {
                throw new RuntimeException('Could not switch the session to UTC; settings timestamps were not converted.');
            }

            $clauses = array_map(
                fn (string $column): string => 'ALTER COLUMN '.$grammar->wrap($column).' TYPE timestamptz',
                $columns
            );
        } else {
            $quotedZone = $connection->getPdo()->quote($zone);

            $clauses = array_map(
                fn (string $column): string => 'ALTER COLUMN '.$grammar->wrap($column)
                    .' TYPE timestamptz USING '.$grammar->wrap($column).' AT TIME ZONE '.$quotedZone,
                $columns
            );
        }

        $connection->statement('ALTER TABLE '.$grammar->wrapTable($table).' '.implode(', ', $clauses));
    }

    /**
     * @param  array<int, array<string, mixed>>  $columns
     * @return array<int, string>
     */
    private function naiveColumns(array $columns): array
    {
        $naive = [];

        foreach ($columns as $column) {
            if (in_array($column['name'], self::COLUMNS, true) && $column['type_name'] === 'timestamp') {
                $naive[] = (string) $column['name'];
            }
        }

        return $naive;
    }

    private function tableName(): string
    {
        $table = Config::get('settings.table', 'settings');

        if ($table !== null && ! is_scalar($table)) {
            throw new InvalidArgumentException('Configuration value for key [settings.table] must be a string.');
        }

        return (string) $table;
    }

    private function writeTimeZone(): string
    {
        $zone = Config::get('app.timezone', 'UTC');

        if ($zone !== null && ! is_scalar($zone)) {
            throw new InvalidArgumentException('Configuration value for key [app.timezone] must be a string.');
        }

        $zone = (string) $zone;

        // Fails loudly on a zone PHP does not know, before it reaches the DDL.
        return (new DateTimeZone($zone))->getName();
    }
};
