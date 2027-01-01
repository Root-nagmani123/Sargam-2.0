<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Registration\RegistrationImportController;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The FC registration master holds candidates' personal data. Changes made here are rolled back. */
class FcRegistrationMasterAccessTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_guest_is_sent_to_login_on_every_route(): void
    {
        foreach ($this->requests() as [$method, $uri]) {
            $response = $this->call($method, $uri);
            $this->assertTrue($response->isRedirect(route('login')), "$method $uri answered {$response->status()} to a guest");
        }
    }

    public function test_a_login_without_the_registration_master_permission_is_refused_on_every_route(): void
    {
        $this->actingAs($this->staffWithRole('dashboard'))->withSession(['user_roles' => []]);

        foreach ($this->requests() as [$method, $uri]) {
            $this->assertSame(403, $this->call($method, $uri)->status(), "$method $uri");
        }
    }

    public function test_a_holder_can_list_export_edit_and_delete(): void
    {
        $this->actingAs($this->staffWithRole('registration_master'))->withSession(['user_roles' => []]);
        $pk = DB::table('fc_registration_master')->min('pk');

        $this->get(route('admin.registration.index'))->assertOk();
        $this->get(route('admin.registration.import.form'))->assertOk();
        $this->get(route('admin.registration.edit', $pk))->assertOk();
        $this->get(route('admin.registration.export', ['format' => 'csv']))->assertOk()->assertDownload();
        $this->get(route('fc.download.template'))->assertOk();
        // No file: validation answers, so the request got past the permission check
        $this->post(route('fc.preview.upload'))->assertSessionHasErrors();
        $this->delete(route('admin.registration.delete', $pk))->assertRedirect();
        $this->assertDatabaseMissing('fc_registration_master', ['pk' => $pk]);
    }

    /** Every route of the controller, so one added later without the check fails here. */
    private function requests(): array
    {
        $requests = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->getActionName(), RegistrationImportController::class.'@'))
            ->map(fn ($route) => [$route->methods()[0], '/'.str_replace('{id}', '0', $route->uri())])
            ->values()->all();
        $this->assertGreaterThanOrEqual(13, count($requests));

        return $requests;
    }

    private function staffWithRole(string $permission): User
    {
        $user = User::where('user_category', 'E')
            ->whereNotIn('pk', DB::table('model_has_roles')->select('model_id'))->orderBy('pk')->firstOrFail();
        $role = Role::create(['name' => 'zz-fcreg-'.uniqid(), 'guard_name' => 'web']);
        $role->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        $user->assignRole($role);

        return $user->fresh();
    }
}
