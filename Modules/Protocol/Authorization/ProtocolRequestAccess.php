<?php

namespace Modules\Protocol\Authorization;

use App\Models\User;
use Modules\Protocol\Entities\ProtocolRequest;
use Modules\Protocol\Services\ApprovalService;
use Modules\Protocol\Services\ProtocolDirectory;

/**
 * Who may open or change a single ProtocolRequest reached by route-model binding.
 * The route middleware only says the user may use the screen, not that this row is theirs.
 */
final class ProtocolRequestAccess
{
    /** Raised by this user (protocol_requests.user_id is a user_credentials pk, as forUser() uses) */
    public static function owns(User $user, ProtocolRequest $protocolRequest): bool
    {
        return (int) $protocolRequest->user_id === (int) $user->getKey();
    }

    /**
     * The shared read view: the employee who raised it, the approver it was recommended to,
     * or Protocol Staff whose All Requests scope includes it (the dashboard links them here).
     */
    public static function canView(User $user, ProtocolRequest $protocolRequest): bool
    {
        if (self::owns($user, $protocolRequest)
            || self::isAssignedEmployee($user, $protocolRequest)
            || self::canManageDailyBooking($user, $protocolRequest)) {
            return true;
        }

        if ($protocolRequest->recommended_to_id !== null
            && (int) $protocolRequest->recommended_to_id === (int) $user->getKey()) {
            return true;
        }

        return $user->can('protocol.protocol_requests')
            && app(ApprovalService::class)->scopedQuery()->whereKey($protocolRequest->getKey())->exists();
    }

    /**
     * The review screen: Protocol Staff, or an approver the request is or was recommended to
     * (their Recommended list keeps requests they have since passed on).
     */
    public static function canReview(User $user, ProtocolRequest $protocolRequest): bool
    {
        return self::canDecide($user, $protocolRequest)
            || $protocolRequest->logs()->where('recommended_to_id', $user->getKey())->exists();
    }

    /** Approve / reject / recommend: Protocol Staff, or the approver it is currently recommended to */
    public static function canDecide(User $user, ProtocolRequest $protocolRequest): bool
    {
        return $user->can('protocol.protocol_requests')
            || ($protocolRequest->status === ProtocolRequest::STATUS_RECOMMENDED
                && (int) $protocolRequest->recommended_to_id === (int) $user->getKey());
    }

    /** Edit / update: the submitting login or the employee named on the request */
    public static function canEdit(User $user, ProtocolRequest $protocolRequest): bool
    {
        return self::owns($user, $protocolRequest)
            || self::isAssignedEmployee($user, $protocolRequest)
            || self::canManageDailyBooking($user, $protocolRequest);
    }

    private static function isAssignedEmployee(User $user, ProtocolRequest $protocolRequest): bool
    {
        $employeeId = app(ProtocolDirectory::class)->employeePkFor($user);

        return $employeeId !== null && (int) $protocolRequest->employee_id === $employeeId;
    }

    private static function canManageDailyBooking(User $user, ProtocolRequest $protocolRequest): bool
    {
        return $protocolRequest->request_type === 'vehicle'
            && (bool) $protocolRequest->requestable?->is_daily_booking
            && $user->can('protocol.daily_vehicle_booking');
    }
}
