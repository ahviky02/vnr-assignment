<?php

namespace App\Jobs\Analytics;

use App\Services\Analytics\ExportService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class GenerateReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public string $reportType;
    public Carbon $startDate;
    public Carbon $endDate;
    public string $outputPath;
    public int $tries = 2;
    public int $timeout = 600;

    public function __construct(string $reportType, Carbon $startDate, Carbon $endDate, string $outputPath)
    {
        $this->reportType = $reportType;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->outputPath = $outputPath;
    }

    public function handle(ExportService $exportService): void
    {
        try {
            Log::info("Starting report generation", [
                'type' => $this->reportType,
                'start' => $this->startDate->toDateString(),
                'end' => $this->endDate->toDateString(),
            ]);

            $response = match($this->reportType) {
                'sales' => $exportService->exportSalesReport($this->startDate, $this->endDate),
                'products' => $exportService->exportTopProducts($this->startDate, $this->endDate),
                'customers' => $exportService->exportCustomerReport($this->startDate, $this->endDate),
                'payments' => $exportService->exportPaymentReport($this->startDate, $this->endDate),
                'comprehensive' => $exportService->exportComprehensiveReport($this->startDate, $this->endDate),
                default => throw new \InvalidArgumentException("Unknown report type: {$this->reportType}"),
            };

            // Save the file content
            $content = $response->getContent();
            Storage::put($this->outputPath, $content);

            Log::info("Report generation completed", [
                'type' => $this->reportType,
                'path' => $this->outputPath,
                'size' => strlen($content),
            ]);
        } catch (\Exception $e) {
            Log::error("Report generation failed", [
                'type' => $this->reportType,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error("GenerateReport job failed", [
            'type' => $this->reportType,
            'error' => $exception->getMessage(),
        ]);
    }
}
