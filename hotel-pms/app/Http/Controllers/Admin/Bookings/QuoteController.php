<?php

namespace App\Http\Controllers\Admin\Bookings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Bookings\QuoteRequest;
use App\Models\Booking;
use App\Models\RoomType;
use App\Services\Bookings\QuoteService;
use Illuminate\Http\JsonResponse;

/**
 * The booking form's live price (FR-4.1, FR-4.7): nightly prices, taxes, totals, restriction
 * warnings and availability errors, with messages ready to show.
 */
class QuoteController extends Controller
{
    public function __invoke(QuoteRequest $request, QuoteService $quotes): JsonResponse
    {
        $validated = $request->validated();
        $changing = isset($validated['booking_id']) ? Booking::query()->find((int) $validated['booking_id']) : null;
        $quote = $quotes->quote($validated['rooms'], $changing)->toArray();
        $types = RoomType::query()->pluck('name', 'id');

        $quote['errors'] = array_map(fn (array $error): array => [
            ...$error,
            'message' => __('bookings.errors.no_availability', ['type' => $types[$error['params']['room_type_id']] ?? '', 'dates' => implode(', ', $error['params']['dates'])]),
        ], $quote['errors']);

        foreach ($quote['rooms'] as &$room) {
            $room['warnings'] = array_map(fn (array $warning): array => [
                ...$warning,
                'message' => __('bookings.warnings.'.$warning['code'], array_map(fn ($value) => is_array($value) ? implode(', ', $value) : $value, $warning['params'])),
            ], $room['warnings']);
        }

        return response()->json($quote);
    }
}
