<?php

namespace Tests\Feature;

use Database\Seeders\CourseSeeder;
use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M03 KRS — the shape the database enforces.
 *
 * One plan per student and period, a status from the contract list, one class per
 * plan, and items that leave with their plan. Reading and writing go through the
 * API; these tests hold the rules the API relies on.
 */
class M03KrsSchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(CourseSeeder::class);
        (new DemoIdentitySeeder('demo-password'))->run();
    }

    public function test_one_plan_per_student_and_period(): void
    {
        $this->insertKrs('krs_satu', 'prd_20261');

        $this->expectException(QueryException::class);

        $this->insertKrs('krs_dua', 'prd_20261');
    }

    public function test_a_status_outside_the_contract_list_is_refused(): void
    {
        $this->expectException(QueryException::class);

        $this->insertKrs('krs_satu', 'prd_20261', ['krs_status' => 'DIBATALKAN']);
    }

    public function test_a_class_appears_once_inside_one_plan(): void
    {
        $krsId = $this->insertKrs('krs_satu', 'prd_20261');
        $classId = $this->insertClass('cls_satu');

        $this->insertItem('kri_satu', $krsId, $classId);

        $this->expectException(QueryException::class);

        $this->insertItem('kri_dua', $krsId, $classId);
    }

    public function test_a_plan_cannot_point_at_a_student_that_does_not_exist(): void
    {
        $this->expectException(QueryException::class);

        $this->insertKrs('krs_satu', 'prd_20261', ['krs_student_id' => 'std_tidak_ada']);
    }

    public function test_deleting_a_plan_takes_its_items_with_it(): void
    {
        $krsId = $this->insertKrs('krs_satu', 'prd_20261');
        $this->insertItem('kri_satu', $krsId, $this->insertClass('cls_satu'));

        DB::table('krs')->where('krs_id', $krsId)->delete();

        $this->assertSame(0, DB::table('krs_items')->count());
    }

    /**
     * @param  array<string, mixed>  $override
     */
    private function insertKrs(string $id, string $periodId, array $override = []): string
    {
        DB::table('krs')->insert($override + [
            'krs_id' => $id,
            'krs_student_id' => 'std_1153000001',
            'krs_academic_period_id' => $periodId,
            'krs_total_sks' => 0,
            'krs_max_sks' => 20,
            'krs_has_above_semester_item' => false,
            'krs_status' => 'DRAFT',
        ]);

        return $id;
    }

    private function insertItem(string $id, string $krsId, string $classId): void
    {
        DB::table('krs_items')->insert([
            'krs_item_id' => $id,
            'krs_item_krs_id' => $krsId,
            'krs_item_class_id' => $classId,
            'krs_item_sks' => 3,
        ]);
    }

    private function insertClass(string $id): string
    {
        DB::table('classes')->insert([
            'class_id' => $id,
            'class_course_id' => 'crs_IF101',
            'class_academic_period_id' => 'prd_20261',
            'class_name' => 'IF101 A',
            'class_lecturer_id' => 'lec_0415088501',
            'class_day' => 'SENIN',
            'class_start_time' => '08:00',
            'class_end_time' => '10:30',
            'class_room' => 'Ruang 301',
        ]);

        return $id;
    }
}
