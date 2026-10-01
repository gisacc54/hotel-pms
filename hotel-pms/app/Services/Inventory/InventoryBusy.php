<?php

namespace App\Services\Inventory;

use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Another change held the rooms (or the booking) longer than the 5-second lock wait (rule 8):
 * nothing was saved and staff are asked to try again, instead of the request hanging.
 */
final class InventoryBusy extends RuntimeException
{
    /**
     * PostgreSQL's lock_not_available, raised when SET LOCAL lock_timeout expires.
     */
    public static function causedBy(QueryException $e): bool
    {
        return $e->getCode() === '55P03';
    }

    public static function make(?QueryException $previous = null): self
    {
        return new self(__('inventory.busy'), 0, $previous);
    }

    /**
     * An expected refusal under load, not an application error: never logged.
     */
    public function report(): void {}

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $this->getMessage()], 409)
            : back(303)->with('error', $this->getMessage());
    }
}
