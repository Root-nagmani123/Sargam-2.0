<?php

namespace App\Services\Peer;

use App\Services\Messaging\EmailService;
use App\Services\Messaging\GupshupSmsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * "You have not submitted your peer evaluation", by SMS, email and dashboard.
 *
 * The admin's own wording goes out by email and on the dashboard. SMS always uses
 * the registered DLT template (config/gupshup.php): operators drop anything else.
 */
class PeerReminderService
{
    public const CHANNELS = ['sms' => 'SMS', 'email' => 'Email', 'dashboard' => 'Dashboard notification'];

    public const DEFAULT_MESSAGE = 'Dear {OT Name}, you have not yet rated your group peers for Peer Evaluation - {Event Name}. '
        . 'Please complete and submit your ratings on Sargam 2.0 before {End Date}. - LBSNAA';

    private const SMS_TEMPLATE = 'peer_evaluation_reminder';

    public function __construct(
        private GupshupSmsService $sms,
        private PeerEvaluationNotifier $notifier,
    ) {
    }

    /** Why SMS cannot be used, or null when it can. */
    public function smsUnavailableReason(): ?string
    {
        if ($this->sms->driver() === 'log') {
            return 'SMS is in test mode on this server, so no SMS would be sent.';
        }

        if (! $this->sms->isConfigured() || blank(config('gupshup.templates.' . self::SMS_TEMPLATE . '.dlt_template_id'))) {
            return 'SMS needs the DLT template ID for this reminder to be set first.';
        }

        return null;
    }

    /**
     * shortcut: sent one by one inside the request, as the FC bulk reminders are.
     * Move to a queue once a worker runs on the server (QUEUE_CONNECTION is sync).
     *
     * @param  Collection<int, object>  $recipients  rows of App\Support\PeerNotSubmitted
     * @param  list<string>  $channels  keys of CHANNELS
     * @return array<string, array{sent: int, failed: int, missing: int}>
     */
    public function send(Collection $recipients, array $channels, string $message): array
    {
        @set_time_limit(0);

        $result = [];

        foreach ($channels as $channel) {
            $result[$channel] = ['sent' => 0, 'failed' => 0, 'missing' => 0];

            foreach ($recipients as $ot) {
                $result[$channel][$this->deliver($channel, $ot, $message)]++;
            }
        }

        return $result;
    }

    /** @return 'sent'|'failed'|'missing' */
    private function deliver(string $channel, object $ot, string $message): string
    {
        $address = ['sms' => $ot->mobile, 'email' => $ot->email, 'dashboard' => $ot->member_pk][$channel];

        if (blank($address) || $address === 0) {
            return 'missing';
        }

        $endDate = filled($ot->end_date) ? Carbon::parse($ot->end_date)->format('d/m/Y') . ', 11:59 PM' : 'the window closes';
        $text = strtr($message, ['{OT Name}' => $ot->name, '{Event Name}' => $ot->event_name, '{End Date}' => $endDate]);

        $ok = match ($channel) {
            'sms' => $this->sms->sendTemplate(self::SMS_TEMPLATE, $address, [
                'OT_Name' => $ot->name, 'Event_Name' => $ot->event_name, 'End_Date' => $endDate,
            ]),
            'email' => (new EmailService('Peer Evaluation reminder'))->sendBulk(collect([$address]), $text) === [],
            'dashboard' => $this->notifier->remind($ot->member_pk, $ot->group_id, $text),
        };

        return $ok ? 'sent' : 'failed';
    }
}
