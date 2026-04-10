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

class AggregateDailyMetrics implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public Carbon $date;
    public int $tries = 3;
    public int $timeout = 300;

    public function __construct(?Carbon $date = null)
    {
        $this->date = $date ?? now();
    }

    public function handle(AggregationService $service): void
    {
        try {
            Log::info("Starting daily metrics aggregation", ['date' => $this->date->toDateString()]);
            
            $service->aggregateDailyMetrics($this->date);
            $service->aggregateProductPerformance($this->date);
            
            Log::info("Daily metrics aggregation completed", ['date' => $this->date->toDateString()]);
        } catch (\Exception $e) {
            Log::error("Daily metrics aggregation failed", [
                'date' => $this->date->toDateString(),
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error("AggregateDailyMetrics job failed", [
            'date' => $this->date->toDateString(),
            'error' => $exception->getMessage(),
        ]);
    }
}
