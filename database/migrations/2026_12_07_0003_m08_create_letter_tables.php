<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Letters behind FR-T1-031 and FR-T1-032 (ERD T24/T25, SRS 8.3).
     *
     * A student files one letter request for one type and one period; BAAK fills the letter
     * number and signs the second level. The status is the four codes the requirement and
     * the reference screens both use: P (Diajukan), R (Ditolak), D (Selesai), U (Diambil).
     *
     * The two validation columns name the person who decided each level. They point at
     * `users`, not `lecturers`, because the dean level is signed by BAAK, which has no
     * lecturer record (BR-T1-051). `letter_number` is unique but nullable: it is only filled
     * once BAAK issues the number (BR-T1-058), and PostgreSQL keeps several empty numbers.
     *
     * Only the one letter type the reference system showed is seeded (`2279`, the code the
     * activity form carries). Its name is inferred from the `surat keterangan aktif` report
     * the reference exposes; the reference never printed the label beside the code, so
     * inventing more types would be guessing.
     */
    public function up(): void
    {
        Schema::create('letter_types', function (Blueprint $table) {
            $table->string('letter_type_id', 16)->primary();
            $table->string('letter_type_code', 32)->unique();
            $table->string('letter_type_name', 128);
        });

        DB::table('letter_types')->insert([
            ['letter_type_id' => 'ltt_2279', 'letter_type_code' => '2279', 'letter_type_name' => 'Surat Keterangan Aktif'],
        ]);

        Schema::create('letters', function (Blueprint $table) {
            $table->string('letter_id', 64)->primary();
            $table->string('letter_student_id', 64);
            $table->string('letter_letter_type_id', 64);
            $table->string('letter_unit_id', 32);
            $table->string('letter_academic_period_id', 64);
            $table->timestamp('letter_submitted_at');
            $table->string('letter_number', 64)->nullable()->unique();
            $table->string('letter_status', 4)->default('P');
            $table->text('letter_admin_note')->nullable();
            $table->text('letter_note')->nullable();
            $table->string('letter_file_path', 255)->nullable();
            $table->string('letter_valid_lecturer_by', 64)->nullable();
            $table->timestamp('letter_valid_lecturer_at')->nullable();
            $table->string('letter_valid_dean_by', 64)->nullable();
            $table->timestamp('letter_valid_dean_at')->nullable();

            $table->index(['letter_student_id', 'letter_academic_period_id'], 'letters_student_period_index');
        });

        DB::statement("alter table letters add constraint letters_status_check check (letter_status in ('P', 'R', 'D', 'U'))");

        Schema::table('letters', function (Blueprint $table) {
            $table->foreign('letter_student_id')->references('student_id')->on('students')->restrictOnDelete();
            $table->foreign('letter_letter_type_id')->references('letter_type_id')->on('letter_types')->restrictOnDelete();
            $table->foreign('letter_unit_id')->references('unit_id')->on('units')->restrictOnDelete();
            $table->foreign('letter_academic_period_id')->references('academic_period_id')->on('academic_periods')->restrictOnDelete();
            $table->foreign('letter_valid_lecturer_by')->references('user_id')->on('users')->nullOnDelete();
            $table->foreign('letter_valid_dean_by')->references('user_id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('letters');
        Schema::dropIfExists('letter_types');
    }
};
