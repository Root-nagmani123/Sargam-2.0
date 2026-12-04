<?php

namespace Tests\Feature;

use App\Models\COE\Marksheet;
use App\Models\User;
use App\Services\COE\MarksheetService;
use App\Models\COE\SignatureMaster;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\Feature\Concerns\SignsCoeMarksheets;
use Tests\TestCase;

/**
 * COE marksheets are signed one by one with Verify, in order: the UDC, then the
 * AAO, then the COE, which publishes the marksheet. Only a person assigned in
 * Signature Master signs, with their own signature (2026-12-04; roles don't count).
 * Development database, in a transaction.
 */
class CoeMarksheetSigningFlowTest extends TestCase
{
    use DatabaseTransactions;
    use SignsCoeMarksheets;

    /** A Generated marksheet nobody has signed yet. */
    private function unsigned(): array
    {
        if (! MarksheetService::signingEnabled()) {
            $this->markTestSkipped('Needs the coe_marksheets table with its signed column.');
        }
        $this->signatureImage();   // skips when no signature image is on the disk
        foreach (['active', 'archived'] as $scope) {
            foreach (app(MarksheetService::class)->rows($scope) as $row) {
                if (! $row['published'] && empty($row['signatures'])) {
                    return $row;
                }
            }
        }
        $this->markTestSkipped('Needs a Generated marksheet nobody has signed.');
    }

    private function verify(User $user, array $row)
    {
        return $this->actingAs($user)->postJson(route('admin.coe.marksheet-generation.publish'), ['sheet' => $row['sheet_key'], 'ots' => [$row['code']]]);
    }

    private function record(array $row): Marksheet
    {
        return Marksheet::where('examination_drive_id', (int) $row['sheet_key'])->where('student_master_pk', (int) $row['code'])->first();
    }

    /** The marksheet's Status column as Marksheet Generation lists it now. */
    private function status(array $row): string
    {
        return app(MarksheetService::class)->find($row['sheet_key'], $row['code'])['status'];
    }

    public function test_udc_then_aao_then_coe_sign_and_the_coe_publishes(): void
    {
        $row = $this->unsigned();
        $this->assertSame('Generated', $this->status($row));

        $udc = $this->signer('UDC', 0);
        $this->verify($udc, $row)->assertOk()->assertJsonPath('signed', 1)->assertJsonPath('published', 0);
        $this->assertSame(['UDC'], array_keys($this->record($row)->signed));
        $this->assertFalse($this->record($row)->isPublished());
        $this->assertSame('Verified by UDC', $this->status($row));

        // Signing twice changes nothing, and the UDC no longer gets Verify on it.
        $this->verify($udc, $row)->assertOk()->assertJsonPath('signed', 0);
        $listed = collect([[], ['scope' => 'archived']])
            ->flatMap(fn ($q) => $this->actingAs($udc)->get(route('admin.coe.marksheet-generation.index', $q))->viewData('rows'))
            ->firstWhere('code', $row['code']);
        if ($listed) {
            $this->assertFalse($listed['can_verify']);
        }

        // The UDC took one of the free users, so the next one is now the first.
        $this->verify($this->signer('AAO', 0), $row)->assertOk()->assertJsonPath('signed', 1)->assertJsonPath('published', 0);
        $this->assertEqualsCanonicalizing(['UDC', 'AAO'], array_keys($this->record($row)->signed));
        $this->assertSame('Verified by AAO', $this->status($row));

        $this->verify($this->signer('COE', 0), $row)->assertOk()->assertJsonPath('published', 1);
        $record = $this->record($row);
        $this->assertTrue($record->isPublished());
        $this->assertSame('Published', $this->status($row));
        $this->assertEqualsCanonicalizing(['UDC', 'AAO', 'COE'], array_keys($record->snapshot['signatures']));
    }

    public function test_the_next_signer_is_told_when_marksheets_are_ready_for_them(): void
    {
        $row = $this->unsigned();
        $bells = fn (User $to) => \App\Models\Notification::where('receiver_user_id', $to->user_id)
            ->where('type', MarksheetService::NOTIFY_TYPE)->where('module_name', MarksheetService::NOTIFY_MODULE);

        $udc = $this->signer('UDC', 0);
        $aao = $this->signer('AAO', 0);
        $coe = $this->signer('COE', 0);
        $this->assertSame(0, $bells($aao)->count());

        // UDC verifies: every AAO is told (not the COE yet), naming the OT; it opens Marksheet Generation.
        $this->verify($udc, $row)->assertOk()->assertJsonPath('signed', 1);
        $bell = $bells($aao)->latest('pk')->first();
        $this->assertNotNull($bell);
        $this->assertSame('Marksheets Ready for AAO Verification', $bell->title);
        $this->assertStringContainsString('(UDC) verified 1 marksheet', $bell->message);
        $this->assertStringContainsString(\App\Services\COE\CourseParticipants::plainName($row['name']), $bell->message);
        $this->assertSame((int) $row['sheet_key'], (int) $bell->reference_pk);
        $this->assertSame(0, $bells($coe)->count());
        $this->assertSame(0, $bells($udc)->count());

        // AAO verifies: the COE is told.
        $this->verify($aao, $row)->assertOk()->assertJsonPath('signed', 1);
        $this->assertSame('Marksheets Ready for COE Verification', $bells($coe)->latest('pk')->value('title'));
        $this->assertStringContainsString('(AAO) verified 1 marksheet', $bells($coe)->latest('pk')->value('message'));

        // COE verifies = published: nobody is told to verify again (the OT is told instead, tested below).
        $verifyBells = fn () => \App\Models\Notification::where('type', MarksheetService::NOTIFY_TYPE)
            ->whereIn('module_name', [MarksheetService::NOTIFY_MODULE, MarksheetService::NOTIFY_MODULE_REEXAM])->count();
        $before = $verifyBells();
        $this->verify($coe, $row)->assertOk()->assertJsonPath('published', 1);
        $this->assertSame($before, $verifyBells());

        // The bell opens Marksheet Generation.
        $this->assertSame(route('admin.coe.marksheet-generation.index'), app(\App\Services\NotificationService::class)->getRedirectUrl($bell->pk));
    }

