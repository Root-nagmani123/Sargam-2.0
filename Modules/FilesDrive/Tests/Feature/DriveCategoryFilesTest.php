<?php

namespace Modules\FilesDrive\Tests\Feature;

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\FilesDrive\Entities\DriveCategory;
use Modules\FilesDrive\Entities\DriveCategoryFile;
use Modules\FilesDrive\Entities\DriveUploadSession;
use Tests\TestCase;

/** Uses a temporary disk, and rolls its rows back. */
class DriveCategoryFilesTest extends TestCase
{
    use DatabaseTransactions;

    private array $allowed = [];

    private DriveCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->category = DriveCategory::create(['drive_name' => 'Test '.uniqid(), 'status' => 'active']);
        Gate::before(fn ($user, $ability) => str_starts_with($ability, 'file-drive.') ? in_array($ability, $this->allowed, true) : null);
        $this->actingAs(User::where('user_category', 'E')->where('user_id', '>', 0)->orderBy('pk')->firstOrFail());
    }

    private function allow(string ...$permissions): void
    {
        $this->allowed = array_map(fn ($permission) => 'file-drive.'.$permission, $permissions);
    }

    private function url(string $route, ...$parameters): string
    {
        return route('file-drive.drive-categories.'.$route, [$this->category, ...$parameters]);
    }

    private function storedFile(string $name): DriveCategoryFile
    {
        $path = 'drive_files/'.$this->category->getKey().'/'.Str::uuid().'/file';
        Storage::disk('private')->put($path, 'content');

        return DriveCategoryFile::create([
            'drive_category_id' => $this->category->getKey(), 'file_name' => $name, 'original_name' => $name,
            'storage_path' => $path, 'mime_type' => 'application/pdf', 'file_size' => 7, 'uploaded_by' => 1,
        ]);
    }

    private function startUpload(int $size = 5)
    {
        return $this->postJson($this->url('files.uploads.start'), [
            'original_name' => 'note.txt', 'desired_name' => 'note', 'file_size' => $size,
            'original_size' => $size, 'is_compressed' => false,
        ]);
    }

    public function test_each_action_needs_its_own_permission(): void
    {
        $file = $this->storedFile('a.pdf');
        $viewing = [$this->url('index'), $this->url('files.index'), $this->url('files.activity'), $this->url('files.view', $file), $this->url('files.download', $file)];

        $this->allow('upload_files', 'manage_files');
        foreach ($viewing as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->allow('view_files');
        foreach ($viewing as $url) {
            $this->get($url)->assertOk();
        }
        $this->get($this->url('files.create'))->assertForbidden();
        $this->startUpload()->assertForbidden();
        $this->deleteJson($this->url('files.destroy', $file))->assertForbidden();
        $this->deleteJson($this->url('files.destroy-bulk'), ['file_ids' => [$file->getKey()]])->assertForbidden();
        $this->postJson(route('file-drive.drive-categories.store'), ['drive_name' => 'x', 'status' => 'active'])->assertForbidden();
        $this->putJson($this->url('update'), ['drive_name' => 'x', 'status' => 'active'])->assertForbidden();
        $this->deleteJson($this->url('destroy'))->assertForbidden();
        $this->get($this->url('index'))->assertDontSee('add-drive-category');
        $this->get($this->url('files.index'))->assertDontSee('drive-bulk-delete-form')->assertDontSee('Add Files');
        $this->assertTrue(Storage::disk('private')->exists($file->storage_path));

        $this->allow('view_files', 'manage_files');
        $this->get($this->url('index'))->assertSee('add-drive-category');
        $this->get($this->url('files.index'))->assertSee('drive-bulk-delete-form');
    }

    public function test_table_buttons_follow_the_permissions(): void
    {
        $this->storedFile('a.pdf');
        $files = fn () => $this->getJson($this->url('files.index').'?draw=1&start=0&length=10', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data.0');
        $category = fn () => collect($this->getJson($this->url('index').'?draw=1&start=0&length=10', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data'))
            ->firstWhere('drive_name', $this->category->drive_name)['action'];

        $this->allow('view_files');
        $this->assertStringNotContainsString('js-confirm-delete', $files()['action']);
        $this->assertSame('', $files()['selection']);
        $this->assertStringContainsString('View Files', $category());
        $this->assertStringNotContainsString('Add Files', $category());
        $this->assertStringNotContainsString('js-edit-drive-category', $category());

        $this->allow('view_files', 'upload_files', 'manage_files');
        $this->assertStringContainsString('js-confirm-delete', $files()['action']);
        $this->assertStringContainsString('js-drive-file-select', $files()['selection']);
        $this->assertStringContainsString('Add Files', $category());
        $this->assertStringContainsString('js-edit-drive-category', $category());
    }

    public function test_an_upload_can_be_completed_and_downloaded(): void
    {
        $this->allow('view_files', 'upload_files');
        $upload = $this->startUpload()->assertOk()->json();
        $this->post($upload['chunk_url'], ['chunk_index' => 0, 'chunk' => UploadedFile::fake()->createWithContent('chunk.part', 'hello')], ['Accept' => 'application/json'])->assertOk();
        $id = $this->postJson($upload['complete_url'])->assertOk()->json('file_id');

        $this->assertSame('hello', $this->get($this->url('files.download', $id))->assertOk()->streamedContent());
    }

    public function test_files_with_hindi_or_percent_names_can_be_viewed(): void
    {
        $this->allow('view_files');
        foreach (['रिपोर्ट.pdf', '50% done.pdf', '日本.pdf'] as $name) {
            $file = $this->storedFile($name);
            $disposition = $this->get($this->url('files.view', $file))->assertOk()->headers->get('Content-Disposition');
            $this->assertStringContainsString("filename*=utf-8''".rawurlencode($name), $disposition);
        }
    }

    public function test_a_record_whose_file_is_missing_can_be_deleted(): void
    {
        $this->allow('view_files', 'manage_files');
        $files = [$this->storedFile('a.pdf'), $this->storedFile('b.pdf'), $this->storedFile('c.pdf')];
        Storage::disk('private')->delete([$files[0]->storage_path, $files[1]->storage_path]);

        $this->deleteJson($this->url('files.destroy', $files[0]))->assertOk();
        $this->deleteJson($this->url('files.destroy-bulk'), ['file_ids' => [$files[1]->getKey(), $files[2]->getKey()]])
            ->assertOk()->assertJson(['message' => '2 files deleted successfully.']);

        $this->assertSame(0, $this->category->files()->count());
        $this->assertSame([], Storage::disk('private')->allFiles());
        $this->deleteJson($this->url('destroy'))->assertOk();
    }

    public function test_an_abandoned_upload_stops_reserving_space_and_is_pruned(): void
    {
        $this->allow('view_files', 'upload_files');
        $id = $this->startUpload()->assertOk()->json('upload_id');
        // Larger than any disk, so while it counts as active nothing else can start
        DriveUploadSession::whereKey($id)->update(['original_file_size' => 2 ** 55]);
        $this->startUpload()->assertStatus(422);

        $this->travel(2)->hours();
        $this->startUpload()->assertOk();

        Storage::disk('private')->put('drive_upload_chunks/'.$id.'/000000.part', 'x');
        Storage::disk('private')->put('drive_upload_assembly/new.tmp', 'x');
        Storage::disk('private')->put('drive_upload_assembly/old.tmp', 'x');
        touch(Storage::disk('private')->path('drive_upload_assembly/old.tmp'), now()->addDay()->subHours(30)->getTimestamp());
        touch(Storage::disk('private')->path('drive_upload_assembly/new.tmp'), now()->addDay()->getTimestamp());
        $this->travel(1)->days();
        $this->artisan('filesdrive:prune-uploads')->assertSuccessful();

        $this->assertFalse(DriveUploadSession::whereKey($id)->exists());
        $this->assertSame(['drive_upload_assembly/new.tmp'], Storage::disk('private')->allFiles());
        $this->assertTrue(collect(app(Schedule::class)->events())->contains(fn ($event) => str_contains($event->command, 'filesdrive:prune-uploads')));
    }
}
