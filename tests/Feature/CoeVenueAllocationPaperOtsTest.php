<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\COE\ResultMarksService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Map Seating Plan lists, per paper, only the OTs given to its faculty at drive setup
 * (tester 2026-12-22: the whole course was offered). Runs on the dev DB; skips without a fit drive.
 */
class CoeVenueAllocationPaperOtsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_map_seating_plan_offers_only_the_ots_given_to_the_papers_faculty(): void
    {
        $admin = User::role('Super Admin')->first();
        if ($admin === null) {
            $this->markTestSkipped('No Super Admin.');
        }
        $this->actingAs($admin);

        $rms = app(ResultMarksService::class);
        $driveIds = DB::table('examination_drive_component_maps')->whereNotNull('faculty_codes')
            ->orderByDesc('examination_drive_id')->distinct()->limit(30)->pluck('examination_drive_id');

        foreach ($driveIds as $driveId) {
            $res = $this->getJson(route('admin.coe.venue-allocation.drive', $driveId));
            if ($res->status() !== 200) {
                continue;
            }
            $narrowed = 0;
            $union = [];
            foreach ($res->json('subjects') as $subject) {
                foreach ($subject['components'] as $c) {
                    $paper = $rms->paperStudents($c['id']);
                    $this->assertSame($paper === null ? null : array_values($paper), $c['only'] ?? null, 'Paper '.$c['id']);
                    $union = $paper === null ? null : ($union === null ? null : array_merge($union, $paper));
                    $narrowed += $paper === null ? 0 : 1;
                }
            }
            if ($narrowed === 0) {
                continue;
            }
            if ($union !== null) {
                // OT Count / the picker's list = the OTs some paper of the drive seats.
                $this->assertSame(count(array_unique($union)), $res->json('ot_count'));
                $this->assertEqualsCanonicalizing(array_values(array_unique($union)), array_column($res->json('ots'), 'pk'));
            }

            return;
        }
        $this->markTestSkipped('No mappable drive whose paper gives its faculty OT codes.');
    }
}
