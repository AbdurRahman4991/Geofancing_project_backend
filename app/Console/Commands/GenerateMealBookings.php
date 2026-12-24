<?php

namespace App\Console\Commands;

use App\Services\MealManagementModule\MealBookingService;
use Illuminate\Console\Command;

class GenerateMealBookings extends Command
{
    protected $signature = 'meal-bookings:generate';

    protected $description = 'Generate this month meal bookings for active subscribers';

    public function handle(MealBookingService $service): int
    {
        $count = $service->generateCurrentMonth();
        $this->info("Generated {$count} meal bookings.");

        return self::SUCCESS;
    }
}
