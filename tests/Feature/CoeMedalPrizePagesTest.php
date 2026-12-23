<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * COE › Medal & Prize Management (design pages, 2026-12-23): COE pages need coe_medal_prize, the
 * section pages coe_section_nominations (or coe_medal_prize), and each page renders its Figma screen.
 * Development database, in a transaction.
 */
class CoeMedalPrizePagesTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::where('user_category', '!=', 'S')->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Super Admin'))->first();
        if (! $user) {
            $this->markTestSkipped('Needs a non-Super-Admin user.');
        }
        $this->user = $user;
        $role = Role::create(['name' => 'ZZ Medal Test '.uniqid(), 'guard_name' => 'web']);
        $user->syncRoles([$role]);
        $user->syncPermissions([]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function grant(string $permission): void
    {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        $this->user->roles->first()->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->user->refresh();
    }

    private function page(string $route, array $query = [])
    {
        return $this->actingAs($this->user)->get(route('admin.coe.medal-prize.'.$route, $query));
    }

    public function test_without_a_permission_every_page_is_refused(): void
    {
        foreach (['drives', 'review', 'winners', 'award-master', 'nominations', 'published'] as $route) {
            $this->page($route)->assertForbidden();
        }
    }

    public function test_a_section_sees_its_pages_but_not_the_coes(): void
    {
        $this->grant('coe_section_nominations');

        $this->page('nominations')->assertOk()->assertSee('Section Nominations – Training Induction')
            ->assertSee('Director’s Gold Medal &amp; Certificate – Riding', false)->assertSee('Send nominations to COE?');
        $this->page('nominations', ['section' => 'crs'])->assertOk()->assertSee('Section Nominations – CRS')
            ->assertSeeInOrder(['Vikas Rao', 'Sneha Pillai', 'Karan Bhatia'])->assertSee('Send nomination to COE?');
        $this->page('published', ['section' => 'crs'])->assertOk()->assertSee('Published Lists – CRS')->assertSee('CRS award winners');
        $this->page('published')->assertOk()->assertSee('Training Induction award winners');

        foreach (['drives', 'review', 'winners', 'award-master'] as $route) {
            $this->page($route)->assertForbidden();
        }
    }

    public function test_the_coe_sees_every_page(): void
    {
        $this->grant('coe_medal_prize');

        $this->page('drives')->assertOk()->assertSee('Create Award Drive')
            ->assertSeeInOrder(['Prize Distribution – 101st FC', 'Prize Distribution – IAS Phase-II', 'Prize Distribution – IAS Phase-I'])
            ->assertSee(route('admin.coe.medal-prize.review'));
        $this->page('review')->assertOk()->assertSee('Generate List of Prize Winners')->assertSee('Return nomination to Training Induction')
            ->assertSee('data-by="ti"', false);
        $this->page('winners')->assertOk()->assertSee('LIST OF PRIZE WINNERS')->assertSee('List of Prize Winners published')
            ->assertSee('To be announced');
        $this->page('nominations')->assertOk();
        $this->page('published')->assertOk();
    }

    public function test_award_master_lists_each_course_types_awards_as_the_drives_count_them(): void
    {
        $this->grant('coe_medal_prize');

        // The drive frames say FC 18 (6 COE + 12 Training Induction), Phase-I 6, Phase-II 8 (one CRS award).
        $this->page('award-master')->assertOk()->assertSee('Add Award')
            ->assertSee('FC 18 · Phase-I 6 · Phase-II 8')
            ->assertSeeInOrder(['Foundation Course (18)', 'IAS Phase-I (6)', 'IAS Phase-II (8)'])
            ->assertSee('B.N. Yugandhar CRS Award')->assertSee('data-mp-coe-only', false);
        $this->page('drives')->assertSee(route('admin.coe.medal-prize.award-master'));
    }
}
