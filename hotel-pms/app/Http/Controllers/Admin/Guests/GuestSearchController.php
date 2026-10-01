<?php

namespace App\Http\Controllers\Admin\Guests;

use App\Http\Controllers\Controller;
use App\Models\Guest;
use App\Services\Guests\GuestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Find existing guests while making a booking (FR-4.1, FR-6.4 duplicates): by name, email or
 * phone, at most 10 active profiles.
 */
class GuestSearchController extends Controller
{
    public function __invoke(Request $request, GuestService $guests): JsonResponse
    {
        $term = is_string($request->query('q')) ? trim($request->query('q')) : '';

        if (mb_strlen($term) < 2) {
            return response()->json(['guests' => []]);
        }

        $matches = $guests->search($term)->orderBy('last_name')->orderBy('first_name')->limit(10)->get()
            ->map(fn (Guest $guest): array => [
                'id' => $guest->id,
                'name' => $guest->fullName(),
                'first_name' => $guest->first_name,
                'last_name' => $guest->last_name,
                'email' => $guest->email,
                'phone' => $guest->phone,
                'nationality' => $guest->nationality,
            ]);

        return response()->json(['guests' => $matches]);
    }
}
