<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the meeting table behind GET /schedules (T-18, ERD T14).
     *
     * One row is one meeting of one class: the date, the hour, the room, and what is
     * discussed. A class already carries its weekly slot, but a meeting may sit on
     * another day — a replacement lecture — and still belongs to the class.
     *
     * The unique key is the rule from the ERD key list: one class cannot hold two
     * meetings at the same moment. The room and the lecturer are deliberately not
     * unique here: a clash between two classes is refused by the service that writes
     * a meeting, because a room may be shared by two classes on paper until someone
     * moves one.
     */
    public function up(): void
    {
        Schema::create('schedules', function (Blueprint $table) {
            $table->string('schedule_id', 64)->primary();
            $table->string('schedule_class_id', 64);
            $table->integer('schedule_meeting_number');
            $table->date('schedule_date');
            $table->time('schedule_start');
            $table->time('schedule_end');
            $table->string('schedule_type', 16)->default('KULIAH');
            $table->string('schedule_topic')->nullable();
            $table->string('schedule_room', 64);

            $table->unique(
                ['schedule_class_id', 'schedule_date', 'schedule_start'],
                'schedules_class_moment_unique',
            );
        });

        DB::statement('alter table schedules add constraint schedules_time_check check (schedule_start < schedule_end)');
        DB::statement('alter table schedules add constraint schedules_meeting_check check (schedule_meeting_number >= 1)');
        DB::statement("alter table schedules add constraint schedules_type_check check (schedule_type in ('KULIAH', 'UJIAN'))");

        Schema::table('schedules', function (Blueprint $table) {
            $table->foreign('schedule_class_id')->references('class_id')->on('classes')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('schedules');
    }
};
