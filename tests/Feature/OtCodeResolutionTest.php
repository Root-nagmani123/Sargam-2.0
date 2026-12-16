<?php

namespace Tests\Feature;

use App\DataTables\FC\FcFormOverviewDataTable;
use App\Models\FC\FcForm;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Pins the identity rules behind the OT code helpers (PR #416 review F-005):
 * the code is read only through a trainee (category S) login, an FC report id
 * that is also a roster pk resolves roster-first, and the id lookup used on the
 * single-trainee pages agrees with the code the report grid shows.
 */
class OtCodeResolutionTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    public function test_the_code_is_read_only_through_a_trainee_login(): void
    {
        $student = $this->student('Z901');
        $trainee = $this->login('S', $student);
        // A staff login whose user_id happens to equal the trainee's student_master pk.
        $staff = $this->login('E', $student);

        $this->assertSame('Z901', $this->codeForUsername($trainee->user_name));
        $this->assertNull($this->codeForUsername($staff->user_name));
        $this->assertNull($this->codeForUsername('otc-nobody-'.bin2hex(random_bytes(4))));
    }

    public function test_the_header_code_belongs_only_to_the_trainee_login(): void
    {
        $student = $this->student('Z902');
        $trainee = $this->login('S', $student);
        $staff = $this->login('E', $student);

        $this->actingAs($trainee);
        $this->assertSame('Z902', auth_ot_code());

        $this->actingAs($staff);
        $this->assertNull(auth_ot_code());
    }

    public function test_an_id_that_is_also_a_roster_pk_does_not_take_a_strangers_code(): void
    {
        $id = $this->idFreeInBothIdSpaces();

        // A coded trainee whose login pk is $id.
        $stranger = $this->login('S', $this->student('Z903'), $id);
        $this->assertSame('Z903', fc_report_ot_code_for_id($id), 'control: a credentials pk alone reads that login');

        // An unmigrated registrant whose roster pk is the same number, with no login of their own.
        DB::table('fc_registration_master')->insert([
            'pk' => $id,
            'user_id' => 'otc-roster-'.bin2hex(random_bytes(4)),
            'contact_no' => '9000000416',
        ]);
        DB::table('student_master_firsts')->insert(['user_id' => $id, 'mobile_no' => '9000000416']);

        $this->assertNull(fc_report_ot_code_for_id($id), 'the roster person has no login, so no code; '.$stranger->user_name.' is someone else');
    }

    public function test_the_id_lookup_agrees_with_the_report_grid(): void
    {
        $form = FcForm::query()->orderByDesc('id')->get()
            ->first(fn (FcForm $f) => DB::table($f->trackerStorageTable())->where('form_id', $f->id)->exists());
        if (! $form) {
            $this->markTestSkipped('no FC form with registrations');
        }

        $rows = (new FcFormOverviewDataTable($form))->query()->get();
        $this->assertNotEmpty($rows);

        foreach ($rows as $row) {
            $this->assertSame(
                $row->ot_code,
                fc_report_ot_code_for_id($row->route_user_id),
                "form {$form->id}, route id {$row->route_user_id}"
            );
        }
    }

    public function test_a_trainee_chat_label_carries_the_code(): void
    {
        $coded = $this->student('Z904', 'Asha Rao');
        $uncoded = $this->student(null, 'Ravi Das');

        $this->assertSame(
            ['display_name' => 'Asha Rao · Z904', 'role_name' => 'Officer Trainee'],
            resolve_chat_sender_identity($coded, 's')
        );
        $this->assertSame('Ravi Das', resolve_chat_sender_identity($uncoded, 's')['display_name']);
    }

    private function student(?string $code, string $name = 'OT Code Probe'): int
    {
        return (int) DB::table('student_master')->insertGetId([
            'user_id' => 'otc-'.bin2hex(random_bytes(6)), // UNIQUE, defaults to ''
            'display_name' => $name,
            'first_name' => $name,
            'generated_OT_code' => $code,
            'service_master_pk' => (int) DB::table('service_master')->min('pk'),
        ]);
    }

    private function login(string $category, int $studentPk, ?int $pk = null): User
    {
        $row = [
            'user_name' => 'otc-'.strtolower($category).'-'.bin2hex(random_bytes(4)),
            'user_category' => $category,
            'user_id' => $studentPk,
        ];
        if ($pk !== null) {
            $row['pk'] = $pk;
        }

        return User::findOrFail(DB::table('user_credentials')->insertGetId($row));
    }

    private function codeForUsername(string $username): ?string
    {
        return DB::selectOne('SELECT '.fc_report_ot_code_sql('?').' AS c', [$username])->c;
    }

    /**
     * A number that is neither a login pk, a roster pk nor an FC user key, and that an explicit
     * insert cannot push AUTO_INCREMENT past (a rollback does not undo that): a gap below both
     * tables' highest pk, else a value above both highest pks but below both counters.
     */
    private function idFreeInBothIdSpaces(): int
    {
        $free = fn (int $n) => ! DB::table('user_credentials')->where('pk', $n)->exists()
            && ! DB::table('fc_registration_master')->where('pk', $n)->exists()
            && ! DB::table('student_master_firsts')->where('user_id', $n)->exists();

        $maxUc = (int) DB::table('user_credentials')->max('pk');
        $maxFrm = (int) DB::table('fc_registration_master')->max('pk');

        for ($n = min($maxUc, $maxFrm, 1000) - 1; $n > 0; $n--) {
            if ($free($n)) {
                return $n;
            }
        }

        // information_schema may report an older counter; counters only grow, so that is safe.
        $counter = (int) DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', DB::raw('DATABASE()'))
            ->whereIn('TABLE_NAME', ['user_credentials', 'fc_registration_master'])
            ->min('AUTO_INCREMENT');
        for ($n = max($maxUc, $maxFrm) + 1; $n < $counter && $n < max($maxUc, $maxFrm) + 1000; $n++) {
            if ($free($n)) {
                return $n;
            }
        }

        $this->markTestSkipped('no id free in both id spaces that leaves AUTO_INCREMENT alone');
    }
}
