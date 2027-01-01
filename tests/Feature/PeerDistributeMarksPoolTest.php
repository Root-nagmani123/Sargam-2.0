<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\PeerEvaluationController;
use App\Models\PeerColumn;
use App\Support\PeerEvaluationForm;
use App\Support\PeerGroupSource;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Distribute Marks: the group's buffer_marks is a PER-PEER pool - for each peer,
 * the marks one OT gives across the Distribute Marks criteria add up to at most
 * the pool. It used to be one budget across every peer, which a 158-peer house
 * group with a 100-mark pool could not fill.
 *
 * Runs on the dev MySQL database (the member-to-login join carries a MySQL
 * COLLATE clause) inside a transaction, against the first group that has two
 * members with logins.
 */
class PeerDistributeMarksPoolTest extends TestCase
{
    use DatabaseTransactions;

    private object $group;
    private object $evaluator;
    private array $peers;
    private array $columns;

    protected function setUp(): void
    {
        parent::setUp();

        $members = DB::table('peer_group_members')
            ->join('user_credentials', fn ($j) => $j->whereRaw(PeerGroupSource::EVALUATOR_JOIN))
            ->where('peer_group_members.user_id', '<>', '')
            ->orderBy('peer_group_members.group_id')
            ->get(['peer_group_members.id', 'peer_group_members.group_id', 'user_credentials.pk']);

        $groupId = $members->groupBy('group_id')->first(fn ($rows) => $rows->count() >= 2)?->first()->group_id;

        if (! $groupId) {
            $this->markTestSkipped('No peer group with two linked members on this database.');
        }

        DB::table('peer_groups')->where('id', $groupId)->update(['buffer_marks' => 100, 'is_form_active' => 1]);
        $this->group = DB::table('peer_groups')->where('id', $groupId)->first();
        $this->evaluator = $members->where('group_id', $groupId)->first();

        // Only the two Distribute Marks criteria below are on the form.
        DB::table('peer_columns')->where('group_id', $groupId)->update(['is_visible' => 0]);
        foreach (['Teamwork', 'Leadership'] as $name) {
            $this->columns[] = DB::table('peer_columns')->insertGetId([
                'column_name' => $name, 'max_marks' => 10, 'has_remarks' => 0,
                'evaluation_type' => PeerColumn::TYPE_DISTRIBUTE_MARKS, 'is_visible' => 1,
                'group_id' => $groupId, 'course_id' => $this->group->course_id, 'event_id' => $this->group->event_id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // No reflection questions: a required one would refuse these marks-only submissions.
        DB::table('peer_reflection_fields')
            ->whereIn('id', PeerEvaluationForm::reflectionFieldsFor($this->group)->pluck('id'))
            ->update(['is_active' => 0]);

        $this->peers = DB::table('peer_group_members')->where('group_id', $groupId)
            ->where('id', '<>', $this->evaluator->id)->pluck('id')->all();

        DB::table('peer_scores')->where('group_id', $groupId)->where('evaluator_id', $this->evaluator->pk)->delete();
        Auth::loginUsingId($this->evaluator->pk);
    }

    private function submit(array $scores)
    {
        $request = Request::create('/peer/store', 'POST', ['group_id' => $this->group->id, 'scores' => $scores]);
        $request->setLaravelSession($this->app['session.store']);
        $this->app->instance('request', $request);

        app(PeerEvaluationController::class)->store($request);

        return session('error');
    }

    private function saved(): int
    {
        return DB::table('peer_scores')
            ->where('group_id', $this->group->id)->where('evaluator_id', $this->evaluator->pk)->count();
    }

    public function test_every_peer_can_be_scored_even_when_the_total_far_exceeds_the_pool(): void
    {
        $scores = [];
        foreach ($this->peers as $peer) {
            $scores[$peer] = [$this->columns[0] => 40, $this->columns[1] => 60];   // exactly 100 per peer
        }

        $this->assertNull($this->submit($scores));
        $this->assertSame(count($this->peers) * 2, $this->saved());
    }

    public function test_one_peer_over_the_pool_is_refused_and_named(): void
    {
        $scores = [$this->peers[0] => [$this->columns[0] => 60, $this->columns[1] => 50]];

        $error = $this->submit($scores);

        $this->assertStringContainsString('add up to 110', (string) $error);
        $this->assertStringContainsString('the most one peer can get is 100', (string) $error);
        $this->assertSame(0, $this->saved());
    }

    public function test_thirds_that_round_to_the_pool_are_not_over(): void
    {
        // 33.33 + 66.67 = 100 after float noise.
        $this->assertNull($this->submit([$this->peers[0] => [$this->columns[0] => 33.33, $this->columns[1] => 66.67]]));
    }
}
