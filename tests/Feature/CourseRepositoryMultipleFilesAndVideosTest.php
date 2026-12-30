<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\CourseRepositoryController;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * One Course Repository session can carry several PDFs and several videos, both when
 * it is uploaded and when it is edited later.
 */
class CourseRepositoryMultipleFilesAndVideosTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    private const A = 'https://www.youtube.com/watch?v=aaaaaaaaaaa';
    private const B = 'https://vimeo.com/222';
    private const C = 'https://example.invalid/c.mp4';

    private function admin()
    {
        return $this->as($this->staffWithRole('Super Admin'), ['Super Admin']);
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n{$name}");
    }

    /** Upload a session with two same-named PDFs and the given videos; returns its detail pk. */
    private function upload(array $videos): int
    {
        Storage::fake(CourseRepositoryController::documentDisk());
        $folder = DB::table('course_repository_master')->where('del_folder_status', 1)->orderBy('pk')->value('pk');
        if (! $folder) {
            $this->markTestSkipped('no live repository folder');
        }

        return (int) $this->admin()->post(route('course-repository.upload-document', $folder), [
            'category' => 'Course',
            'attachments' => [$this->pdf('notes.pdf'), $this->pdf('notes.pdf')],
            'attachment_titles' => ['One', 'Two'],
            'video_links' => $videos,
        ])->assertOk()->json('detail_pk');
    }

    private function documents(int $detail)
    {
        return DB::table('course_repository_documents')->where('course_repository_details_pk', $detail)->orderBy('pk')->get();
    }

    private function videos(int $detail): array
    {
        $row = DB::table('course_repository_details')->where('pk', $detail)->first();

        return [$row->videolink, json_decode((string) $row->additional_videolinks, true)];
    }

    public function test_an_upload_stores_every_file_and_video(): void
    {
        $detail = $this->upload([self::A, '', self::B]);

        $this->assertSame([self::A, [self::B]], $this->videos($detail));
        $docs = $this->documents($detail);
        $this->assertSame(['One', 'Two'], $docs->pluck('file_title')->all());
        $this->assertCount(2, $docs->pluck('full_path')->unique(), 'same-named files must not overwrite each other');
        Storage::disk(CourseRepositoryController::documentDisk())->assertExists($docs->pluck('full_path')->all());
    }

    public function test_an_edit_adds_files_to_the_session_and_replaces_the_video_list(): void
    {
        $detail = $this->upload([self::A]);
        $first = $this->documents($detail)->first();

        $this->admin()->post(route('course-repository.document.update', $first->pk), [
            'file_title' => 'One',
            'attachments' => [$this->pdf('third.pdf')],
            'attachment_titles' => ['Three'],
            'video_links' => [self::B, self::C, self::A],
        ])->assertOk();

        $docs = $this->documents($detail);
        $this->assertSame(['One', 'Two', 'Three'], $docs->pluck('file_title')->all());
        $this->assertSame($first->full_path, $docs[0]->full_path, 'the edited document keeps its file');
        $this->assertSame([self::B, [self::C, self::A]], $this->videos($detail));

        $data = $this->admin()->getJson(route('course-repository.document.edit-data', $first->pk))->assertOk()->json('data');
        $this->assertSame([self::B, self::C, self::A], $data['detail']['video_links']);
        $this->assertSame(['Two', 'Three'], array_column($data['session_files'], 'title'));

        $this->admin()->get(route('admin.course-repository.user.document-video', $detail))->assertOk()
            ->assertSee('Video 3 of 3')->assertSee('https://player.vimeo.com/video/222')->assertSee(self::C);
    }

    public function test_an_edit_can_clear_videos_and_one_without_the_field_keeps_them(): void
    {
        $detail = $this->upload([self::A, self::B]);
        $url = route('course-repository.document.update', $this->documents($detail)->first()->pk);

        $this->admin()->postJson($url, ['file_title' => 'x'])->assertOk();
        $this->assertSame([self::A, [self::B]], $this->videos($detail));

        // The old single field clears only the first video; the next one moves up.
        $this->admin()->postJson($url, ['video_link' => ''])->assertOk();
        $this->assertSame([self::B, null], $this->videos($detail));

        $this->admin()->postJson($url, ['video_links' => ['']])->assertOk();
        $this->assertSame([null, null], $this->videos($detail));
    }

    public function test_a_failed_edit_changes_nothing_and_a_retry_adds_the_file_once(): void
    {
        $detail = $this->upload([self::A]);
        $first = $this->documents($detail)->first();
        $disk = Storage::disk(CourseRepositoryController::documentDisk());
        $filesBefore = $disk->allFiles();
        $edit = fn (string $date) => $this->admin()->post(route('course-repository.document.update', $first->pk), [
            'file_title' => 'Renamed',
            'document_file' => $this->pdf('replacement.pdf'),
            'attachments' => [$this->pdf('third.pdf')],
            'attachment_titles' => ['Three'],
            'session_date' => $date,
        ]);

        // The session details are saved last, so an unreadable date fails after the files.
        $edit('not-a-date')->assertStatus(500);
        $this->assertSame(['One', 'Two'], $this->documents($detail)->pluck('file_title')->all());
        $this->assertSame($filesBefore, $disk->allFiles(), 'new files are removed and the original stays');

        $edit('2026-12-01')->assertOk();
        $docs = $this->documents($detail);
        $this->assertSame(['Renamed', 'Two', 'Three'], $docs->pluck('file_title')->all());
        $disk->assertExists($docs->pluck('full_path')->all());
        $disk->assertMissing($first->full_path);
    }

    public function test_replacing_a_file_keeps_it_while_another_live_document_uses_it(): void
    {
        [$one, $two] = $this->documents($this->upload([]))->all();
        $disk = Storage::disk(CourseRepositoryController::documentDisk());
        // Imported rows can share one file, and store its path with this prefix.
        DB::table('course_repository_documents')->where('pk', $two->pk)
            ->update(['full_path' => 'storage/app/public/' . $one->full_path]);
        $replace = fn ($doc) => $this->admin()->post(route('course-repository.document.update', $doc->pk), [
            'document_file' => $this->pdf('new.pdf'),
        ])->assertOk();

        $replace($one);
        $disk->assertExists($one->full_path);
        $this->admin()->get(route('course-repository.document.download', $two->pk))->assertOk();

        // Its last user gone, the old file goes too.
        $replace($two);
        $disk->assertMissing($one->full_path);
    }

    public function test_the_single_video_field_refuses_a_script_link_on_upload_and_edit(): void
    {
        $detail = $this->upload([self::A]);
        $document = $this->documents($detail)->first();

        foreach ([
            route('course-repository.document.update', $document->pk),
            route('course-repository.upload-document', $document->course_repository_master_pk),
        ] as $url) {
            $this->admin()->postJson($url, ['category' => 'Course', 'video_link' => 'javascript:alert(1)'])
                ->assertStatus(422)->assertJsonValidationErrors('video_link');
        }
        $this->assertSame([self::A, null], $this->videos($detail));

        $this->admin()->postJson(route('course-repository.document.update', $document->pk), ['video_link' => self::B])->assertOk();
        $this->assertSame([self::B, null], $this->videos($detail));
    }

    public function test_a_script_link_is_refused_and_an_imported_placeholder_is_not(): void
    {
        $detail = $this->upload([self::A]);
        $url = route('course-repository.document.update', $this->documents($detail)->first()->pk);

        $this->admin()->postJson($url, ['video_links' => [self::A, 'javascript:alert(1)']])
            ->assertStatus(422)->assertJsonValidationErrors('video_links.1');
        $this->admin()->postJson($url, ['video_links' => ['.']])->assertOk();
    }

    public function test_the_viewer_moves_between_the_files_of_the_session(): void
    {
        $detail = $this->upload([]);
        [$one, $two] = $this->documents($detail)->pluck('pk')->all();
        $url = fn ($doc) => route('admin.course-repository.user.document-view', ['documentId' => $detail, 'doc' => $doc]);

        $first = $this->admin()->get($url($one))->assertOk()->assertSee('1 / 2');
        $this->assertMatchesRegularExpression('~href="' . preg_quote(e($url($two)), '~') . '"\s+aria-label="Next file"~', $first->getContent());
        $second = $this->admin()->get($url($two))->assertOk()->assertSee('2 / 2');
        $this->assertMatchesRegularExpression('~href="' . preg_quote(e($url($one)), '~') . '"\s+aria-label="Previous file"~', $second->getContent());

        // A single file has nothing to move to.
        DB::table('course_repository_documents')->where('pk', $two)->update(['del_type' => 0]);
        $this->admin()->get($url($one))->assertOk()->assertDontSee('Next file')->assertDontSee('1 / 1');
    }

    public function test_all_live_files_of_a_session_download_as_one_zip(): void
    {
        $detail = $this->upload([]);
        [$one, $two] = $this->documents($detail)->all();
        $url = route('course-repository.session.download', $detail);
        // Same title and a path-like one: neither may overwrite or escape.
        DB::table('course_repository_documents')->where('course_repository_details_pk', $detail)->update(['file_title' => '../Notes.pdf']);

        // An officer trainee can read single files, so the ZIP is open to them too.
        $trainee = $this->officerTrainee();
        $names = function () use ($url, $trainee) {
            $response = $this->as($trainee, ['Student-OT'])->get($url)->assertOk()->assertHeader('content-type', 'application/zip');
            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
            $names = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $names[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
            }
            $zip->close();
            @unlink($response->baseResponse->getFile()->getPathname());

            return $names;
        };

        $files = $names();
        $this->assertSame(['1 - Notes.pdf', '2 - Notes.pdf'], array_keys($files));
        $this->assertStringStartsWith('%PDF', $files['1 - Notes.pdf']);

        // A file gone from storage is named, not silently left out.
        Storage::disk(CourseRepositoryController::documentDisk())->delete($two->full_path);
        $this->assertSame(['1 - Notes.pdf', 'MISSING FILES.txt'], array_keys($names()));

        // A deleted document stays out.
        DB::table('course_repository_documents')->where('pk', $two->pk)->update(['del_type' => 0]);
        $this->assertSame(['1 - Notes.pdf'], array_keys($names()));
    }

    public function test_the_admin_folder_and_user_pages_render(): void
    {
        $detail = $this->upload([self::A, self::B]);
        $folder = DB::table('course_repository_details')->where('pk', $detail)->value('course_repository_master_pk');

        $this->admin()->get(route('course-repository.show', $folder))->assertOk()
            ->assertSee('id="video_links_course"', false)->assertSee('id="video_links_other"', false);
        $this->admin()->get(route('admin.course-repository.user.show', $folder))->assertOk()->assertSee('View 2 videos')
            ->assertSee(route('course-repository.session.download', $detail));
    }
}
