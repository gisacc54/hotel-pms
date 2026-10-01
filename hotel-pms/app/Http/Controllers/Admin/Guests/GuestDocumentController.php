<?php

namespace App\Http\Controllers\Admin\Guests;

use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Guests\GuestDocumentRequest;
use App\Models\Guest;
use App\Models\GuestDocument;
use App\Services\Guests\GuestDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A guest's ID documents (FR-6.2, NFR-10): record and verify with bookings.manage; reveal the full
 * number with guests.view_id_documents, one number at a time, each reveal logged.
 */
class GuestDocumentController extends Controller
{
    public function __construct(private readonly GuestDocumentService $documents) {}

    public function store(GuestDocumentRequest $request, Guest $guest): RedirectResponse
    {
        $validated = $request->validated();
        $this->documents->add($guest, DocumentType::from($validated['type']), $validated['number'], $validated['issuing_country'], $validated['expiry_date'], $validated['verified'], $request->user());

        return back(303)->with('success', __('flash.document_added'));
    }

    public function verify(Request $request, Guest $guest, GuestDocument $document): RedirectResponse
    {
        $this->documents->verify($document, $request->user());

        return back(303)->with('success', __('flash.document_verified'));
    }

    public function reveal(Request $request, Guest $guest, GuestDocument $document): JsonResponse
    {
        return response()->json(['number' => $this->documents->reveal($document, $request->user())])
            ->header('Cache-Control', 'no-store');
    }
}