    /** A Generated, unsigned marksheet of an OT who has a login, with that login. */
    private function unsignedWithLogin(): array
    {
        $this->unsigned();   // skips when signing cannot run here
        foreach (['active', 'archived'] as $scope) {
            foreach (app(MarksheetService::class)->rows($scope) as $row) {
                if ($row['published'] || ! empty($row['signatures'])) {
                    continue;
                }
                $ot = User::where('user_category', 'S')->where('user_id', (int) $row['code'])->first();
                if ($ot) {
                    return [$row, $ot];
                }
            }
        }
        $this->markTestSkipped('Needs a Generated marksheet of an OT with a login.');
    }

    public function test_the_ot_is_told_once_published_and_sees_only_their_published_marksheet(): void
    {
        [$row, $ot] = $this->unsignedWithLogin();
        $bells = fn () => \App\Models\Notification::where('receiver_user_id', $ot->user_id)
            ->where('type', MarksheetService::NOTIFY_TYPE)->where('module_name', MarksheetService::NOTIFY_MODULE_OT);
        $page = route('admin.coe.my-marksheet.show', ['sheet' => $row['sheet_key']]);

        // Not published yet (UDC and AAO signed): no bell, not on My Marksheet, cannot be opened.
        $this->verify($this->signer('UDC', 0), $row)->assertOk();
        $this->verify($this->signer('AAO', 0), $row)->assertOk();
        $this->assertSame(0, $bells()->count());
        $this->actingAs($ot)->get(route('admin.coe.my-marksheet.index'))->assertOk()->assertDontSee($row['number']);
        $this->actingAs($ot)->get($page)->assertNotFound();

        // The COE publishes: the OT is told, and sees and opens it (no Verify on it).
        $this->verify($this->signer('COE', 0), $row)->assertOk()->assertJsonPath('published', 1);
        $bell = $bells()->latest('pk')->first();
        $this->assertNotNull($bell);
        $this->assertSame('Marksheet Published', $bell->title);
        $this->assertStringContainsString('Open My Marksheet', $bell->message);
        $this->assertSame(route('admin.coe.my-marksheet.index'), app(\App\Services\NotificationService::class)->getRedirectUrl($bell->pk));
        $this->actingAs($ot)->get(route('admin.coe.my-marksheet.index'))->assertOk()->assertSee($row['number'])->assertSee($page, false);
        $view = $this->actingAs($ot)->get($page)->assertOk()->assertViewHas('verifying', false)->assertDontSee('id="msPublish"', false);

        // The three signatures on it load for the OT (coe_my_marksheet, given to the OT role by migration).
        if ($ot->can('coe_my_marksheet')) {
            foreach ($view->viewData('signatures') as $sig) {
                $this->actingAs($ot)->get(route('admin.coe.signature-master.file', ['signature' => $sig->pk]))->assertOk();
            }
        }
    }

    public function test_my_marksheet_is_for_ots_only_and_never_shows_another_ots(): void
    {
        // Not an OT: sent back to the dashboard; the marksheet view refuses.
        $staff = $this->signer('UDC', 0);
        $this->actingAs($staff)->get(route('admin.coe.my-marksheet.index'))->assertRedirect(route('admin.dashboard'));
        $this->actingAs($staff)->get(route('admin.coe.my-marksheet.show', ['sheet' => '1']))->assertForbidden();

        // An OT asking for a drive where they have no published marksheet gets 404, never someone else's.
        $service = app(MarksheetService::class);
        $published = collect($service->rows('active'))->merge($service->rows('archived'))->first(fn ($m) => $m['published']);
        $other = $published ? User::where('user_category', 'S')
            ->whereNotIn('user_id', collect($service->sheetRows($published['sheet_key']))->pluck('code')->map(fn ($c) => (int) $c))
            ->first() : null;
        if ($other === null) {
            $this->markTestSkipped('Needs a published marksheet and an OT login without one on that drive.');
        }
        $this->actingAs($other)->get(route('admin.coe.my-marksheet.show', ['sheet' => $published['sheet_key']]))->assertNotFound();
        $this->actingAs($other)->get(route('admin.coe.my-marksheet.index'))->assertOk()->assertDontSee($published['number']);
    }

