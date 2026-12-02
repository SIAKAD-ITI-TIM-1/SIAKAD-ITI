<?php

namespace Tests\Feature;

use Database\Seeders\DemoIdentitySeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * M01 profile photo — `PUT` and `DELETE /students/{studentId}/photo`.
 *
 * FR-T1-018 sets the two rules these tests hold the endpoint to: 1 MB at most, images
 * only, and the bytes kept outside the public directory. The contract adds the access
 * rule — `ADMIN_ACADEMIC` may change any record, a student only their own — and answers
 * the new path in `PhotoResult`, so the body carries `studentId`, `photoPath`, and
 * `updatedAt`.
 *
 * The upload goes in as POST with `_method=PUT`, which is how a browser reaches a PUT
 * route with a file: PHP fills `$_FILES` for POST bodies only. Testing the spoofed form
 * keeps this suite honest, because a plain PUT would pass here and fail in production.
 */
class M01StudentPhotoTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_PASSWORD = 'demo-password';

    private const OWN_STUDENT = 'std_1153000001';

    private const OTHER_STUDENT = 'std_1153000002';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->seed(MasterDataSeeder::class);
        (new DemoIdentitySeeder(self::DEMO_PASSWORD))->run();
    }

    /**
     * A token for one of the demo accounts, obtained the way a client obtains one.
     */
    private function signIn(string $identifier): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'username' => $identifier,
            'password' => self::DEMO_PASSWORD,
        ])->assertOk()->json('data.accessToken');
    }

    private function image(string $name = 'me.jpg', int $kilobytes = 100): UploadedFile
    {
        return UploadedFile::fake()->image($name, 120, 120)->size($kilobytes);
    }

    /**
     * The upload as a client sends it: multipart POST spoofed to PUT.
     */
    private function upload(string $token, string $studentId, ?UploadedFile $file): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->post(
                "/api/v1/students/{$studentId}/photo",
                ['_method' => 'PUT'] + ($file === null ? [] : ['file' => $file]),
                ['Accept' => 'application/json'],
            );
    }

    private function remove(string $token, string $studentId): TestResponse
    {
        return $this->withHeader('Authorization', "Bearer {$token}")
            ->deleteJson("/api/v1/students/{$studentId}/photo");
    }

    public function test_an_admin_uploads_a_photo_and_it_lands_outside_the_public_directory(): void
    {
        $this->upload($this->signIn('9000000001'), self::OWN_STUDENT, $this->image())
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Photo uploaded successfully')
            ->assertJsonPath('data.studentId', self::OWN_STUDENT)
            ->assertJsonPath('data.photoPath', 'photos/students/usr_1153000001.jpg');

        $path = DB::table('users')->where('user_identifier', '1153000001')->value('user_photo_path');

        $this->assertSame('photos/students/usr_1153000001.jpg', $path);
        Storage::disk('local')->assertExists($path);
        // FR-T1-018 AC 3: the private disk roots at storage/app/private, so the file is
        // not reachable as /storage/... whatever the path inside it says.
        $this->assertStringStartsWith('photos/', $path);
        $this->assertFileDoesNotExist(public_path($path));
    }

    public function test_a_student_uploads_their_own_photo(): void
    {
        $this->upload($this->signIn('1153000001'), self::OWN_STUDENT, $this->image())
            ->assertOk()
            ->assertJsonPath('data.studentId', self::OWN_STUDENT);

        Storage::disk('local')->assertExists('photos/students/usr_1153000001.jpg');
    }

    public function test_a_student_cannot_upload_for_another_student(): void
    {
        $this->upload($this->signIn('1153000001'), self::OTHER_STUDENT, $this->image())
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');

        $this->assertNull(
            DB::table('users')->where('user_identifier', '1153000002')->value('user_photo_path'),
        );
        Storage::disk('local')->assertDirectoryEmpty('photos');
    }

    public function test_a_photo_over_one_megabyte_is_refused(): void
    {
        $this->upload($this->signIn('9000000001'), self::OWN_STUDENT, $this->image('besar.jpg', 1500))
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'file');

        $this->assertNull(
            DB::table('users')->where('user_identifier', '1153000001')->value('user_photo_path'),
        );
    }

    public function test_a_file_that_is_not_an_image_is_refused(): void
    {
        $pdf = UploadedFile::fake()->create('surat.pdf', 80, 'application/pdf');

        $this->upload($this->signIn('9000000001'), self::OWN_STUDENT, $pdf)
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'file');
    }

    public function test_an_upload_without_a_file_is_refused(): void
    {
        $this->upload($this->signIn('9000000001'), self::OWN_STUDENT, null)
            ->assertStatus(422)
            ->assertJsonPath('error.details.0.field', 'file');
    }

    public function test_a_second_upload_replaces_the_first_file(): void
    {
        $token = $this->signIn('1153000001');

        $this->upload($token, self::OWN_STUDENT, $this->image('pertama.png'))
            ->assertOk()
            ->assertJsonPath('data.photoPath', 'photos/students/usr_1153000001.png');

        $this->upload($token, self::OWN_STUDENT, $this->image('kedua.jpg'))
            ->assertOk()
            ->assertJsonPath('data.photoPath', 'photos/students/usr_1153000001.jpg');

        // The old name is not reusable, so keeping it would leave an orphan behind.
        Storage::disk('local')->assertMissing('photos/students/usr_1153000001.png');
        Storage::disk('local')->assertExists('photos/students/usr_1153000001.jpg');
    }

    public function test_the_admin_removes_the_photo_and_the_file_goes_with_it(): void
    {
        $token = $this->signIn('9000000001');

        $this->upload($token, self::OWN_STUDENT, $this->image())->assertOk();

        $this->remove($token, self::OWN_STUDENT)->assertNoContent();

        $this->assertNull(
            DB::table('users')->where('user_identifier', '1153000001')->value('user_photo_path'),
        );
        Storage::disk('local')->assertMissing('photos/students/usr_1153000001.jpg');
    }

    public function test_removing_a_photo_that_was_never_there_is_still_no_content(): void
    {
        $token = $this->signIn('1153000001');

        $before = DB::table('audit_logs')->count();

        // The record ends in the state the caller asked for, so the answer is a success;
        // nothing moved, so nothing is written to the trail.
        $this->remove($token, self::OWN_STUDENT)->assertNoContent();

        $this->assertSame($before, DB::table('audit_logs')->count());
    }

    public function test_a_role_outside_the_contract_cannot_change_a_photo(): void
    {
        $this->upload($this->signIn('0415088501'), self::OWN_STUDENT, $this->image())
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');

        $this->remove($this->signIn('0415088501'), self::OWN_STUDENT)
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'FORBIDDEN_ACCESS');
    }

    public function test_an_unknown_student_is_not_found(): void
    {
        $this->upload($this->signIn('9000000001'), 'std_tidak_ada', $this->image())
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');

        $this->remove($this->signIn('9000000001'), 'std_tidak_ada')
            ->assertStatus(404)
            ->assertJsonPath('error.type', 'RESOURCE_NOT_FOUND');
    }

    public function test_a_guest_is_unauthorized(): void
    {
        $this->putJson('/api/v1/students/'.self::OWN_STUDENT.'/photo')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');

        $this->deleteJson('/api/v1/students/'.self::OWN_STUDENT.'/photo')
            ->assertStatus(401)
            ->assertJsonPath('error.type', 'UNAUTHORIZED_TOKEN');
    }

    public function test_one_change_leaves_one_audit_row_and_a_refused_one_leaves_none(): void
    {
        $token = $this->signIn('1153000001');

        $this->upload($token, self::OWN_STUDENT, $this->image())->assertOk();

        $rows = DB::table('audit_logs')->where('audit_log_action', 'student.photo_updated')->get();
        $this->assertCount(1, $rows);
        $this->assertSame(self::OWN_STUDENT, $rows->first()->audit_log_entity_id);

        // A refused upload is not a change, so the trail stays at one row.
        $this->upload($token, self::OTHER_STUDENT, $this->image())->assertStatus(403);
        $this->assertSame(1, DB::table('audit_logs')->where('audit_log_action', 'student.photo_updated')->count());

        $this->remove($token, self::OWN_STUDENT)->assertNoContent();

        $removed = DB::table('audit_logs')->where('audit_log_action', 'student.photo_removed')->get();
        $this->assertCount(1, $removed);
        $this->assertSame(self::OWN_STUDENT, $removed->first()->audit_log_entity_id);
    }
}
