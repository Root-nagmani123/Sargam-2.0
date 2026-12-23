<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Student Medical Exemption attachments: stored on the private disk, read only through
 * student.medical.exemption.document by holders of the screen permission; files from
 * before that move off the public disk with medical-exemption:privatise-documents.
 */
class StudentMedicalExemptionDocumentTest extends TestCase
{
    use RollsBackAgainstAppDatabase {
        setUp as rollBackSetUp;
    }

    private const PERMISSION = 'student_medical_exemption';

    private int $seq = 0;

    protected function setUp(): void
    {
        // The trait's setUp opens the transaction; overriding it without this call would not.
        $this->rollBackSetUp();

        Storage::fake('public');
        Storage::fake('private');
    }

    private function account(string $category, ?string $role, array $sessionRoles, bool $holder = false): array
    {
        if ($role !== null && ! DB::table('roles')->where('name', $role)->exists()) {
            $this->markTestSkipped("no '$role' role in this database");
        }
        if ($holder && ! DB::table('permissions')->where('name', self::PERMISSION)->exists()) {
            $this->markTestSkipped("no '".self::PERMISSION."' permission in this database");
        }

        $userId = (int) DB::table('user_credentials')->max('user_id') + 900200 + $this->seq++;
        $user = User::find(DB::table('user_credentials')->insertGetId([
            'user_name' => 'smedoc.'.$userId, 'user_id' => $userId, 'user_category' => $category,
        ]));
        if ($role !== null) {
            $user->assignRole($role);
        }
        if ($holder) {
            $user->givePermissionTo(self::PERMISSION);
        }

        return [$user->fresh(), $sessionRoles];
    }

    private function as(array $actor)
    {
        [$user, $sessionRoles] = $actor;

        return $this->actingAs($user)->withSession(['user_roles' => $sessionRoles]);
    }

    /** An existing exemption row, pointed at the given attachment path. */
    private function exemptionWithDocument(string $path): object
    {
        $row = DB::table('student_medical_exemption')->orderByDesc('pk')->first();
        if (! $row) {
            $this->markTestSkipped('needs a student_medical_exemption row');
        }
        DB::table('student_medical_exemption')->where('pk', $row->pk)->update(['Doc_upload' => $path]);

        return DB::table('student_medical_exemption')->where('pk', $row->pk)->first();
    }

    private function documentUrl(object $row): string
    {
        return '/student-medical-exemption/document/'.encrypt($row->pk);
    }

    public function test_only_permission_holders_open_a_document(): void
    {
        $path = 'uploads/exemptions/smedoc_'.uniqid().'.pdf';
        Storage::disk('private')->put($path, '%PDF-1.4 smedoc');
        $row = $this->exemptionWithDocument($path);

        $denied = [
            'Officer Trainee' => $this->account('S', 'Officer Trainee', ['Student-OT']),
            'Employee-only' => $this->account('E', 'Employee', ['Employee']),
        ];
        foreach ($denied as $label => $actor) {
            $this->assertSame(403, $this->as($actor)->get($this->documentUrl($row))->getStatusCode(), $label);
        }

        foreach (['permission holder' => $this->account('E', null, [], true), 'Super Admin' => $this->account('E', 'Super Admin', ['Super Admin'])] as $label => $actor) {
            $response = $this->as($actor)->get($this->documentUrl($row));
            $this->assertSame(200, $response->getStatusCode(), $label);
            $this->assertSame('%PDF-1.4 smedoc', $response->streamedContent(), "$label: file content");
            $this->assertStringStartsWith('inline', (string) $response->headers->get('Content-Disposition'), "$label: PDF opens inline");
        }
    }

    public function test_inline_follows_the_file_content_not_its_name(): void
    {
        $holder = $this->account('E', null, [], true);
        $cases = [
            // Uploads before the mimes rule kept any content under any name.
            'html named .png' => ['<html><body><script>document.title="x"</script></body></html>', 'attachment'],
            'real png' => [base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='), 'inline'],
        ];

        foreach ($cases as $label => [$bytes, $disposition]) {
            $path = 'uploads/exemptions/smedoc_'.uniqid().'.png';
            Storage::disk('public')->put($path, $bytes);
            $row = $this->exemptionWithDocument($path);

            $response = $this->as($holder)->get($this->documentUrl($row));

            $this->assertSame(200, $response->getStatusCode(), $label);
            $this->assertStringStartsWith($disposition, (string) $response->headers->get('Content-Disposition'), $label);
        }
    }

    public function test_a_word_file_downloads_instead_of_opening_inline(): void
    {
        $path = 'uploads/exemptions/smedoc_'.uniqid().'.docx';
        Storage::disk('private')->put($path, 'docx bytes');
        $row = $this->exemptionWithDocument($path);

        $response = $this->as($this->account('E', null, [], true))->get($this->documentUrl($row));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_a_file_not_yet_moved_is_served_from_public_and_the_command_moves_it(): void
    {
        $path = 'uploads/exemptions/smedoc_'.uniqid().'.pdf';
        Storage::disk('public')->put($path, '%PDF-1.4 legacy');
        $row = $this->exemptionWithDocument($path);
        $holder = $this->account('E', null, [], true);

        $this->assertSame('%PDF-1.4 legacy', $this->as($holder)->get($this->documentUrl($row))->streamedContent(), 'legacy public file still opens');

        $this->artisan('medical-exemption:privatise-documents', ['--dry-run' => true])->assertExitCode(0);
        Storage::disk('public')->assertExists($path);
        Storage::disk('private')->assertMissing($path);

        $this->artisan('medical-exemption:privatise-documents')->assertExitCode(0);
        Storage::disk('public')->assertMissing($path);
        $this->assertSame('%PDF-1.4 legacy', Storage::disk('private')->get($path));

        $this->assertSame('%PDF-1.4 legacy', $this->as($holder)->get($this->documentUrl($row))->streamedContent(), 'moved file still opens');
    }

    public function test_a_new_upload_is_stored_on_the_private_disk(): void
    {
        $template = DB::table('student_medical_exemption')
            ->whereNotNull('course_master_pk')->whereNotNull('student_master_pk')
            ->whereNotNull('employee_master_pk')->whereNotNull('exemption_medical_speciality_pk')
            ->whereNotNull('exemption_category_master_pk')
            ->orderByDesc('pk')->first();
        if (! $template) {
            $this->markTestSkipped('needs a complete student_medical_exemption row to copy');
        }
        $marker = 'smedoc upload '.uniqid();

        $response = $this->as($this->account('E', null, [], true))->post('/student-medical-exemption/store', [
            'course_master_pk' => $template->course_master_pk,
            'student_master_pk' => $template->student_master_pk,
            'employee_master_pk' => $template->employee_master_pk,
            'exemption_medical_speciality_pk' => $template->exemption_medical_speciality_pk,
            'exemption_category_master_pk' => $template->exemption_category_master_pk,
            'opd_category' => 'OPD',
            'arrival_date' => '2026-12-01',
            'Description' => $marker,
            'Doc_upload' => UploadedFile::fake()->create('note.pdf', 4, 'application/pdf'),
        ]);

        $response->assertSessionHasNoErrors();
        $path = DB::table('student_medical_exemption')->where('Description', $marker)->value('Doc_upload');
        $this->assertNotNull($path, 'the exemption was saved with its attachment');
        Storage::disk('private')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
    }
}
