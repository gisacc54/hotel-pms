<?php

namespace App\Services\Guests;

use App\Enums\DocumentType;
use App\Models\Guest;
use App\Models\GuestDocument;
use App\Models\User;
use App\Support\Activity\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Guest identity documents (FR-6.2, FR-5.2, NFR-10). Numbers are stored encrypted and never logged:
 * the log records the type, the last four characters and who recorded, verified or revealed it.
 */
final class GuestDocumentService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function add(Guest $guest, DocumentType $type, string $number, ?string $country, ?string $expiry, bool $verified, ?User $actor): GuestDocument
    {
        return DB::transaction(function () use ($guest, $type, $number, $country, $expiry, $verified, $actor): GuestDocument {
            $normalized = GuestDocument::normalize($number);
            $document = new GuestDocument(['type' => $type, 'issuing_country' => $country, 'expiry_date' => $expiry]);
            $document->forceFill([
                'guest_id' => $guest->id,
                'number' => trim($number),
                'number_last4' => substr($normalized, -4),
                'number_hash' => GuestDocument::hashNumber($number),
                'verified_at' => $verified ? now() : null,
                'verified_by' => $verified ? $actor?->id : null,
                'created_by' => $actor?->id,
            ])->save();

            $this->activity->log('guest.document_added', $guest, properties: $this->describe($document) + ['verified' => $verified], actor: $actor);

            return $document;
        });
    }

    public function verify(GuestDocument $document, ?User $actor): GuestDocument
    {
        if ($document->verified_at !== null) {
            return $document;
        }

        return DB::transaction(function () use ($document, $actor): GuestDocument {
            $document->forceFill(['verified_at' => now(), 'verified_by' => $actor?->id])->save();
            $this->activity->log('guest.document_verified', $document->guest, properties: $this->describe($document), actor: $actor);

            return $document;
        });
    }

    /**
     * The full number, for a user allowed to see it; every reveal is logged (NFR-10).
     */
    public function reveal(GuestDocument $document, ?User $actor): string
    {
        $this->activity->log('guest.document_viewed', $document->guest, properties: $this->describe($document), actor: $actor);

        return (string) $document->number;
    }

    /**
     * @return array{type: string, last4: string, country: ?string}
     */
    private function describe(GuestDocument $document): array
    {
        return ['type' => $document->type->value, 'last4' => $document->number_last4, 'country' => $document->issuing_country];
    }
}
