<?php

declare(strict_types=1);

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function down(): void
    {
        if (! Schema::hasTable($this->tableName()) || ! Schema::hasColumn($this->tableName(), 'encrypted')) {
            return;
        }

        Schema::table($this->tableName(), function (Blueprint $table): void {
            $table->dropColumn('encrypted');
        });
    }

    public function up(): void
    {
        // An application that once published only some of the migrations may have
        // added the column itself, or have its own create migration dated after this
        // one; the bundled file now loads there too.
        if (! Schema::hasTable($this->tableName()) || Schema::hasColumn($this->tableName(), 'encrypted')) {
            return;
        }

        Schema::table($this->tableName(), function (Blueprint $table): void {
            $table->boolean('encrypted')->default(false)->after('type');
        });

        // Rows written before this column existed carry no marker; without one they
        // would be read as plaintext and hand ciphertext back to the application.
        // Each row is marked by whether it decrypts with the application key, not by
        // the current encryption flag: the process running `migrate` may not have the
        // flag the application writes with, and the flag may have been toggled since.
        DB::table($this->tableName())
            ->whereNotNull('value')
            ->where('value', '!=', '')
            ->select(['id', 'value'])
            ->chunkById(500, function (Collection $rows): void {
                $encrypted = $rows
                    ->filter(fn (object $row): bool => is_string($row->value) && $this->isCiphertext($row->value))
                    ->pluck('id')
                    ->all();

                if ($encrypted !== []) {
                    DB::table($this->tableName())->whereIn('id', $encrypted)->update(['encrypted' => true]);
                }
            });
    }

    private function isCiphertext(string $value): bool
    {
        try {
            Crypt::decrypt($value, false);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }

    private function tableName(): string
    {
        $table = Config::get('settings.table', 'settings');

        if ($table !== null && ! is_scalar($table)) {
            throw new InvalidArgumentException('Configuration value for key [settings.table] must be a string.');
        }

        return (string) $table;
    }
};
