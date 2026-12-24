<?php

namespace Tests\Feature;

use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\GuestTaClaim\Models\Claim;
use Modules\GuestTaClaim\Services\ClaimWorkflowService;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Route gates of the Guest TA Claim TA Bill and Accounts routes, through the HTTP kernel:
 * the TA Bill is claim.create only; Mark paid and Accounts return are acc.pay only.
 * Also checks that the payments list loads the dialogs its Paid / Return buttons open.
 */
class GuestTaClaimRouteGateTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    public function test_ta_bill_is_refused_without_any_guest_ta_claim_permission(): void
    {
        [$a1, $a2] = $this->makeClaims();

        $this->actingAs($this->login())
            ->post(route('guest-ta-claim.claims.ta-bill'), ['claim_ids' => [$a1, $a2]])
            ->assertForbidden();
    }

    public function test_ta_bill_is_refused_for_a_permission_other_than_claim_create(): void
    {
        [$a1, $a2] = $this->makeClaims();

        // cc.approve can view these claims (no coordinator, not draft), but may not bill them.
        $this->actingAs($this->login('cc.approve'))
            ->post(route('guest-ta-claim.claims.ta-bill'), ['claim_ids' => [$a1, $a2]])
            ->assertForbidden();
    }

    public function test_ta_bill_refuses_claims_from_two_courses(): void
    {
        [$a1, , $b1] = $this->makeClaims();

        $this->actingAs($this->login('claim.create'))
            ->post(route('guest-ta-claim.claims.ta-bill'), ['claim_ids' => [$a1, $b1]])
            ->assertSessionHasErrors(['claim_ids' => 'Select claims from the same course to generate a TA Bill.']);
    }

    public function test_ta_bill_downloads_a_pdf_for_claim_create(): void
    {
        [$a1, $a2] = $this->makeClaims();

        $response = $this->actingAs($this->login('claim.create'))
            ->post(route('guest-ta-claim.claims.ta-bill'), ['claim_ids' => [$a1, $a2]]);

        $response->assertOk();
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_pay_and_accounts_return_are_refused_without_acc_pay(): void
    {
        [$a1] = $this->makeClaims();

        // acc.view sees the payments list and this claim, but must not change it.
        $this->actingAs($this->login('acc.view'));
        $this->post(route('guest-ta-claim.claims.pay', $a1), ['remark' => 'test'])->assertForbidden();
        $this->post(route('guest-ta-claim.claims.accounts-return', $a1), ['remark' => 'test'])->assertForbidden();

        $this->assertSame('pending_accounts', DB::table('gtc_claims')->where('id', $a1)->value('status'));
        $this->assertNull(DB::table('gtc_claims')->where('id', $a1)->value('paid_at'));
    }

    public function test_acc_pay_can_mark_paid_and_return(): void
    {
        [$a1, $a2] = $this->makeClaims();

        $this->actingAs($this->login('acc.pay'));
        $this->post(route('guest-ta-claim.claims.pay', $a1), ['remark' => 'test'])->assertRedirect();
        $this->post(route('guest-ta-claim.claims.accounts-return', $a2), ['remark' => 'test'])->assertRedirect();

        $this->assertSame('paid', DB::table('gtc_claims')->where('id', $a1)->value('status'));
        $this->assertSame('returned', DB::table('gtc_claims')->where('id', $a2)->value('status'));
    }

    public function test_mark_paid_service_refuses_without_acc_pay_even_past_the_route(): void
    {
        [$a1] = $this->makeClaims();
        $claim = Claim::findOrFail($a1);

        try {
            app(ClaimWorkflowService::class)->markPaid($claim, $this->login('acc.view'), 1.0, null);
            $this->fail('markPaid() accepted a login without acc.pay.');
        } catch (DomainException $e) {
            $this->assertSame('You do not have permission to mark claims as paid.', $e->getMessage());
        }

        $this->assertSame('pending_accounts', DB::table('gtc_claims')->where('id', $a1)->value('status'));
    }

    public function test_payments_list_loads_the_dialogs_its_paid_and_return_buttons_open(): void
    {
        [$a1] = $this->makeClaims();
        $payUrl = e(route('guest-ta-claim.claims.pay', $a1));

        $html = $this->actingAs($this->login('acc.pay'))
            ->get(route('guest-ta-claim.payments.index'))
            ->assertOk()
            ->getContent();

        // The buttons only work through gtc.js, which opens the element whose id they name.
        $this->assertStringContainsString('data-url="'.$payUrl.'"', $html);
        $this->assertStringContainsString('data-gtc-action="gtcPayModal"', $html);
        $this->assertStringContainsString('data-gtc-action="gtcReturnModal"', $html);
        $this->assertSame(1, substr_count($html, 'id="gtcPayModal"'));
        $this->assertSame(1, substr_count($html, 'id="gtcReturnModal"'));

        // The handler is loaded by URL, not inlined unescaped.
        $scriptUrl = route('guest-ta-claim.payments.script');
        // Web servers often answer *.js URLs from disk, which would 404 this route.
        $this->assertStringEndsNotWith('.js', $scriptUrl);
        $this->assertStringContainsString('<script src="'.e($scriptUrl).'"></script>', $html);
        $this->assertStringNotContainsString("closest('[data-gtc-action]')", $html);
        $script = $this->get($scriptUrl)->assertOk();
        $this->assertStringStartsWith('application/javascript', (string) $script->headers->get('Content-Type'));
        $this->assertStringContainsString("closest('[data-gtc-action]')", $script->getContent());
    }

    public function test_payments_script_is_refused_without_a_payments_permission(): void
    {
        $this->actingAs($this->login('claim.create'))
            ->get(route('guest-ta-claim.payments.script'))
            ->assertForbidden();
    }

    public function test_ta_bill_refuses_draft_and_returned_claims(): void
    {
        [$a1, $a2] = $this->makeClaims();
        $this->actingAs($this->login('claim.create'));

        foreach (['draft', 'returned'] as $status) {
            DB::table('gtc_claims')->where('id', $a2)->update(['status' => $status]);

            $this->post(route('guest-ta-claim.claims.ta-bill'), ['claim_ids' => [$a1, $a2]])
                ->assertSessionHasErrors(['claim_ids' => 'Draft and returned claims cannot go on a TA Bill.']);
        }
    }

    public function test_ta_bill_accepts_claims_still_with_the_course_coordinator(): void
    {
        [$a1, $a2] = $this->makeClaims();
        DB::table('gtc_claims')->where('id', $a2)->update(['status' => 'pending_cc']);

        $response = $this->actingAs($this->login('claim.create'))
            ->post(route('guest-ta-claim.claims.ta-bill'), ['claim_ids' => [$a1, $a2]]);

        $response->assertOk();
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_ta_bill_refuses_more_than_the_maximum_number_of_claims(): void
    {
        [$a1] = $this->makeClaims();
        $ids = array_merge([$a1], range(PHP_INT_MAX - 100, PHP_INT_MAX - 1));

        $this->actingAs($this->login('claim.create'))
            ->post(route('guest-ta-claim.claims.ta-bill'), ['claim_ids' => $ids])
            ->assertSessionHasErrors(['claim_ids' => 'The claim ids must not have more than 100 items.']);
    }

    public function test_claims_list_course_filter_lists_one_course_without_checkboxes_on_drafts(): void
    {
        [$a1, $a2, $b1] = $this->makeClaims();
        DB::table('gtc_claims')->where('id', $a2)->update(['status' => 'draft']);

        $html = $this->actingAs($this->login('claim.create'))
            ->get(route('guest-ta-claim.claims.index', ['course' => 'test-gate-course-A']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('value="'.$a1.'"', $html);
        $this->assertStringNotContainsString('value="'.$a2.'"', $html);   // draft row: no checkbox
        $this->assertStringContainsString('Gate Test Faculty 1', $html);   // ...but the row is listed
        $this->assertStringNotContainsString('Gate Test Faculty 2', $html); // course B filtered out
        $this->assertStringContainsString('<option value="test-gate-course-A" selected>', $html);
    }

    public function test_payments_list_shows_no_paid_button_without_acc_pay(): void
    {
        [$a1] = $this->makeClaims();

        $html = $this->actingAs($this->login('acc.view'))
            ->get(route('guest-ta-claim.payments.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString(e(route('guest-ta-claim.claims.pay', $a1)), $html);
        $this->assertStringNotContainsString('data-gtc-action="gtcPayModal"', $html);
    }

    public function test_ta_bill_rejects_nested_claim_ids_without_a_server_error(): void
    {
        [$a1, $a2] = $this->makeClaims();

        $this->actingAs($this->login('claim.create'))
            ->post(route('guest-ta-claim.claims.ta-bill'), ['claim_ids' => [[$a1], [$a2]]])
            ->assertSessionHasErrors('claim_ids.0');
    }

    public function test_ta_bill_refuses_an_unknown_claim_with_a_validation_error(): void
    {
        [$a1] = $this->makeClaims();

        $this->actingAs($this->login('claim.create'))
            ->post(route('guest-ta-claim.claims.ta-bill'), ['claim_ids' => [$a1, PHP_INT_MAX]])
            ->assertSessionHasErrors(['claim_ids' => 'One or more selected claims could not be found.']);
    }

    public function test_claims_list_ignores_a_non_string_tab(): void
    {
        $this->makeClaims();

        $this->actingAs($this->login('claim.create'))
            ->get(route('guest-ta-claim.claims.index').'?tab[]=x')
            ->assertOk();
    }

    /** A real login holding no Guest TA Claim permission and not a module super admin, granted $permission. */
    private function login(?string $permission = null): User
    {
        $pk = DB::table('user_credentials')
            ->whereNotIn('pk', DB::table('gtc_user_permissions')->select('user_id'))
            ->whereNotIn('pk', config('guest-ta-claim.super_admin_ids', []))
            ->orderBy('pk')
            ->value('pk');
        if (! $pk || ! ($user = User::find($pk))) {
            $this->markTestSkipped('no login without a Guest TA Claim permission on this database');
        }

        if ($permission) {
            DB::table('gtc_user_permissions')->insert(['user_id' => $pk, 'permission' => $permission, 'granted_by' => null]);
        }

        return $user;
    }

    /** @return array{int, int, int} two pending-accounts claims of course A, one of course B */
    private function makeClaims(): array
    {
        $ids = [];
        foreach (['A', 'A', 'B'] as $i => $course) {
            $ids[] = (int) DB::table('gtc_claims')->insertGetId([
                'claim_no' => 'TEST/GATE/'.uniqid().$i,
                'status' => 'pending_accounts',
                'course_id' => 'test-gate-course-'.$course,
                'course_name' => 'Gate Test Course '.$course,
                'created_by' => 1,
                'faculty_category' => 'Academician',
                'faculty_id' => 'test-gate-faculty-'.$i,
                'faculty_name' => 'Gate Test Faculty '.$i,
                'period_from' => '2026-12-01',
                'period_to' => '2026-12-02',
                'travel_mode' => 'Not applicable',
                'total_amount' => 1000,
                'honorarium_amount' => 1000,
                'coordinator_user_id' => null,
            ]);
        }

        return $ids;
    }
}
