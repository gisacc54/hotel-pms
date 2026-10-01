<?php

namespace App\Models;

use App\Enums\DocumentType;
use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A guest's identity document (FR-6.2, NFR-10). The number is encrypted at rest, hidden from
 * every serialisation (props, logs, JSON) and only shown masked (number_last4) unless a user with
 * guests.view_id_documents reveals it, which GuestDocumentService logs. number_hash finds
 * duplicates without decrypting.
 */
#[Fillable(['type', 'issuing_country', 'expiry_date'])]
#[DateFormat('Y-m-d H:i:sP')]
class GuestDocument extends Model
{
    use BelongsToHotel;

    /**
     * @var list<string>
     */
    protected $hidden = ['number', 'number_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'guest_id' => 'integer',
            'type' => DocumentType::class,
            'number' => 'encrypted',
            'expiry_date' => 'date:Y-m-d',
            'verified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Guest, $this>
     */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function masked(): string
    {
        return '•••• '.$this->number_last4;
    }

    /**
     * HMAC of the number without spaces, dashes or case, so "ab 123-456" and "AB123456" match.
     */
    public static function hashNumber(string $number): string
    {
        return hash_hmac('sha256', self::normalize($number), (string) config('app.key'));
    }

    public static function normalize(string $number): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $number));
    }
}
