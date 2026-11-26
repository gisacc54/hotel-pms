<?php

namespace App\Services\Billing;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A billing action the bill's state does not allow (e.g. refunding a reversed payment or issuing
 * a second invoice before the first is credited). Shown to staff as an error message.
 */
final class BillingRefused extends RuntimeException
{
    /**
     * @param  array<string, string>  $replace
     */
    public static function because(string $reason, array $replace = []): self
    {
        return new self(__('billing.errors.'.$reason, $replace));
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
