{{-- Shared page of the billing documents (FR-7.8, FR-9.4): the print page and the PDF. dompdf
     renders plain CSS only, so the layout uses tables (no flexbox, grid or CSS variables). --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    @empty($pdf)
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
    @endempty
    <title>@yield('title')</title>
    <style>
        @page { margin: 14mm 14mm 16mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #1b2233; font-family: "DejaVu Sans", "IBM Plex Sans", system-ui, -apple-system, "Segoe UI", sans-serif; font-size: 10.5px; line-height: 1.45; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }
        .head td { padding: 0; }
        .head .right { text-align: right; }
        .logo { max-height: 46px; max-width: 160px; margin-bottom: 6px; }
        .seller-name { font-size: 15px; font-weight: bold; margin: 0 0 2px; }
        .muted { color: #5b6474; }
        .doc-title { font-size: 17px; font-weight: bold; letter-spacing: .04em; text-transform: uppercase; color: #1e3a8a; }
        .doc-number { font-family: "DejaVu Sans Mono", "IBM Plex Mono", ui-monospace, monospace; font-size: 12px; font-weight: bold; }
        .rule { border-bottom: 2px solid #1e3a8a; margin: 10px 0 12px; }
        .parties td { width: 50%; padding: 0 12px 0 0; }
        .label { font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: .06em; color: #1e3a8a; margin-bottom: 3px; }
        .lines { margin-top: 14px; }
        .lines th { text-align: left; font-size: 9px; text-transform: uppercase; letter-spacing: .05em; color: #5b6474; border-bottom: 1px solid #c9ced8; padding: 5px 6px; }
        .lines td { padding: 5px 6px; border-bottom: 1px solid #e3e6ec; }
        .num, .lines th.num { text-align: right; white-space: nowrap; }
        .totals { width: 52%; margin: 12px 0 0 auto; }
        .totals td { padding: 3px 6px; }
        .totals .grand td { border-top: 1px solid #1b2233; font-weight: bold; font-size: 12px; padding-top: 6px; }
        .totals .due td { font-weight: bold; color: #1e3a8a; }
        .box { border: 1px solid #d9dde5; padding: 8px 10px; margin-top: 12px; }
        .big { font-size: 20px; font-weight: bold; }
        .tag { display: inline-block; border: 1px solid #c9ced8; border-radius: 3px; padding: 0 5px; font-size: 9px; text-transform: uppercase; letter-spacing: .04em; color: #5b6474; }
        .footer { margin-top: 22px; padding-top: 8px; border-top: 1px solid #d9dde5; font-size: 9.5px; color: #5b6474; white-space: pre-line; }
        h2 { font-size: 10px; text-transform: uppercase; letter-spacing: .06em; color: #1e3a8a; margin: 16px 0 4px; }
        @empty($pdf)
            body { background: #eef0f4; font-size: 13px; }
            .sheet { width: 210mm; min-height: 297mm; margin: 24px auto; padding: 16mm; background: #fff; box-shadow: 0 2px 16px rgba(0, 0, 0, .08); }
            .sheet.a5 { width: 148mm; min-height: 210mm; }
            .toolbar { text-align: center; margin: 16px; }
            .toolbar button, .toolbar a { font: inherit; padding: 8px 18px; border-radius: 8px; border: 0; background: #1e3a8a; color: #fff; cursor: pointer; text-decoration: none; display: inline-block; margin: 0 4px; }
            .toolbar a { background: #fff; color: #1e3a8a; border: 1px solid #1e3a8a; }
            @media print {
                body { background: #fff; }
                .sheet { margin: 0; box-shadow: none; width: auto; min-height: 0; padding: 0; }
                .toolbar { display: none; }
                @page { size: A4; margin: 14mm; }
            }
        @endempty
    </style>
</head>
<body>
    @empty($pdf)
        <div class="toolbar">
            <button type="button" onclick="window.print()">{{ __('documents.print') }}</button>
            @hasSection('pdf_url')<a href="@yield('pdf_url')">{{ __('documents.download_pdf') }}</a>@endif
        </div>
    @endempty
    <div class="sheet @yield('sheet_class')">
        <table class="head">
            <tr>
                <td>
                    @if ($logo)
                        <img class="logo" src="{{ $logo }}" alt="">
                    @endif
                    <div class="seller-name">{{ $seller['name'] }}</div>
                    @if ($seller['address'] ?? null)<div class="muted">{{ $seller['address'] }}</div>@endif
                    <div class="muted">{{ collect([$seller['phone'] ?? null, $seller['email'] ?? null, $seller['website'] ?? null])->filter()->implode(' · ') }}</div>
                    @if ($seller['tax_number'] ?? null)<div class="muted">{{ __('documents.tax_number') }}: {{ $seller['tax_number'] }}</div>@endif
                </td>
                <td class="right">
                    @yield('heading')
                </td>
            </tr>
        </table>
        <div class="rule"></div>

        @yield('content')

        @hasSection('footer')
            <div class="footer">@yield('footer')</div>
        @endif
    </div>
</body>
</html>
