<?php

namespace App\Models;

use App\Enums\PaymentMethodType;
use App\Models\Concerns\BelongsToHotel;
use App\Models\Concerns\LogsActivity;
use Database\Factories\PaymentMethodFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A way guests pay (FR-2.12): cash, card, a mobile money provider, bank transfer… Used when
 * recording payments from Milestone 4. Deactivated rather than deleted once used.
 */
#[Fillable(['name', 'type', 'sort_order', 'is_active'])]
#[DateFormat('Y-m-d H:i:sP')]
class PaymentMethod extends Model
{
    /** @use HasFactory<PaymentMethodFactory> */
    use BelongsToHotel, HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PaymentMethodType::class,
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function activityLabel(): string
    {
        return $this->name;
    }
}
