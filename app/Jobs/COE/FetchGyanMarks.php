<?php

namespace App\Jobs\COE;

use App\Services\COE\Gyan\GyanMarksService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Fetch Gyan marks for one component (GyanMarksService::runFetch). Unique per
 * component, so two clicks cannot run two fetches at once. With
 * QUEUE_CONNECTION=sync it runs inside the request; with a queue worker it runs
 * in the background and the page shows the run's status.
 */
class FetchGyanMarks implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    /** Lock lifetime if a worker dies mid-run. */
    public int $uniqueFor = 600;

    public function __construct(public int $runId, public int $linkId)
    {
    }

    public function uniqueId(): string
    {
        return 'gyan-link-'.$this->linkId;
    }

    public function handle(GyanMarksService $gyan): void
    {
        $gyan->runFetch($this->runId);
    }
}
