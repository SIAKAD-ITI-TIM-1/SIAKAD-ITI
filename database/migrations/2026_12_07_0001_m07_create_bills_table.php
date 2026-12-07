<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bills behind FR-T1-028 and FR-T1-059 (ERD T22, SRS 8.3).
     *
     * A bill is one amount a student owes for one academic period, filed under a group
     * code (the "idkelompok" of the reference system). The Uang SKS bill is the one this
     * module issues: it is born only after a KRS is stored, keeps the KRS it came from, and
     * its amount is the credits taken times the rate per credit. The four schemes (SKS,
     * SEMESTER_1, SEMESTER_2, THIRD_PARTY) share the table because the screens read them
     * together and FR-T1-059 names all four; only the SKS one is written here.
     *
     * The unique key is the one SRS 8.3 asks for: one bill per student, period, and group.
     * `bill_due_date` is required for every scheme (FR-T1-059 AC 4), so it is not nullable.
     * The amounts are checked in the database as well, so a repair script cannot leave a
     * remaining larger than the amount.
     */
    public function up(): void
    {
        Schema::create('bills', function (Blueprint $table) {
            $table->string('bill_id', 64)->primary();
            $table->string('bill_student_id', 64);
            $table->string('bill_academic_period_id', 64);
            $table->string('bill_group_code', 16);
            $table->string('bill_group_name', 96);
            $table->decimal('bill_amount', 14, 2);
            $table->decimal('bill_remaining', 14, 2);
            $table->string('bill_status', 16)->default('UNPAID');
            $table->string('bill_scheme', 16)->default('SKS');
            $table->string('bill_source_krs_id', 64)->nullable();
            $table->string('bill_third_party_name', 128)->nullable();
            $table->date('bill_due_date');
            $table->boolean('bill_installment_allowed')->default(false);

            $table->unique(
                ['bill_student_id', 'bill_academic_period_id', 'bill_group_code'],
                'bills_student_period_group_unique',
            );
            $table->index(
                ['bill_student_id', 'bill_academic_period_id'],
                'bills_student_period_index',
            );
        });

        DB::statement("alter table bills add constraint bills_status_check check (bill_status in ('UNPAID', 'PARTIAL', 'PAID', 'OVERDUE', 'VOID'))");
        DB::statement("alter table bills add constraint bills_scheme_check check (bill_scheme in ('SKS', 'SEMESTER_1', 'SEMESTER_2', 'THIRD_PARTY'))");
        DB::statement('alter table bills add constraint bills_amounts_check check (bill_amount >= 0 and bill_remaining >= 0 and bill_remaining <= bill_amount)');

        Schema::table('bills', function (Blueprint $table) {
            $table->foreign('bill_student_id')->references('student_id')->on('students')->restrictOnDelete();
            $table->foreign('bill_academic_period_id')->references('academic_period_id')->on('academic_periods')->restrictOnDelete();
            $table->foreign('bill_source_krs_id')->references('krs_id')->on('krs')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bills');
    }
};
