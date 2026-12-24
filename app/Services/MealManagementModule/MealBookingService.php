<?php

namespace App\Services\MealManagementModule;

use App\Models\MealBooking;
use App\Models\MealBookingSubscription;
use App\Models\MealMenu;
use App\Models\MealType;
use App\Traits\ScopesCompanyAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MealBookingService
{
    use ScopesCompanyAccess;

    public function index(Request $request)
    {
        $month = $request->validate([
            'month' => ['sometimes', 'date_format:Y-m'],
        ])['month'] ?? now($this->timezone())->format('Y-m');

        [$start, $end] = $this->monthBounds($month);
        $user = $request->user();
        $companyId = $this->companyId($request);
        $query = MealBooking::query();
        $this->scopeToCurrentCompany($query);

        return $query->where('company_id', $companyId)
            ->where('user_id', $user->id)
            ->whereBetween('booking_date', [$start->toDateString(), $end->toDateString()])
            ->with('mealMenu.mealType:id,name')
            ->orderBy('booking_date')
            ->orderBy('meal_menu_id')
            ->get();
    }

    public function options(Request $request): array
    {
        $month = $request->validate([
            'month' => ['sometimes', 'date_format:Y-m'],
        ])['month'] ?? now($this->timezone())->format('Y-m');
        [$start, $end] = $this->monthBounds($month);
        $menus = MealMenu::query()
            ->where('company_id', $this->companyId($request))
            ->where('status', 'active')
            ->whereBetween('menu_date', [$start->toDateString(), $end->toDateString()])
            ->with('mealType:id,name')
            ->orderBy('menu_date')
            ->get()
            ->reject(fn (MealMenu $menu) => $menu->menu_date->isSaturday());

        return $menus->groupBy('meal_type_id')->map(function ($items) {
            $type = $items->first()->mealType;

            return [
                'meal_type_id' => $type->id,
                'meal_type' => $type->name,
                'menus' => $items->map(fn (MealMenu $menu) => [
                    'meal_menu_id' => $menu->id,
                    'date' => $menu->menu_date->toDateString(),
                    'description' => $menu->description,
                    'price' => $menu->price,
                ])->values(),
            ];
        })->values()->all();
    }

    public function confirmMonth(Request $request): array
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'meal_type_id' => [
                'required',
                'integer',
                Rule::exists('meal_types', 'id')->where('company_id', $companyId),
            ],
        ]);
        $user = $request->user();
        $mealType = MealType::query()->where('company_id', $companyId)->findOrFail($data['meal_type_id']);

        DB::transaction(function () use ($user, $companyId, $mealType) {
            MealBookingSubscription::updateOrCreate(
                ['company_id' => $companyId, 'user_id' => $user->id],
                ['meal_type_id' => $mealType->id, 'is_active' => true],
            );

            $this->cancelOtherMealTypesForCurrentMonth($companyId, (int) $user->id, (int) $mealType->id);
            $this->generateForUserMonth($companyId, (int) $user->id, (int) $mealType->id, now($this->timezone())->toImmutable());
        });

        return [
            'auto_booking' => true,
            'meal_type' => ['id' => $mealType->id, 'name' => $mealType->name],
            'message' => 'Monthly meal booking confirmed for the selected meal type.',
        ];
    }

    public function bookDay(Request $request): MealBooking
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'meal_type_id' => [
                'required',
                'integer',
                Rule::exists('meal_types', 'id')->where('company_id', $companyId),
            ],
            'booking_date' => ['required', 'date_format:Y-m-d'],
        ]);
        $date = CarbonImmutable::parse($data['booking_date'], $this->timezone());
        $now = now($this->timezone());

        if ($date->isSaturday()) {
            throw ValidationException::withMessages(['booking_date' => 'Meal booking is not available on Saturday.']);
        }
        if ($date->startOfDay()->lessThan($now->startOfDay()) || ($date->isToday() && $now->greaterThanOrEqualTo($date->setTime(10, 0)))) {
            throw ValidationException::withMessages(['booking_date' => 'Same-day meal booking is available only before 10:00 AM.']);
        }

        $menu = MealMenu::query()
            ->where('company_id', $companyId)
            ->where('meal_type_id', $data['meal_type_id'])
            ->whereDate('menu_date', $data['booking_date'])
            ->where('status', 'active')
            ->firstOrFail();

        $booking = MealBooking::query()->updateOrCreate(
            [
                'company_id' => $companyId,
                'user_id' => $request->user()->id,
                'meal_menu_id' => $menu->id,
            ],
            ['booking_date' => $data['booking_date'], 'status' => 'booked'],
        );
        $this->cancelOtherMealTypesOnDate($companyId, (int) $request->user()->id, (int) $data['meal_type_id'], $data['booking_date']);

        return $booking->load('mealMenu.mealType:id,name');
    }

    public function disableMonthly(Request $request): array
    {
        MealBookingSubscription::query()
            ->where('company_id', $this->companyId($request))
            ->where('user_id', $request->user()->id)
            ->update(['is_active' => false]);

        return [
            'auto_booking' => false,
            'message' => 'Monthly meal auto booking is disabled.',
        ];
    }

    public function cancel(Request $request, int $id): MealBooking
    {
        $companyId = $this->companyId($request);
        $query = MealBooking::query();
        $this->scopeToCurrentCompany($query);
        $booking = $query->where('company_id', $companyId)
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);

        $cutoff = CarbonImmutable::parse($booking->booking_date->toDateString(), $this->timezone())
            ->setTime(10, 0);
        if (now($this->timezone())->greaterThanOrEqualTo($cutoff)) {
            throw ValidationException::withMessages([
                'booking' => 'Meal booking can only be turned off before 10:00 AM on the booking date.',
            ]);
        }

        if ($booking->status !== 'cancelled') {
            $booking->update(['status' => 'cancelled']);
        }

        return $booking->load('mealMenu.mealType:id,name');
    }

    public function generateCurrentMonth(): int
    {
        $month = now($this->timezone())->toImmutable();
        $count = 0;

        MealBookingSubscription::query()
            ->where('is_active', true)
            ->whereNotNull('meal_type_id')
            ->orderBy('id')
            ->chunkById(200, function ($subscriptions) use ($month, &$count) {
                foreach ($subscriptions as $subscription) {
                    $count += $this->generateForUserMonth(
                        (int) $subscription->company_id,
                        (int) $subscription->user_id,
                        (int) $subscription->meal_type_id,
                        $month,
                    );
                }
            });

        return $count;
    }

    private function generateForUserMonth(int $companyId, int $userId, int $mealTypeId, CarbonImmutable $month): int
    {
        [$start, $end] = $this->monthBounds($month->format('Y-m'));
        if ($month->isSameMonth(now($this->timezone()))) {
            $start = $start->greaterThan(now($this->timezone())->startOfDay()->toImmutable())
                ? $start
                : now($this->timezone())->startOfDay()->toImmutable();
        }
        $menus = MealMenu::query()
            ->where('company_id', $companyId)
            ->where('meal_type_id', $mealTypeId)
            ->where('status', 'active')
            ->whereBetween('menu_date', [$start->toDateString(), $end->toDateString()])
            ->get(['id', 'menu_date']);

        $rows = [];
        foreach ($menus as $menu) {
            if ($menu->menu_date->isSaturday()) {
                continue;
            }
            $bookingDate = CarbonImmutable::parse($menu->menu_date->toDateString(), $this->timezone());
            $localNow = now($this->timezone());
            if ($bookingDate->startOfDay()->lessThan($localNow->startOfDay()) || ($bookingDate->isToday() && $localNow->greaterThanOrEqualTo($bookingDate->setTime(10, 0)))) {
                continue;
            }

            $rows[] = [
                'company_id' => $companyId,
                'user_id' => $userId,
                'meal_menu_id' => $menu->id,
                'booking_date' => $menu->menu_date->toDateString(),
                'status' => 'booked',
                'created_at' => now($this->timezone()),
                'updated_at' => now($this->timezone()),
            ];
        }

        return $rows ? MealBooking::query()->insertOrIgnore($rows) : 0;
    }

    private function cancelOtherMealTypesForCurrentMonth(int $companyId, int $userId, int $selectedMealTypeId): void
    {
        $now = now($this->timezone());
        $query = MealBooking::query()
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->where('status', 'booked')
            ->whereHas('mealMenu', fn (Builder $menu) => $menu->where('meal_type_id', '<>', $selectedMealTypeId))
            ->whereDate('booking_date', '>=', $now->toDateString());

        if ($now->hour >= 10) {
            $query->whereDate('booking_date', '>', $now->toDateString());
        }

        $query->update(['status' => 'cancelled', 'updated_at' => $now]);
    }

    private function cancelOtherMealTypesOnDate(int $companyId, int $userId, int $selectedMealTypeId, string $date): void
    {
        MealBooking::query()
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->where('booking_date', $date)
            ->where('status', 'booked')
            ->whereHas('mealMenu', fn (Builder $menu) => $menu->where('meal_type_id', '<>', $selectedMealTypeId))
            ->update(['status' => 'cancelled', 'updated_at' => now($this->timezone())]);
    }

    private function monthBounds(string $month): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month . '-01', $this->timezone())->startOfMonth();

        return [$start, $start->endOfMonth()];
    }

    private function timezone(): string
    {
        return config('meals.booking_timezone', 'Asia/Dhaka');
    }

    private function companyId(Request $request): int
    {
        $user = $request->user();
        $companyId = $user?->hasRole('Super-Admin')
            ? ($request->input('company_id') ?? $request->query('company_id'))
            : ($user?->company_id ?? $user?->employee?->company_id);

        abort_unless($companyId, 422, 'A company_id is required for this account.');

        return (int) $companyId;
    }
}
