<?php

namespace App\Console\Commands;

use App\Services\AttendanceService;
use Illuminate\Console\Command;

class AutoCloseGateEntriesCommand extends Command
{
    protected $signature = 'attendance:auto-close-gate-entries';

    protected $description = 'Automatically record OUT scans after one hour or at period end';

    public function handle(AttendanceService $attendanceService): int
    {
        $count = $attendanceService->autoCloseGateEntries();

        $this->info("Automatically recorded {$count} gate OUT scan(s).");

        return self::SUCCESS;
    }
}
