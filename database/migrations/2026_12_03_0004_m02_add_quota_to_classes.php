<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Give a class a capacity (CR-2026-10 Paket B).
     *
     * `class_quota` is nullable on purpose: NULL means "no limit yet", so the classes
     * that already exist keep accepting students until an administrator fills the
     * number. `class_enrolled_count` is the number of seats taken, derived from
     * `krs_items` on plans in SUBMITTED or VALIDATED. The checks keep the counter
     * inside its bounds even when a repair script writes to the table.
     */
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->integer('class_quota')->nullable();
            $table->integer('class_enrolled_count')->default(0);
        });

        DB::statement('alter table classes add constraint classes_quota_positive check (class_quota is null or class_quota > 0)');
        DB::statement('alter table classes add constraint classes_enrolled_non_negative check (class_enrolled_count >= 0)');
        DB::statement('alter table classes add constraint classes_enrolled_within_quota check (class_quota is null or class_enrolled_count <= class_quota)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('alter table classes drop constraint if exists classes_enrolled_within_quota');
        DB::statement('alter table classes drop constraint if exists classes_enrolled_non_negative');
        DB::statement('alter table classes drop constraint if exists classes_quota_positive');

        Schema::table('classes', function (Blueprint $table) {
            $table->dropColumn(['class_quota', 'class_enrolled_count']);
        });
    }
};
