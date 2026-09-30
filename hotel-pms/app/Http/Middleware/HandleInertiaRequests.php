<?php

namespace App\Http\Middleware;

use App\Models\Hotel;
use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\HotelBranding;
use App\Support\Translations;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'admin';

    /**
     * Session flash keys that controllers and middleware set with ->with(); they are passed to the
     * page as Inertia flash data (usePage().flash), which is never replayed by the browser's Back.
     *
     * @var list<string>
     */
    public const FLASH_KEYS = ['success', 'error', 'status'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession()) {
            foreach (self::FLASH_KEYS as $key) {
                $message = $request->session()->get($key);

                if (is_string($message) && $message !== '') {
                    Inertia::flash($key, $message);
                }
            }
        }

        return parent::handle($request, $next);
    }

    /**
     * Shares exactly what handle() shares before the request reaches the route, for responses
     * rendered from an exception before (or without) this middleware running, e.g. a 404 thrown
     * by route-model binding. Used by the exception handler in bootstrap/app.php.
     */
    public function shareForErrorPage(Request $request): void
    {
        Inertia::version(fn () => $this->version($request));
        Inertia::share($this->share($request));

        foreach ($this->shareOnce($request) as $key => $value) {
            Inertia::share($key, $value);
        }

        Inertia::setRootView($this->rootView($request));
    }

    /**
     * Props shared with every page.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'app' => [
                'name' => config('app.name'),
                'env' => app()->environment(),
            ],
            'auth' => [
                'user' => $user === null ? null : [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'roles' => $user->roleOptions(),
                ],
                // A display convenience only: the server checks every action itself (NFR-7).
                'permissions' => $user?->permissionValues() ?? [],
            ],
            'locale' => app()->getLocale(),
            'hotel' => fn (): ?array => $this->hotelProps($request),
            // In-app alerts (FR-10.1/10.2) arrive with M5/M6.
            'notifications' => fn (): array => [],
        ];
    }

    /**
     * Props sent once and cached by the browser until their key changes.
     *
     * @return array<string, mixed>
     */
    public function shareOnce(Request $request): array
    {
        $locale = app()->getLocale();

        return [
            'translations' => Inertia::once(fn (): array => Translations::forFrontend($locale))
                ->as('translations.'.$locale.'.'.Translations::version($locale)),
        ];
    }

    /**
     * The hotel's branding and formatting settings. Guests (login pages) only get the branding.
     *
     * @return array<string, string|null>|null
     */
    private function hotelProps(Request $request): ?array
    {
        if ($request->user() === null) {
            $hotel = HotelBranding::forGuests();

            return $hotel === null ? null : ['name' => $hotel->name, 'logo_url' => $hotel->logoUrl()];
        }

        /** @var Hotel $hotel */
        $hotel = app(CurrentHotel::class)->hotel();

        return [
            'name' => $hotel->name,
            'logo_url' => $hotel->logoUrl(),
            'currency' => $hotel->currency,
            'timezone' => $hotel->timezone,
            'locale' => $hotel->locale,
        ];
    }
}
