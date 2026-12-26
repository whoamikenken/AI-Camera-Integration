<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class PeriodLockedException extends RuntimeException
{
    public function __construct(
        public readonly string $date,
        public readonly string $runCode = 'FINALIZED',
        ?string $message = null
    ) {
        parent::__construct(
            $message ?? "Attendance date {$date} is locked by finalized payroll run {$runCode}. Submit a retroactive payroll adjustment instead."
        );
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
            'code' => 'PERIOD_LOCKED',
            'date' => $this->date,
            'run_code' => $this->runCode,
        ], 422);
    }
}
