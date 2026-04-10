<?php

namespace App\Jobs\Analytics;

use App\Services\Analytics\AggregationService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RecalculateAggregates implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public Carbon $startDate;
    public Carbon $endDate;
    public int $tries = 2;
    public int $timeout = 1800; // 30 minutes for large date ranges

    public function __construct(Carbon $startDate, Carbon $endDate)
    {
        $this->startDate = $startDate;
        $this->endDate = $endDate;
    }

    public function handle(AggregationService $service): void
    {
        try {
            Log::info("Starting aggregate recalculation", [
                'start' => $this->startDate->toDateString(),
                'end' => $this->endDate->toDateString(),
            ]);

            $service->aggregateDateRange($this->startDate, $this->endDate);

            Log::info("Aggregate recalculation completed");
        } catch (\Exception $e) {
            Log::error("Aggregate recalculation failed", [
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}
