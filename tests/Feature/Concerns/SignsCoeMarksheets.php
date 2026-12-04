<?php

namespace Tests\Feature\Concerns;

use App\Models\COE\SignatureMaster;
use App\Models\User;
use App\Services\COE\MarksheetService;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Marksheet signers for the COE tests. Since 2026-12-04 a login signs only with its own
 * Active Signature Master row (employee_master_pk = its user_id), so a signer here is a staff
 * login given such a row. Roles play no part; the screen's permission comes through a test
 * role. Everything is rolled back with the test's transaction.
 */
trait SignsCoeMarksheets
{
    /** Role the signers get the screen's permission through (created in the test's transaction). */
    private const TEST_ROLE = 'COE Marksheet Test Signer';

    /** An image path of an existing signature that is on the disk (the rows made here reuse it). */
    protected function signatureImage(): string
    {
        if (! SignatureMaster::hasPersonColumn()) {
            $this->markTestSkipped('Needs the coe_signature_master.employee_master_pk migration.');
        }
        $disk = Storage::disk(SignatureMaster::DISK);
        foreach (SignatureMaster::orderByDesc('active_inactive')->orderBy('pk')->pluck('signature_path') as $path) {
            if ($path && $disk->exists($path)) {
                return $path;
            }
        }
        $this->markTestSkipped('Needs a Signature Master row whose image is on the disk.');
    }

    /**
     * The $nth staff login (not an OT, not Super Admin) with no Active signature of its own,
     * able to open Marksheet Generation; with $signatory (UDC / AAO / COE), given its own
     * Active Signature Master row of that designation.
     */
    protected function signer(?string $signatory, int $nth = 0): User
    {
        $assigned = SignatureMaster::where('active_inactive', 1)->whereNotNull('employee_master_pk')->pluck('employee_master_pk')->all();
        $user = User::query()
            ->where(fn ($q) => $q->whereNull('user_category')->orWhere('user_category', '<>', 'S'))
            ->whereNotNull('user_id')->where('user_id', '>', 0)
            ->whereNotIn('user_id', $assigned ?: [0])
            // Not Super Admin, and not a signer handed out earlier in this test.
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['Super Admin', self::TEST_ROLE]))
            ->orderBy('pk')->skip($nth)->first()
            ?? $this->markTestSkipped('Needs staff logins without a signature of their own.');

        // Through a role: the dev database keys model_has_permissions on permission_id
        // alone, so a permission can be given directly to one user only.
        Permission::firstOrCreate(['name' => 'coe_marksheet_generation', 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => self::TEST_ROLE, 'guard_name' => 'web']);
        if (! $role->hasPermissionTo('coe_marksheet_generation')) {
            $role->givePermissionTo('coe_marksheet_generation');
        }
        $user->assignRole($role);

        if ($signatory !== null) {
            $this->giveSignature($user, $signatory);
        }

        return $user->fresh();
    }

    /** Gives $user their own Active Signature Master row of $signatory (UDC / AAO / COE). */
    protected function giveSignature(User $user, string $signatory, ?string $path = null): SignatureMaster
    {
        $row = new SignatureMaster([
            'designation_name' => MarksheetService::designationNamesOf($signatory)[0],
            'person_name' => 'Test '.$signatory.' '.$user->user_id,
            'employee_master_pk' => (int) $user->user_id,
            'signature_path' => $path ?? $this->signatureImage(),
            'active_inactive' => 1,
        ]);
        $row->created_date = now();
        $row->save();

        return $row;
    }
}
