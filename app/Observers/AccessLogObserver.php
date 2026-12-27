<?php

namespace App\Observers;

use App\Models\AccessLog;
use App\Services\AccessScheduleEvaluator;
use Illuminate\Support\Facades\Log;

class AccessLogObserver
{
    public function created(AccessLog $accessLog): void
    {
        try {
            app(AccessScheduleEvaluator::class)->evaluateAccessLog($accessLog);
        } catch (\Throwable $e) {
            Log::warning("AccessLogObserver schedule evaluation failed for AccessLog #{$accessLog->id}: " . $e->getMessage());
        }
    }
}
