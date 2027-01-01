<?php

namespace App\Http\Controllers\Admin;

use App\DataTables\PeerNotSubmittedDataTable;
use App\Http\Controllers\Concerns\ExportsMasterGrid;
use App\Http\Controllers\Controller;
use App\Services\Peer\PeerReminderService;
use App\Support\PeerNotSubmitted;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/** Peer Evaluation -> Not Submitted OTs: who is missing, and reminding them. */
class PeerNotSubmittedController extends Controller
{
    use ExportsMasterGrid;

    public function index(Request $request, PeerNotSubmittedDataTable $dataTable, PeerReminderService $reminders)
    {
        // The grid's AJAX call needs none of the tiles below.
        if ($request->ajax()) {
            return $dataTable->ajax();
        }

        $all = PeerNotSubmitted::members();
        $filters = $request->only(['course', 'event', 'group']);
        $members = PeerNotSubmitted::filter($all, $filters);
        $pending = PeerNotSubmitted::pending($members);
        $status = isset(PeerNotSubmitted::LABELS[$request->query('status')]) ? $request->query('status') : '';
        $endDates = $pending->pluck('end_date')->filter()->unique()->sort()->values();
        $event = $pending->unique('event_id')->count() === 1 ? $pending->first() : null;

        return $dataTable->render('admin.forms.peer_evaluation.not_submitted.index', [
            'filters' => $filters,
            'status' => $status,
            // Each list is narrowed by the filter above it.
            'courses' => $all->pluck('course_name', 'course_id')->sort(),
            'events' => PeerNotSubmitted::filter($all, $request->only('course'))->pluck('event_name', 'event_id')->sort(),
            'groups' => PeerNotSubmitted::filter($all, $request->only(['course', 'event']))->pluck('group_name', 'group_id')->sort(),
            'counts' => [
                'total' => $members->count(),
                'submitted' => $members->count() - $pending->count(),
                'pending' => $pending->count(),
                PeerNotSubmitted::STARTED => $pending->where('status', PeerNotSubmitted::STARTED)->count(),
                PeerNotSubmitted::NOT_STARTED => $pending->where('status', PeerNotSubmitted::NOT_STARTED)->count(),
            ],
            'closes' => $endDates->isEmpty() ? null : Carbon::parse($endDates->first()),
            'closesVary' => $endDates->count() > 1,
            'window' => $event && $event->end_date
                ? $event->event_name . ' · ' . ($event->start_date ? Carbon::parse($event->start_date)->format('d/m/Y') . ' – ' : 'until ')
                    . Carbon::parse($event->end_date)->format('d/m/Y')
                : null,
            'smsUnavailable' => $reminders->smsUnavailableReason(),
        ]);
    }

    /**
     * Remind the ticked OTs, or everyone in the current filters and tab.
     *
     * Recipients are always picked out of the page's own rows, so an id that has
     * submitted since, or belongs to a course this admin cannot see, is dropped.
     */
    public function remind(Request $request, PeerReminderService $reminders)
    {
        $data = $request->validate([
            'all' => ['nullable', 'boolean'],
            'ids' => ['required_unless:all,1', 'array'],
            'ids.*' => ['integer'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => [Rule::in(array_keys(PeerReminderService::CHANNELS)), 'distinct'],
            'message' => ['required', 'string', 'max:1000'],
        ], [
            'channels.required' => 'Please choose at least one way to send the reminder.',
            'ids.required_unless' => 'Please select at least one OT.',
        ]);

        if (in_array('sms', $data['channels'], true) && $reason = $reminders->smsUnavailableReason()) {
            return response()->json(['message' => $reason], 422);
        }

        $rows = $this->rows($request);

        if (! ($data['all'] ?? false)) {
            $rows = $rows->whereIn('id', array_map('intval', $data['ids']))->values();
        }

        if ($rows->isEmpty()) {
            return response()->json(['message' => 'These OTs have already submitted, or the window has closed.'], 422);
        }

        $result = $reminders->send($rows, $data['channels'], $data['message']);

        Log::info('Peer evaluation reminders sent', [
            'actor' => auth()->id(), 'recipients' => $rows->count(), 'result' => $result,
        ]);

        $lines = [];
        foreach ($result as $channel => $count) {
            $lines[] = PeerReminderService::CHANNELS[$channel] . ': ' . $count['sent'] . ' sent'
                . ($count['failed'] ? ', ' . $count['failed'] . ' failed' : '')
                . ($count['missing'] ? ', ' . $count['missing'] . ' with no ' . ['sms' => 'mobile number', 'email' => 'email address', 'dashboard' => 'account'][$channel] : '');
        }

        return response()->json([
            'success' => true,
            'complete' => collect($result)->every(fn ($count) => $count['sent'] === $rows->count()),
            'message' => implode('. ', $lines) . '.',
        ]);
    }

    public function export(Request $request, string $format = 'csv')
    {
        abort_unless(in_array($format, self::$exportFormats, true), 404);

        $search = is_string($request->query('q')) ? $request->query('q') : '';
        $rows = PeerNotSubmitted::search($this->rows($request), $search);

        $line = collect(['course' => 'course_name', 'event' => 'event_name', 'group' => 'group_name'])
            ->filter(fn ($column, $name) => filled($request->query($name)) && $rows->isNotEmpty())
            ->map(fn ($column, $name) => ucfirst($name) . ': ' . $rows->first()->{$column})
            ->when(isset(PeerNotSubmitted::LABELS[$request->query('status')]), fn ($c) => $c->push('Status: ' . PeerNotSubmitted::LABELS[$request->query('status')]))
            ->when($search !== '', fn ($c) => $c->push('Search: ' . $search))
            ->implode('  |  ');

        return $this->renderMasterExport(
            $format,
            $rows,
            $this->resolveExportColumns($request, $this->exportColumnDefs()),
            'Peer Evaluation - Not Submitted OTs',
            'PeerNotSubmitted',
            $line !== '' ? $line : null,
            'Everyone has submitted',
            'landscape'
        );
    }

    /** The rows on screen: current filters and tab. */
    private function rows(Request $request)
    {
        return PeerNotSubmitted::pending(
            PeerNotSubmitted::filter(PeerNotSubmitted::members(), $request->query()),
            is_string($request->query('status')) ? $request->query('status') : null
        );
    }

    private function exportColumnDefs(): array
    {
        $text = fn (string $heading, string $width, string $key) => [
            'heading' => $heading, 'width' => $width, 'value' => fn ($row) => $row->{$key},
        ];
        $number = fn (string $heading, string $key) => ['align' => 'center'] + $text($heading, '7%', $key);

        return [
            'sno' => ['heading' => 'S. No.', 'width' => '5%', 'align' => 'center', 'value' => fn ($row, int $index) => $index + 1],
            'name' => $text('OT Name', '15%', 'name'),
            'ot_code' => $text('OT Code', '8%', 'ot_code'),
            'course_name' => $text('Course', '13%', 'course_name'),
            'event_name' => $text('Event', '11%', 'event_name'),
            'group_name' => $text('Group', '10%', 'group_name'),
            'peers' => $number('Peers to rate', 'peers'),
            'rated' => $number('Rated', 'rated'),
            'pending' => $number('Pending', 'pending'),
            'status' => ['value' => fn ($row) => PeerNotSubmitted::LABELS[$row->status]] + $text('Status', '9%', 'status'),
            'activity_at' => $text('Last activity', '11%', 'activity'),
        ];
    }
}
