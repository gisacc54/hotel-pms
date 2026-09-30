<?php

namespace App\Support\Hotel;

use App\Models\Hotel;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/**
 * The hotel the current request or job works for (rule 2).
 *
 * Bound as a *scoped* instance: the queue worker forgets scoped instances before every job, so
 * one job's hotel can never leak into the next. In HTTP requests the id comes lazily from the
 * logged-in staff user; jobs, commands, seeders and the future Channex webhook set it explicitly
 * with set() or run(). Hotel-scoped queries without a hotel throw (HotelScope), never go unscoped.
 */
final class CurrentHotel
{
    private ?int $explicitId = null;

    private ?Hotel $hotel = null;

    public function __construct(private readonly AuthFactory $auth) {}

    public function check(): bool
    {
        return $this->resolveId() !== null;
    }

    /**
     * @throws MissingHotelContext
     */
    public function id(): int
    {
        return $this->resolveId() ?? throw new MissingHotelContext;
    }

    public function hotel(): Hotel
    {
        $id = $this->id();

        if ($this->hotel?->getKey() !== $id) {
            $this->hotel = Hotel::query()->findOrFail($id);
        }

        return $this->hotel;
    }

    public function set(Hotel|int $hotel): void
    {
        $this->explicitId = $hotel instanceof Hotel ? (int) $hotel->getKey() : $hotel;
        $this->hotel = $hotel instanceof Hotel ? $hotel : null;
    }

    public function forget(): void
    {
        $this->explicitId = null;
        $this->hotel = null;
    }

    /**
     * Run a callback for the given hotel, restoring the previous context afterwards. Dispatch jobs
     * in a block body: a returned PendingDispatch only pushes the job after the context is restored.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function run(Hotel|int $hotel, callable $callback): mixed
    {
        [$previousId, $previousHotel] = [$this->explicitId, $this->hotel];

        $this->set($hotel);

        try {
            return $callback();
        } finally {
            [$this->explicitId, $this->hotel] = [$previousId, $previousHotel];
        }
    }

    private function resolveId(): ?int
    {
        if ($this->explicitId !== null) {
            return $this->explicitId;
        }

        $user = $this->auth->guard('web')->user();

        return $user instanceof User && $user->hotel_id !== null ? (int) $user->hotel_id : null;
    }
}
