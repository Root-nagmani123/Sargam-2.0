<?php

namespace Tests\Feature;

use App\Models\IssueLogManagement;
use App\Models\IssueLogStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The complaint detail page shows the location the complainant picked.
 *
 * Hostel (H) and Residential (R) complaints both save into
 * issue_log_hostel_map, but the ids there point at different masters:
 *   H: building = hostel_building_master.pk, floor = hostel_building_floor_map.pk
 *   R: building = estate_block_master.pk,    floor = estate_unit_sub_type_master.pk
 * The page must show the names from the right master, and must still open
 * when a complaint has no location row at all (it used to throw on
 * "Unknown column h.hostel_name").
 *
 * Runs against the real configured database inside a transaction that is
 * always rolled back, and skips when the database or the master rows it needs
 * are missing — the same convention as IssueNodalFormAndShowIdentityTest.
 */
class IssueShowLocationTest extends TestCase
{
    private bool $inTransaction = false;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('IssueShowLocationTest needs the application database');
        }

        DB::beginTransaction();
        $this->inTransaction = true;

        // A non-admin complainant: show() lets the complainant see their own complaint.
        $this->actor = User::query()
            ->whereNotNull('user_id')
            ->whereIn('user_id', fn ($q) => $q->select('pk')->from('employee_master'))
            ->whereNotIn('pk', fn ($q) => $q->select('model_id')
                ->from('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->whereIn('roles.name', ['Super Admin', 'SuperAdmin', 'Admin']))
            ->first()
            ?? $this->skip('No non-admin user_credentials row mapped to employee_master.');
    }

    protected function tearDown(): void
    {
        if ($this->inTransaction) {
            DB::rollBack();
            $this->inTransaction = false;
        }

        parent::tearDown();
    }

    private function skip(string $why): never
    {
        $this->markTestSkipped($why);
    }

    /** A complaint raised by the actor, optionally with an issue_log_hostel_map row. */
    private function complaint(string $location, ?array $map): IssueLogManagement
    {
        $issue = IssueLogManagement::create([
            'issue_category_master_pk' => DB::table('issue_category_master')->value('pk'),
            'description' => 'PR419 location probe',
            'issue_status' => IssueLogManagement::STATUS_REPORTED,
            'location' => $location,
            'created_by' => $this->actor->user_id,
            'issue_logger' => $this->actor->user_id,
            'created_date' => now(),
        ]);
        IssueLogStatus::create([
            'issue_log_management_pk' => $issue->pk,
            'issue_date' => now(),
            'created_by' => $this->actor->user_id,
            'issue_status' => IssueLogManagement::STATUS_REPORTED,
        ]);

        if ($map !== null) {
            DB::table('issue_log_hostel_map')->insert(array_merge(
                ['issue_log_management_pk' => $issue->pk],
                $map
            ));
        }

        return $issue;
    }

    /** @return array<string, string> label => value, from the Location Details card only */
    private function locationFacts(IssueLogManagement $issue): array
    {
        $html = $this->actingAs($this->actor)
            ->get(route('admin.issue-management.show', $issue->pk))
            ->assertOk()
            ->getContent();

        $start = strpos($html, 'Location Details</h3>');
        $this->assertNotFalse($start, 'the page has no Location Details card');
        $card = substr($html, $start);
        $next = strpos($card, '<h3', 10);
        if ($next !== false) {
            $card = substr($card, 0, $next);
        }

        preg_match_all(
            '~ic-fact__label">([^<]*)</span>\s*<span class="ic-fact__value">([^<]*)</span>~',
            $card,
            $m,
            PREG_SET_ORDER
        );

        $facts = [];
        foreach ($m as [, $label, $value]) {
            $facts[html_entity_decode(trim($label), ENT_QUOTES)] = html_entity_decode(trim($value), ENT_QUOTES);
        }

        return $facts;
    }

    public function test_hostel_complaint_shows_the_hostel_and_the_floor_name_not_the_floor_id(): void
    {
        $floor = DB::table('hostel_building_floor_map as f')
            ->join('hostel_building_master as b', 'b.pk', '=', 'f.hostel_building_master_pk')
            ->whereNotNull('f.floor_name')->where('f.floor_name', '!=', '')
            ->whereRaw('f.floor_name <> CAST(f.pk AS CHAR)')
            ->whereNotNull('b.building_name')->where('b.building_name', '!=', '')
            ->select('f.pk', 'f.floor_name', 'b.pk as building_pk', 'b.building_name')
            ->first()
            ?? $this->skip('Needs a hostel floor whose name differs from its id.');

        $issue = $this->complaint('H', [
            'hostel_building_master_pk' => $floor->building_pk,
            'floor_name' => (string) $floor->pk,
            'room_name' => 'PR419-H1',
        ]);

        $facts = $this->locationFacts($issue);

        $this->assertSame(trim($floor->building_name), $facts['Hostel Name'] ?? null);
        $this->assertSame((string) $floor->floor_name, $facts['Floor'] ?? null, 'the floor id was shown instead of its name');
        $this->assertSame('PR419-H1', $facts['Room'] ?? null);
        $this->assertSame('Hostel', $facts['Location'] ?? null);
    }

    public function test_hostel_floor_id_of_another_building_is_shown_as_saved(): void
    {
        $floor = DB::table('hostel_building_floor_map')->whereNotNull('hostel_building_master_pk')
            ->select('pk', 'hostel_building_master_pk')->first()
            ?? $this->skip('Needs a hostel floor.');
        $otherBuilding = DB::table('hostel_building_master')
            ->where('pk', '!=', $floor->hostel_building_master_pk)
            ->value('pk')
            ?? $this->skip('Needs a second hostel building.');

        $issue = $this->complaint('H', [
            'hostel_building_master_pk' => $otherBuilding,
            'floor_name' => (string) $floor->pk,
            'room_name' => '',
        ]);

        $facts = $this->locationFacts($issue);

        // The floor id is not a floor of the saved building, so it is not renamed.
        $this->assertSame((string) $floor->pk, $facts['Floor'] ?? null);
        $this->assertSame('N/A', $facts['Room'] ?? null);
    }

    public function test_residential_complaint_shows_the_estate_block_and_unit_type_not_their_ids(): void
    {
        $house = DB::table('estate_house_master as j')
            ->join('estate_block_master as h', 'h.pk', '=', 'j.estate_block_master_pk')
            ->join('estate_unit_sub_type_master as u', 'u.pk', '=', 'j.estate_unit_sub_type_master_pk')
            ->whereNotNull('h.block_name')->where('h.block_name', '!=', '')
            ->whereNotNull('u.unit_sub_type')->where('u.unit_sub_type', '!=', '')
            ->select('h.pk as block_pk', 'h.block_name', 'u.pk as sub_type_pk', 'u.unit_sub_type', 'j.house_no')
            ->first()
            ?? $this->skip('Needs an estate house with a named block and unit sub-type.');

        $issue = $this->complaint('R', [
            'hostel_building_master_pk' => $house->block_pk,
            'floor_name' => (string) $house->sub_type_pk,
            'room_name' => 'PR419-R1',
        ]);

        $facts = $this->locationFacts($issue);

        $this->assertArrayNotHasKey('Hostel Name', $facts, 'a residential complaint was labelled as a hostel');
        $this->assertSame(trim($house->block_name), $facts['Residential Block'] ?? null);
        $this->assertSame(trim($house->unit_sub_type), $facts['Floor'] ?? null, 'the unit sub-type id was shown instead of its name');
        $this->assertSame('PR419-R1', $facts['Room'] ?? null);
        $this->assertSame('Residential', $facts['Location'] ?? null);

        // The block id must not be looked up as a hostel.
        $hostelWithSamePk = DB::table('hostel_building_master')->where('pk', $house->block_pk)->value('building_name');
        if (filled($hostelWithSamePk) && trim($hostelWithSamePk) !== trim($house->block_name)) {
            $this->assertNotContains(trim($hostelWithSamePk), $facts, 'the estate block id was resolved against hostel_building_master');
        }
    }

    public function test_hostel_and_residential_complaints_with_no_location_row_still_open(): void
    {
        foreach (['H' => 'Hostel', 'R' => 'Residential'] as $code => $label) {
            $issue = $this->complaint($code, null);

            $facts = $this->locationFacts($issue);

            $this->assertSame('N/A', $facts['Floor'] ?? null, "$code complaint with no location row");
            $this->assertSame('N/A', $facts['Room'] ?? null, "$code complaint with no location row");
            $this->assertSame($label, $facts['Location'] ?? null);
        }
    }
}
