{{-- Receipt for a payment, or refund receipt (FR-7.8, FR-5.4), from the immutable payment row. --}}
@extends('documents.layout')

@php
    $booking = $payment->booking;
    $date = fn ($value) => \Carbon\CarbonImmutable::parse($value)->translatedFormat('j M Y');
    $title = $refund ? __('documents.refund_receipt') : __('documents.receipt');
    $amount = ltrim((string) $payment->amount, '-');
    $hotelAmount = ltrim((string) $payment->hotel_amount, '-');
@endphp

@section('title', $title.' '.$payment->receipt_number)
@section('sheet_class', 'a5')
@section('pdf_url', url("/admin/payments/{$payment->id}/receipt/pdf"))

@section('heading')
    <div class="doc-title">{{ $title }}</div>
    <div class="doc-number">{{ $payment->receipt_number }}</div>
    <div class="muted">{{ $date($payment->business_date) }} {{ $payment->created_at?->setTimezone(app(\App\Support\Hotel\HotelClock::class)->timezone())->format('H:i') }}</div>
@endsection

@section('content')
    <table class="parties">
        <tr>
            <td>
                <div class="label">{{ $refund ? __('documents.refunded_to') : __('documents.received_from') }}</div>
                <div><strong>{{ $billTo['name'] }}</strong></div>
                @if ($billTo['tax_number'])<div class="muted">{{ __('documents.tax_number') }}: {{ $billTo['tax_number'] }}</div>@endif
            </td>
            <td>
                <div class="label">{{ __('documents.booking') }}</div>
                <div>{{ $booking->number }}</div>
                <div class="muted">{{ $date($booking->arrival) }} – {{ $date($booking->departure) }}</div>
            </td>
        </tr>
    </table>

    <div class="box">
        <div class="label">{{ __('documents.amount') }}</div>
        <div class="big">{{ $money($amount) }}</div>
        @if ($payment->currency !== $mainCurrency)
            <div class="muted">{{ __('documents.converted', ['amount' => $money($hotelAmount, $mainCurrency), 'rate' => (string) $payment->exchange_rate]) }}</div>
        @endif
    </div>

    <table class="lines">
        <tr><td style="width: 38%" class="muted">{{ __('documents.method') }}</td><td>{{ $payment->method_name }}@if ($payment->is_vcc) <span class="tag">{{ __('documents.vcc') }}</span>@endif</td></tr>
        @if ($payment->reference)<tr><td class="muted">{{ __('documents.reference') }}</td><td>{{ $payment->reference }}</td></tr>@endif
        @if ($payment->is_deposit && ! $refund)<tr><td class="muted">{{ __('documents.purpose') }}</td><td>{{ __('documents.deposit') }}</td></tr>@endif
        @if ($refund)
            <tr><td class="muted">{{ __('documents.refund_of') }}</td><td>{{ $payment->parent?->receipt_number }}</td></tr>
            <tr><td class="muted">{{ __('documents.reason') }}</td><td>{{ $payment->reason }}</td></tr>
        @endif
        <tr><td class="muted">{{ $refund ? __('documents.refunded_by') : __('documents.received_by') }}</td><td>{{ $payment->receiver?->name }}</td></tr>
    </table>
@endsection

@if ($footer)
    @section('footer', $footer)
@endif
