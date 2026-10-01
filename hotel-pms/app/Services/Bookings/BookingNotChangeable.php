<?php

namespace App\Services\Bookings;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A booking change that its status or source does not allow (e.g. changing an OTA booking's
 * dates, FR-4.9, or cancelling a guest who is in the house). Shown to staff as an error message.
 */
final class BookingNotChangeable extends RuntimeException
{
    /**
     * @param  array<string, string>  $replace
     */
    public static function because(string $reason, array $replace = []): self
    {
        return new self(__('bookings.errors.'.$reason, $replace));
    }

    /**
     * An expected refusal, not an application error: never logged.
     */
    public function report(): void {}

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $this->getMessage()], 409)
            : back(303)->with('error', $this->getMessage());
    }
}
