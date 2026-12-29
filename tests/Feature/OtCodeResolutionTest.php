<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Pins the identity rules behind the OT code shown outside FC (PR #416 review F-005): the
 * header code belongs only to a trainee (category S) login, and a trainee's chat label carries it.
 */
class OtCodeResolutionTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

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

    private function login(string $category, int $studentPk): User
    {
        return User::findOrFail(DB::table('user_credentials')->insertGetId([
            'user_name' => 'otc-'.strtolower($category).'-'.bin2hex(random_bytes(4)),
            'user_category' => $category,
            'user_id' => $studentPk,
        ]));
    }
}
