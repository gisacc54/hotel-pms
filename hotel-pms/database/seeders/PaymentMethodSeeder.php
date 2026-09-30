<?php

namespace Database\Seeders;

use App\Models\Hotel;
use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

/**
 * A starting list of payment methods (FR-2.12) for a hotel that has none; admins edit it in
 * Rooms & rates → Payment methods. Safe to run again.
 */
class PaymentMethodSeeder extends Seeder
{
    /**
     * @var list<array{name: string, type: string}>
     */
    private const DEFAULTS = [
        ['name' => 'Cash', 'type' => 'cash'],
        ['name' => 'Card', 'type' => 'card'],
        ['name' => 'Mobile money', 'type' => 'mobile_money'],
        ['name' => 'Bank transfer', 'type' => 'bank_transfer'],
    ];

    public function run(): void
    {
        $hotel = Hotel::query()->oldest('id')->first();

        if ($hotel === null || PaymentMethod::query()->withoutGlobalScopes()->where('hotel_id', $hotel->id)->exists()) {
            return;
        }

        foreach (self::DEFAULTS as $index => $method) {
            (new PaymentMethod)->forceFill([...$method, 'hotel_id' => $hotel->id, 'sort_order' => $index, 'is_active' => true])->save();
        }
    }
}
