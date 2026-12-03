<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add `class_system` to the class table (CR-2026-08.4, SRS 8.3 and ERD T08).
     *
     * The contract has declared a `classSystem` filter on GET /classes since v1.5 while neither
     * the ERD nor the SRS dictionary carried a column to read, so the parameter was accepted and
     * ignored (issue #145). The three values are the ones the contract already names, and the
     * default keeps every existing row valid: a class is regular until someone says otherwise.
     */
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->string('class_system', 16)->default('REGULER');
        });

        DB::statement("alter table classes add constraint classes_class_system_check check (class_system in ('REGULER', 'KARYAWAN', 'MBKM'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('alter table classes drop constraint if exists classes_class_system_check');

        Schema::table('classes', function (Blueprint $table) {
            $table->dropColumn('class_system');
        });
    }
};
