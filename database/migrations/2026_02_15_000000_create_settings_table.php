<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function down(): void
    {
        Schema::dropIfExists($this->tableName());
    }

    public function up(): void
    {
        Schema::create($this->tableName(), function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('key')->unique();
            $table->string('group')->nullable()->index();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestampsTz();
        });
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
