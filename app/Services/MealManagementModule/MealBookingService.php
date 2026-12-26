<?php

namespace App\Services\MealManagementModule;

use App\Models\MealBooking;
use App\Models\MealType;
use App\Models\User;
use App\Traits\ScopesCompanyAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MealBookingService
{
    use ScopesCompanyAccess;

    public function getAll(User $viewer, array $filters = []): array
    {
        $period = $filters['period'] ?? (empty($filters['search']) ? 'daily' : 'all');
        [$startDate, $endDate] = $this->periodBounds($period);

        $summaryQuery = $this->applyListingFilters(
            $this->visibleBookings($viewer),
            $filters,
        );
        if ($startDate && $endDate) {
            $summaryQuery->whereBetween('booking_date', [$startDate, $endDate]);
        }

        $totalMeal = (clone $summaryQuery)->sum('quantity');
        $typeWiseMeal = (clone $summaryQuery)
            ->select('meal_type_id')
            ->selectRaw('SUM(quantity) as total_meal')
            ->with('mealType:id,name')
            ->groupBy('meal_type_id')
            ->get()
            ->map(fn (MealBooking $booking) => [
                'meal_type_id' => $booking->meal_type_id,
                'meal_type' => $booking->mealType?->name,
                'total_meal' => (int) $booking->total_meal,
            ])
            ->values();

        $bookings = (clone $summaryQuery)->with(['user:id,name,email', 'mealType:id,name'])
            ->orderByDesc('booking_date')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 10)
            ->withQueryString();

        return [
            'summary' => [
                'period' => $period ?? 'all',
                'total_meal' => (int) $totalMeal,
                'type_wise_meal' => $typeWiseMeal,
            ],
            'bookings' => $bookings,
        ];
    }

    public function create(array $data, User $creator): MealBooking
    {
        [$bookingUser, $bookingCompanyId, $mealType] = $this->bookingContext($data, $creator);

        return MealBooking::query()->create([
            'company_id' => $bookingCompanyId,
            'user_id' => $bookingUser->id,
            'meal_type_id' => $mealType->id,
            'booking_date' => $data['booking_date'],
            'quantity' => $data['quantity'],
            'status' => $data['status'],
        ])->load(['mealType:id,name', 'user:id,name,email']);
    }

    public function createMultiple(array $data, User $creator): Collection
    {
        [$bookingUser, $bookingCompanyId, $mealType] = $this->bookingContext($data, $creator);

        $existingDates = MealBooking::query()
            ->where('company_id', $bookingCompanyId)
            ->where('user_id', $bookingUser->id)
            ->where('meal_type_id', $mealType->id)
            ->whereIn('booking_date', $data['booking_dates'])
            ->pluck('booking_date')
            ->map(fn ($date) => (string) $date)
            ->all();

        if ($existingDates) {
            throw ValidationException::withMessages([
                'booking_dates' => 'A booking already exists for these dates: ' . implode(', ', $existingDates),
            ]);
        }

        return DB::transaction(function () use ($data, $bookingUser, $bookingCompanyId, $mealType) {
            foreach ($data['booking_dates'] as $date) {
                MealBooking::query()->create([
                    'company_id' => $bookingCompanyId,
                    'user_id' => $bookingUser->id,
                    'meal_type_id' => $mealType->id,
                    'booking_date' => $date,
                    'quantity' => $data['quantity'],
                    'status' => $data['status'],
                ]);
            }

            return MealBooking::query()
                ->where('company_id', $bookingCompanyId)
                ->where('user_id', $bookingUser->id)
                ->where('meal_type_id', $mealType->id)
                ->whereIn('booking_date', $data['booking_dates'])
                ->with(['mealType:id,name', 'user:id,name,email'])
                ->orderBy('booking_date')
                ->get();
        });
    }

    public function updateBooking(int $id, array $data, User $viewer): MealBooking
    {
        $booking = $this->visibleBookings($viewer)->whereKey($id)->firstOrFail();
        $booking->update($data);

        return $booking->refresh()->load(['mealType:id,name', 'user:id,name,email']);
    }

    private function bookingContext(array $data, User $creator): array
    {
        $bookingUser = User::query()->with('employee')->findOrFail($data['user_id']);
        $bookingCompanyId = $bookingUser->company_id ?? $bookingUser->employee?->company_id;
        $creatorCompanyId = $creator->company_id ?? $creator->employee?->company_id;
        $isSuperAdmin = $creator->hasRole('Super-Admin');

        if (!$bookingCompanyId || (!$isSuperAdmin && (int) $creatorCompanyId !== (int) $bookingCompanyId)) {
            throw ValidationException::withMessages([
                'user_id' => 'The selected user must belong to your company.',
            ]);
        }

        $mealType = MealType::query()
            ->where('company_id', $bookingCompanyId)
            ->where('status', 'active')
            ->find($data['meal_type_id']);

        if (!$mealType) {
            throw ValidationException::withMessages([
                'meal_type_id' => 'The selected meal type is not active for the user\'s company.',
            ]);
        }

        return [$bookingUser, $bookingCompanyId, $mealType];
    }

    private function visibleBookings(User $viewer): Builder
    {
        $query = MealBooking::query();
        $this->scopeToCurrentCompany($query);

        if ($viewer->hasRole('Super-Admin')) {
            return $query;
        }
        $isCompanyAdmin = $viewer->hasAnyRole(['Company Admin', 'admin', 'Admin']);

        if ($isCompanyAdmin) {
            return $query;
        }

        return $query->where('meal_bookings.user_id', $viewer->id);
    }

    private function applyListingFilters(Builder $query, array $filters): Builder
    {
        if (array_key_exists('status', $filters)) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['meal_type_id'])) {
            $query->where('meal_type_id', $filters['meal_type_id']);
        }
        if (!empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function (Builder $builder) use ($search) {
                $builder->where('booking_date', 'like', "%{$search}%")
                    ->orWhereHas('mealType', fn (Builder $mealType) => $mealType->where('name', 'like', "%{$search}%"));
            });
        }

        return $query;
    }

    private function periodBounds(?string $period): array
    {
        if (!$period) {
            return [null, null];
        }

        $now = CarbonImmutable::now(config('app.timezone'));
        [$start, $end] = match ($period) {
            'all' => [null, null],
            'daily' => [$now->startOfDay(), $now->endOfDay()],
            'weekly' => [$now->startOfWeek(), $now->endOfWeek()],
            'monthly' => [$now->startOfMonth(), $now->endOfMonth()],
            'yearly' => [$now->startOfYear(), $now->endOfYear()],
        };

        return [$start->toDateString(), $end->toDateString()];
    }
}
