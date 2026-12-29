<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\GuestTaClaim\Enums\Permission;
use Modules\GuestTaClaim\Http\Controllers\ClaimController;
use Modules\GuestTaClaim\Models\Claim;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class GuestTaClaimBillPrintTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->useInMemoryDatabase();
    }

    public function test_bill_uses_claim_bank_snapshot_and_prints_amounts_to_paise(): void
    {
        $claim = $this->makeClaim();
        DB::table('faculty_master')->insert([
            'pk' => 'faculty-1',
            'bank_name' => 'Master Current Bank',
            'Account_No' => '9999999999',
            'IFSC_Code' => 'MASTER00001',
            'PAN_No' => 'MASTER1234F',
        ]);
        $this->signInWithPermission(Permission::CreateClaim);

        $bill = app(ClaimController::class)->bill($claim);
        auth()->logout();
        $html = $bill->render();

        $this->assertStringContainsString('Claim Snapshot Bank', $html);
        $this->assertStringContainsString('1234567890', $html);
        $this->assertStringContainsString('SNAP0000001', $html);
        $this->assertStringContainsString('SNAPS1234F', $html);
        $this->assertStringNotContainsString('Master Current Bank', $html);
        $this->assertStringContainsString('Honorarium (1 &times; Rs. 1,800.00)', $html);
        $this->assertSame(2, substr_count($html, 'Rs. 100.50'));
        $this->assertStringContainsString('Rs. 1,800.00</td>', $html);
        $this->assertStringContainsString('Rs. 0.00</td>', $html);
        $this->assertStringContainsString('<b>Rs. 2,001.00</b>', $html);
    }

    public function test_bill_returns_403_for_user_without_claim_visibility(): void
    {
        $claim = $this->makeClaim();
        $this->signInWithoutPermission();

        $this->assertForbidden(fn () => app(ClaimController::class)->bill($claim));
    }

    public function test_claim_detail_returns_403_for_user_without_claim_visibility(): void
    {
        $claim = $this->makeClaim();
        $this->signInWithoutPermission();

        $this->assertForbidden(fn () => app(ClaimController::class)->show($claim));
    }

    private function useInMemoryDatabase(): void
    {
        config([
            'database.default' => 'guest_ta_claim_test',
            'database.connections.guest_ta_claim_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
        ]);
        DB::purge('guest_ta_claim_test');

        $schema = Schema::connection('guest_ta_claim_test');
        $schema->create('gtc_claims', function (Blueprint $table): void {
            $table->id();
            $table->string('faculty_id')->nullable();
            $table->string('status')->nullable();
        });
        foreach ([
            'gtc_claim_sessions',
            'gtc_claim_histories',
            'gtc_claim_attachments',
            'gtc_claim_travelling_allowances',
        ] as $tableName) {
            $schema->create($tableName, function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('claim_id');
            });
        }
        $schema->create('gtc_user_permissions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('permission');
        });
        $schema->create('faculty_master', function (Blueprint $table): void {
            $table->string('pk')->primary();
            $table->string('bank_name')->nullable();
            $table->string('Account_No')->nullable();
            $table->string('IFSC_Code')->nullable();
            $table->string('PAN_No')->nullable();
        });
    }

    private function makeClaim(): Claim
    {
        DB::table('gtc_claims')->insert([
            'id' => 1,
            'faculty_id' => 'faculty-1',
            'status' => 'draft',
        ]);

        $claim = new Claim;
        $claim->forceFill([
            'id' => 1,
            'claim_no' => 'GTC-2026-001',
            'faculty_id' => 'faculty-1',
            'faculty_name' => 'Guest Speaker',
            'faculty_designation' => 'Professor',
            'faculty_official_address' => 'Academy Road',
            'bank_name' => 'Claim Snapshot Bank',
            'account_no' => '1234567890',
            'ifsc_code' => 'SNAP0000001',
            'pan_no' => 'SNAPS1234F',
            'basic_pay' => 5000,
            'course_name' => 'Leadership Workshop',
            'travel_mode' => 'Not applicable',
            'travel_fare' => '100.50',
            'local_conveyance' => '100.50',
            'da_days' => 0,
            'da_journey_days' => 0,
            'da_stay_days' => 0,
            'da_rate' => 0,
            'da_percentage' => 100,
            'da_rate_basis' => 'old',
            'sessions_taken' => 1,
            'honorarium_rate' => '1800.00',
            'honorarium_amount' => '1800.00',
            'da_amount' => '0.00',
            'total_amount' => '2001.00',
            'admissible_journey_numbers' => null,
            'higher_class_journey_numbers' => null,
            'higher_class_reimbursement_basis' => null,
        ]);

        return $claim;
    }

    private function signInWithPermission(Permission $permission): void
    {
        $this->signInWithoutPermission();
        DB::table('gtc_user_permissions')->insert([
            'user_id' => 501,
            'permission' => $permission->value,
        ]);
    }

    private function signInWithoutPermission(): void
    {
        $user = (new User)->forceFill(['pk' => 501]);
        $this->actingAs($user);
    }

    private function assertForbidden(callable $request): void
    {
        try {
            $request();
            $this->fail('Expected the claim request to be forbidden.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }
}