    public function test_aao_cannot_verify_before_the_udc(): void
    {
        $row = $this->unsigned();

        $this->verify($this->signer('AAO'), $row)->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'not verified by the UDC'));
        $this->assertNull($this->record($row)->signed);
    }

    public function test_coe_cannot_verify_before_the_aao(): void
    {
        $row = $this->unsigned();

        $coe = $this->signer('COE');
        $this->verify($coe, $row)->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'not verified by the AAO'));

        // Only the UDC has signed: still not the COE's turn.
        $this->verify($this->signer('UDC'), $row)->assertOk()->assertJsonPath('signed', 1);
        $this->verify($coe, $row)->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'not verified by the AAO'));
        $this->assertSame(['UDC'], array_keys($this->record($row)->signed));
        $this->assertFalse($this->record($row)->isPublished());
    }

    public function test_a_signer_needs_their_signature_image(): void
    {
        $row = $this->unsigned();
        $udc = $this->signer(null);
        $this->giveSignature($udc, 'UDC', 'coe/signatures/missing-'.uniqid().'.png');

        $this->verify($udc, $row)->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'signature image is missing'));
        $this->assertNull($this->record($row)->signed);
    }

    public function test_someone_not_assigned_in_signature_master_cannot_verify(): void
    {
        $this->verify($this->signer(null), ['sheet_key' => '1', 'code' => '1'])
            ->assertForbidden()->assertJsonPath('message', MarksheetService::NOT_ASSIGNED);
    }

    /** Tester 2026-12-04: a UDC could verify with another UDC's signature. */
    public function test_only_the_person_assigned_in_signature_master_verifies_and_with_their_own_signature(): void
    {
        $row = $this->unsigned();

        // Holding the UDC role is not enough: no Verify, and the server refuses.
        Role::firstOrCreate(['name' => 'UDC', 'guard_name' => 'web']);
        $roleOnly = $this->signer(null);
        $roleOnly->assignRole('UDC');
        $roleOnly = $roleOnly->fresh();
        $this->assertNull(MarksheetService::signerRole($roleOnly));
        $this->verify($roleOnly, $row)->assertForbidden();
        $listed = collect([[], ['scope' => 'archived']])
            ->flatMap(fn ($q) => $this->actingAs($roleOnly)->get(route('admin.coe.marksheet-generation.index', $q))->viewData('rows'))
            ->firstWhere('code', $row['code']);
        if ($listed) {
            $this->assertFalse($listed['can_verify']);
        }

        // Two UDCs, both Active: the one who verifies puts their own signature, not the other's.
        $first = $this->signer('UDC');
        $second = $this->signer('UDC');
        $own = SignatureMaster::where('employee_master_pk', $second->user_id)->value('pk');
        $this->verify($second, $row)->assertOk()->assertJsonPath('signed', 1);
        $this->assertSame((int) $own, (int) $this->record($row)->signed['UDC']['signature']);
        $this->assertSame((int) $second->user_id, (int) $this->record($row)->signed['UDC']['by']);
        // The other UDC has nothing left to sign on it.
        $this->verify($first, $row)->assertOk()->assertJsonPath('signed', 0);

        // Deactivated: they sign nothing any more.
        SignatureMaster::where('employee_master_pk', $first->user_id)->update(['active_inactive' => 0]);
        $this->assertNull(MarksheetService::signerRole($first->fresh()));
    }

    public function test_the_ready_bell_goes_only_to_the_assigned_next_signer(): void
    {
        $row = $this->unsigned();
        $bells = fn (User $to) => \App\Models\Notification::where('receiver_user_id', $to->user_id)
            ->where('type', MarksheetService::NOTIFY_TYPE)->where('module_name', MarksheetService::NOTIFY_MODULE);

        Role::firstOrCreate(['name' => 'AAO', 'guard_name' => 'web']);
        $aaoRoleOnly = $this->signer(null);
        $aaoRoleOnly->assignRole('AAO');
        $aao = $this->signer('AAO');

        $this->verify($this->signer('UDC'), $row)->assertOk()->assertJsonPath('signed', 1);
        $this->assertSame(1, $bells($aao)->count());
        $this->assertSame(0, $bells($aaoRoleOnly)->count());
    }

    public function test_super_admin_signs_only_when_assigned(): void
    {
        $admin = User::role('Super Admin')->first() ?? $this->markTestSkipped('Needs a Super Admin.');
        if (SignatureMaster::where('active_inactive', 1)->where('employee_master_pk', MarksheetService::employeePkOf($admin) ?? 0)->exists()) {
            $this->markTestSkipped('This Super Admin has a signature of their own.');
        }

        $this->assertNull(MarksheetService::signerRole($admin));
        $this->actingAs($admin)->postJson(route('admin.coe.marksheet-generation.publish'), ['sheet' => '1', 'ots' => ['1']])->assertForbidden();
    }
}
