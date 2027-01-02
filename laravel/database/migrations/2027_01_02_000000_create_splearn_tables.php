<?php

use App\Support\SqlMigrations;
use Illuminate\Database\Migrations\Migration;

/**
 * The tables of SP.learn, from the same .sql files as the plain PHP version. A database that already has them
 * (a school that moves to this version) keeps its tables and data: each file runs only once.
 */
return new class extends Migration
{
    public function up(): void
    {
        SqlMigrations::apply(config('splearn.paths.sql'));
    }
};
