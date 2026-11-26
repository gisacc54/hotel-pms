{{-- Invoice or credit note (FR-7.8, FR-7.9): everything shown comes from the snapshot stored when
     it was issued, so a reprint always matches the original. --}}
@extends('documents.layout')

@php
    $date = fn ($value) => \Carbon\CarbonImmutable::parse($value)->translatedFormat('j M Y');
    $hasAdded = collect($invoice->taxes)->contains(fn ($tax) => ! $tax['inclusive']);
    $booking = $invoice->booking;
@endphp

@section('title', $title.' '.$invoice->number)
@section('pdf_url', url("/admin/invoices/{$invoice->id}/pdf"))

@section('heading')
    <div class="doc-title">{{ $title }}</div>
    <div class="doc-number">{{ $invoice->number }}</div>
    <div class="muted">{{ __('documents.date') }}: {{ $date($invoice->business_date) }}</div>
    <div class="muted">{{ __('documents.booking') }}: {{ $booking->number }}</div>
    @if ($invoice->creditFor)
        <div class="muted">{{ __('documents.cancels', ['number' => $invoice->creditFor->number]) }}</div>
    @endif
@endsection

@section('content')
    <table class="parties">
        <tr>
            <td>
                <div class="label">{{ __('documents.bill_to') }}</div>
                <div><strong>{{ $invoice->bill_to['name'] ?? '' }}</strong></div>
                @if ($invoice->bill_to['address'] ?? null)<div class="muted">{{ $invoice->bill_to['address'] }}</div>@endif
                @if ($invoice->bill_to['tax_number'] ?? null)<div class="muted">{{ __('documents.tax_number') }}: {{ $invoice->bill_to['tax_number'] }}</div>@endif
                @if ($invoice->bill_to['email'] ?? null)<div class="muted">{{ $invoice->bill_to['email'] }}</div>@endif
            </td>
            <td>
                <div class="label">{{ __('documents.stay') }}</div>
                <div>{{ $booking->guest?->fullName() }}</div>
                <div class="muted">{{ $date($booking->arrival) }} – {{ $date($booking->departure) }}</div>
            </td>
        </tr>
    </table>

    @if ($invoice->reason)
        <div class="box"><span class="label">{{ __('documents.reason') }}</span> {{ $invoice->reason }}</div>
    @endif

    <table class="lines">
        <thead>
            <tr>
                <th style="width: 18%">{{ __('documents.date') }}</th>
                <th>{{ __('documents.description') }}</th>
                <th class="num">{{ __('documents.quantity') }}</th>
                <th class="num">{{ __('documents.unit_price') }}</th>
                <th class="num">{{ __('documents.amount') }}</th>
                @if ($hasAdded)<th class="num">{{ __('documents.total') }}</th>@endif
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->lines as $line)
                <tr>
                    <td>{{ $date($line['date']) }}@if ($line['until']) – {{ $date($line['until']) }}@endif</td>
                    <td>{{ $line['description'] }}</td>
                    <td class="num">{{ $line['quantity'] }}</td>
                    <td class="num">{{ $money($line['unit_price']) }}</td>
                    <td class="num">{{ $money($line['amount']) }}</td>
                    @if ($hasAdded)<td class="num">{{ $money($line['total']) }}</td>@endif
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>{{ __('documents.net') }}</td><td class="num">{{ $money($invoice->net) }}</td></tr>
        @foreach ($invoice->taxes as $tax)
            <tr>
                <td>{{ $tax['name'] }} <span class="muted">({{ $tax['inclusive'] ? __('documents.tax_included') : __('documents.tax_added') }})</span></td>
                <td class="num">{{ $money($tax['amount']) }}</td>
            </tr>
        @endforeach
        <tr class="grand"><td>{{ __('documents.total') }}</td><td class="num">{{ $money($invoice->total) }}</td></tr>
        @unless ($invoice->isCreditNote())
            <tr><td>{{ __('documents.paid') }}</td><td class="num">{{ $money($invoice->paid) }}</td></tr>
            @if (str_starts_with((string) $invoice->balance, '-'))
                <tr class="due"><td>{{ __('documents.credit') }}</td><td class="num">{{ $money(ltrim((string) $invoice->balance, '-')) }}</td></tr>
            @else
                <tr class="due"><td>{{ __('documents.balance') }}</td><td class="num">{{ $money($invoice->balance) }}</td></tr>
            @endif
        @endunless
    </table>

    @if (count($invoice->payments) > 0)
        <h2>{{ __('documents.payments') }}</h2>
        <table class="lines" style="margin-top: 0">
            <thead>
                <tr>
                    <th>{{ __('documents.date') }}</th>
                    <th>{{ __('documents.receipt') }}</th>
                    <th>{{ __('documents.method') }}</th>
                    <th class="num">{{ __('documents.amount') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($invoice->payments as $payment)
                    <tr>
                        <td>{{ $payment['date'] ? $date($payment['date']) : '' }}</td>
                        <td>{{ $payment['kind'] === 'ota' ? __('documents.prepaid_via', ['ota' => $payment['method'] ?? 'OTA']) : $payment['receipt_number'] }}@if ($payment['kind'] === 'refund') <span class="tag">{{ __('documents.refund') }}</span>@endif</td>
                        <td>{{ $payment['kind'] === 'ota' ? '' : $payment['method'] }}</td>
                        <td class="num">
                            {{ $money($payment['hotel_amount']) }}
                            @if ($payment['currency'] !== $invoice->currency)
                                <div class="muted">{{ \App\Support\Money\Money::of($payment['amount'], $payment['currency'])->format(app(\App\Support\Hotel\CurrentHotel::class)->hotel()->locale) }}</div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection

@if ($invoice->footer)
    @section('footer', $invoice->footer)
@endif
