<?php

namespace App\Models;

use App\Models\SidebarMenu\SidebarCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class DashboardCard extends Model
{
    protected $fillable = ['key', 'label', 'icon', 'color_class', 'sort_order'];

    /** Every role that has this card on ANY module's dashboard. */
    public function roles()
    {
        return $this->belongsToMany(Role::class, 'role_dashboard_cards', 'dashboard_card_id', 'role_id');
    }

    /** Header modules a dashboard can be configured for: the live sidebar categories, in header order. */
    public static function modules(): Collection
    {
        return SidebarCategory::query()->where('is_active', '1')->orderBy('order')->get(['id', 'name', 'slug']);
    }

    /** The module asked for, or Home when the value is missing, not scalar, or not a live module. */
    public static function resolveModule(mixed $requested): ?SidebarCategory
    {
        $modules = self::modules();
        $id = is_scalar($requested) && ctype_digit((string) $requested) ? (int) $requested : 0;

        return $modules->firstWhere('id', $id)
            ?? $modules->firstWhere('slug', 'home')
            ?? $modules->first();
    }

    /** The live module with exactly this id, or null. For writes: falling back to Home would edit the wrong dashboard. */
    public static function liveModule(mixed $id): ?SidebarCategory
    {
        $id = is_scalar($id) && ctype_digit((string) $id) ? (int) $id : 0;

        return self::modules()->firstWhere('id', $id);
    }

    /**
     * The gated cards and whether the logged-in user may see each: the OT and
     * faculty-portal cards, whose role mapping alone would show them to a login
     * the page behind them refuses. Any card not listed shows to whoever's role
     * has it. dashboard() and the header's module landing both read this, so a
     * tab never lands on a dashboard whose every card is filtered out.
     */
    public static function gatedCardVisibility(): array
    {
        // Only the Security queue cards follow the Security approver roles. The OT and faculty
        // cards follow the login's own OT / faculty identity alone: an approver who is also
        // faculty keeps their faculty cards (PR #356 F-004).
        $isSecurity = hasRole('Security Card') || hasRole('Admin Security');
        $isStudentOT = hasRole('Student-OT');
        // Student-OT is a session pseudo-role; an OT holding only the Spatie
        // "Officer Trainee" role does not have it.
        $isOtUser = $isStudentOT || isOfficerTraineeUser();
        $faculty = is_faculty_portal_user();

        return [
            // A Security approver's queue (Approval II / III): nobody else has one to count.
            'pending_permanent_id' => $isSecurity,
            'pending_contractual_id' => $isSecurity,
            'duplicate_permanent_id' => $isSecurity,
            'duplicate_contractual_id' => $isSecurity,
            'requested_family_id' => $isSecurity,
            'requested_vehicle_pass' => $isSecurity,
            'my_groups' => $isStudentOT,
            // Counted only for a Student-OT login; any other holder of the role would see 0.
            'medical_exception' => $isStudentOT,
            'ot_mdo_escort' => $isStudentOT,
            // The ID card page lists every request to an admin, so "My ..." would show everyone's.
            'my_idcard_requests_pending' => ! (hasRole('Admin') || hasRole('SuperAdmin')),
            // Mess roles already have "Unpaid Mess Bills" (everyone's); "My ..." beside it confused.
            'my_mess_bills_unpaid' => ! (hasRole('Mess Admin') || hasRole('Mess Billing')),
            'discipline_marks_deducted' => $isOtUser,
            'pending_feedback' => $isOtUser,
            'total_sessions' => $faculty,
            'total_feedback' => $faculty,
            // Only a faculty who actually has such a group on a running course.
            'my_counsellees' => $faculty && self::facultyHasGroupOnRunningCourse(['%counsel%', '%tutor%']),
            'house_wise_details' => $faculty && self::facultyHasGroupOnRunningCourse(['%house%']),
            'whos_who' => $faculty,
            // The academy scope refuses trainees (PR #334 F-047).
            'academic_timetable' => $faculty && ! $isOtUser,
            'my_timetable' => $faculty || $isOtUser,
        ];
    }

    /**
     * Whether the logged-in faculty is mapped (Course Group Mapping) to a group whose
     * type matches one of $typeNameLikes on a running course: the same groups
     * UserController::facultyGroupMappings(..., true) counts for these cards.
     */
    public static function facultyHasGroupOnRunningCourse(array $typeNameLikes): bool
    {
        $facultyPk = get_auth_faculty_master_pk();
        if (! $facultyPk) {
            return false;
        }

        return DB::table('group_type_master_course_master_map as g')
            ->join('course_group_type_master as t', 't.pk', '=', 'g.type_name')
            ->join('course_master as c', 'c.pk', '=', 'g.course_name')
            ->where('g.facility_id', $facultyPk)
            ->where('g.active_inactive', 1)
            ->where('t.active_inactive', 1)
            ->where(function ($q) use ($typeNameLikes) {
                foreach ($typeNameLikes as $like) {
                    $q->orWhereRaw('LOWER(t.type_name) LIKE ?', [$like]);
                }
            })
            ->where('c.active_inactive', 1)
            ->where(fn ($q) => $q->whereNull('c.end_date')->orWhereDate('c.end_date', '>=', now()->toDateString()))
            ->exists();
    }

    /** Ids of the modules where $roleIds have at least one card the logged-in user can see. */
    public static function moduleIdsVisibleTo(array $roleIds): array
    {
        if ($roleIds === []) {
            return [];
        }
        $hidden = array_keys(array_filter(self::gatedCardVisibility(), fn ($visible) => ! $visible));

        return self::query()->whereNotIn('dashboard_cards.key', $hidden)
            ->join('role_dashboard_cards', 'role_dashboard_cards.dashboard_card_id', '=', 'dashboard_cards.id')
            ->whereIn('role_dashboard_cards.role_id', $roleIds)
            ->distinct()->pluck('role_dashboard_cards.sidebar_category_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Login $userId's own layout of module $moduleId's dashboard (user_dashboard_layouts): ['order' => keys, 'hidden' => keys]. */
    public static function userLayout(int $userId, int $moduleId): array
    {
        $row = DB::table('user_dashboard_layouts')->where('user_id', $userId)->where('sidebar_category_id', $moduleId)->first();
        $keys = fn ($json) => array_values(array_filter((array) json_decode((string) $json, true), 'is_string'));

        return ['order' => $row ? $keys($row->card_order) : [], 'hidden' => $row ? $keys($row->hidden_cards) : []];
    }

    /** $cards in the login's chosen order: ordered keys first, the rest after them in their default order. */
    public static function orderByLayout(Collection $cards, array $layout): Collection
    {
        $position = array_flip($layout['order']);

        return $cards->values()->sortBy(fn ($card, $i) => $position[$card->key] ?? count($position) + $i)->values();
    }

    /** Cards any of $roleIds has on module $moduleId's dashboard. */
    public function scopeAssignedTo($query, array $roleIds, int $moduleId)
    {
        return $query->whereIn('id', fn ($q) => $q->select('dashboard_card_id')
            ->from('role_dashboard_cards')
            ->whereIn('role_id', $roleIds)
            ->where('sidebar_category_id', $moduleId));
    }
}
