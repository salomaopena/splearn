<?php

use App\Support\SqlMigrations;
use Illuminate\Database\Migrations\Migration;

/**
 * The tables of SP.learn: the .sql files of this folder. A database of the version before Laravel already has them,
 * and keeps its tables and data: each file runs only once.
 */
return new class extends Migration
{
    public function up(): void
    {
        SqlMigrations::apply(__DIR__);
    }
};
