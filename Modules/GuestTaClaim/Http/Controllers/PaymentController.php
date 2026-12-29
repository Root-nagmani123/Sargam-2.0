<?php

namespace Modules\GuestTaClaim\Http\Controllers;

use DomainException;
use Illuminate\Http\Request;
use Modules\GuestTaClaim\Enums\ClaimStatus;
use Modules\GuestTaClaim\Http\Requests\DecisionRequest;
use Modules\GuestTaClaim\Http\Requests\PayRequest;
use Modules\GuestTaClaim\Models\Claim;
use Modules\GuestTaClaim\Services\ClaimWorkflowService;
use Modules\GuestTaClaim\Support\Format;

class PaymentController extends Controller
{
    public function __construct(protected ClaimWorkflowService $workflow) {}

    public static function query(string $tab)
    {
        return $tab === 'paid'
            ? Claim::where('status', ClaimStatus::Paid)->latest('paid_at')
            : Claim::where('status', ClaimStatus::PendingAccounts)->orderByRaw('COALESCE(approved_at, forwarded_at) asc');
    }

    public function index(Request $request)
    {
        $tab = $request->query('tab') === 'paid' ? 'paid' : 'pending';
        $claims = self::query($tab)->paginate(25)->withQueryString();
        $counts = [
            'pending' => self::query('pending')->count(),
            'paid' => self::query('paid')->count(),
        ];

        return view('guesttaclaim::payments.index', compact('claims', 'tab', 'counts'));
    }

    /** The module script as a real JavaScript response, so the page loads it with <script src> instead of unescaped inline output. */
    public function script()
    {
        return response(Format::js(), 200, ['Content-Type' => 'application/javascript; charset=UTF-8']);
    }

    public function pay(PayRequest $request, Claim $claim)
    {
        try {
            $this->workflow->markPaid($claim, $request->user(),
                $request->filled('amount') ? (float) $request->amount : null, $request->remark);
        } catch (DomainException $e) {
            return back()->with('gtc_error', $e->getMessage());
        }

        return back()->with('gtc_success', "{$claim->claim_no} marked as paid.");
    }

    public function return(DecisionRequest $request, Claim $claim)
    {
        try {
            $this->workflow->returnFromAccounts($claim, $request->user(), $request->remark);
        } catch (DomainException $e) {
            return back()->with('gtc_error', $e->getMessage());
        }

        return back()->with('gtc_success', "{$claim->claim_no} returned to TA & Training.");
    }
}
