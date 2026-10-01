{{-- Guest registration card (FR-5.8): printed at check-in and signed by the guest. The ID number
     is masked like everywhere else (NFR-10). --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('registration.title') }} · {{ $booking->number }}</title>
    <style>
        :root { --ink: #1b2233; --muted: #5b6474; --line: #d9dde5; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef0f4; color: var(--ink); font: 13px/1.45 "IBM Plex Sans", system-ui, -apple-system, "Segoe UI", sans-serif; }
        .sheet { width: 210mm; min-height: 297mm; margin: 24px auto; padding: 16mm 16mm 14mm; background: #fff; box-shadow: 0 2px 16px rgba(0, 0, 0, .08); }
        header { display: flex; justify-content: space-between; gap: 16px; align-items: flex-start; border-bottom: 2px solid #1e3a8a; padding-bottom: 10px; }
        header img { max-height: 48px; max-width: 160px; }
        h1 { font-size: 18px; margin: 0 0 2px; }
        h2 { font-size: 12px; text-transform: uppercase; letter-spacing: .06em; color: #1e3a8a; margin: 18px 0 6px; }
        .muted { color: var(--muted); }
        .number { font-family: "IBM Plex Mono", ui-monospace, monospace; font-size: 15px; font-weight: 600; text-align: right; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 6px 8px; border: 1px solid var(--line); vertical-align: top; }
        th { width: 28%; background: #f6f7fa; font-weight: 500; color: var(--muted); }
        .rooms th { width: auto; }
        ol { margin: 0; padding-left: 18px; }
        li { margin: 2px 0; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr 0.6fr; gap: 18px; margin-top: 36px; }
        .signatures div { border-top: 1px solid var(--ink); padding-top: 4px; font-size: 11.5px; color: var(--muted); }
        footer { margin-top: 18px; font-size: 11px; color: var(--muted); display: flex; justify-content: space-between; }
        .toolbar { text-align: center; margin: 16px; }
        .toolbar button { font: inherit; padding: 8px 18px; border-radius: 8px; border: 0; background: #1e3a8a; color: #fff; cursor: pointer; }
        @media print {
            body { background: #fff; }
            .sheet { margin: 0; box-shadow: none; width: auto; min-height: 0; padding: 0; }
            .toolbar { display: none; }
            @page { size: A4; margin: 14mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">{{ __('registration.print') }}</button></div>
    <main class="sheet">
        <header>
            <div>
                @if ($hotel->logoUrl())
                    <img src="{{ $hotel->logoUrl() }}" alt="{{ $hotel->name }}">
                @endif
                <h1>{{ $hotel->name }}</h1>
                <div class="muted">{{ collect([$hotel->address, $hotel->city, $hotel->phone, $hotel->email])->filter()->implode(' · ') }}</div>
            </div>
            <div>
                <div class="muted">{{ __('registration.title') }}</div>
                <div class="number">{{ $booking->number }}</div>
            </div>
        </header>

        <h2>{{ __('registration.guest') }}</h2>
        <table>
            <tr><th>{{ __('registration.name') }}</th><td>{{ $guest->fullName() }}</td></tr>
            <tr><th>{{ __('registration.nationality') }}</th><td>{{ $guest->nationality ? (\App\Support\Intl::countries()[$guest->nationality] ?? $guest->nationality) : '' }}</td></tr>
            <tr><th>{{ __('registration.date_of_birth') }}</th><td>{{ $guest->date_of_birth?->translatedFormat('j M Y') }}</td></tr>
            <tr><th>{{ __('registration.address') }}</th><td>{{ collect([$guest->address, $guest->city, $guest->country_code ? (\App\Support\Intl::countries()[$guest->country_code] ?? $guest->country_code) : null])->filter()->implode(', ') }}</td></tr>
            <tr><th>{{ __('registration.phone') }}</th><td>{{ $guest->phone }}</td></tr>
            <tr><th>{{ __('registration.email') }}</th><td>{{ $guest->email }}</td></tr>
            <tr>
                <th>{{ __('registration.document') }}</th>
                <td>
                    @if ($document)
                        {{ $document->type->label() }} {{ $document->masked() }}
                        @if ($document->issuing_country) · {{ __('registration.issued_by') }} {{ $document->issuing_country }} @endif
                        @if ($document->expiry_date) · {{ __('registration.expires') }} {{ $document->expiry_date->translatedFormat('j M Y') }} @endif
                    @endif
                </td>
            </tr>
        </table>

        <h2>{{ __('registration.stay') }}</h2>
        <table>
            <tr><th>{{ __('registration.arrival') }}</th><td>{{ $booking->arrival->translatedFormat('D j M Y') }}</td></tr>
            <tr><th>{{ __('registration.departure') }}</th><td>{{ $booking->departure->translatedFormat('D j M Y') }}</td></tr>
            <tr><th>{{ __('registration.nights') }}</th><td>{{ $booking->nightsCount() }} · {{ __('registration.check_in_out', ['check_in' => $hotel->check_in_time, 'check_out' => $hotel->check_out_time]) }}</td></tr>
        </table>
        <table class="rooms" style="margin-top: 8px">
            <tr><th>{{ __('registration.room') }}</th><th>{{ __('registration.rooms') }}</th><th>{{ __('registration.arrival') }}</th><th>{{ __('registration.departure') }}</th><th>{{ __('registration.guests') }}</th></tr>
            @foreach ($rooms as $room)
                <tr>
                    <td>{{ $room['numbers'] ?: '—' }}</td>
                    <td>{{ $room['type'] }} · {{ $room['plan'] }}</td>
                    <td>{{ $room['arrival']->translatedFormat('j M Y') }}</td>
                    <td>{{ $room['departure']->translatedFormat('j M Y') }}</td>
                    <td>{{ __('registration.guest_counts', ['adults' => $room['adults'], 'children' => $room['children']]) }}</td>
                </tr>
            @endforeach
        </table>

        <h2>{{ __('registration.terms_title') }}</h2>
        <ol>
            @foreach (__('registration.terms') as $term)
                <li>{{ $term }}</li>
            @endforeach
        </ol>
        <p>{{ __('registration.consent') }}</p>

        <div class="signatures">
            <div>{{ __('registration.guest_signature') }}</div>
            <div>{{ __('registration.staff_signature') }}</div>
            <div>{{ __('registration.date') }}</div>
        </div>

        <footer>
            <span>{{ $hotel->name }}</span>
            <span>{{ __('registration.printed', ['date' => $printedAt->translatedFormat('j M Y H:i')]) }}</span>
        </footer>
    </main>
</body>
</html>
