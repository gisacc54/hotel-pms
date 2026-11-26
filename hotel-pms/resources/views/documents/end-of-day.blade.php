{{-- End-of-day report (FR-9.4): the takings of one hotel date by method and by staff member. --}}
@extends('documents.layout')

@php
    $day = \Carbon\CarbonImmutable::parse($report['date']);
@endphp

@section('title', __('documents.end_of_day').' '.$report['date'])
@section('pdf_url', url('/admin/reports/end-of-day/pdf?date='.$report['date']))

@section('heading')
    <div class="doc-title">{{ __('documents.end_of_day') }}</div>
    <div class="doc-number">{{ $day->translatedFormat('D j M Y') }}</div>
@endsection

@section('content')
    <table class="totals" style="width: 100%; margin: 0">
        <tr>
            <td><div class="label">{{ __('documents.received') }}</div><div class="big">{{ $money($report['totals']['received']) }}</div></td>
            <td><div class="label">{{ __('documents.refunds') }}</div><div class="big">{{ $money($report['totals']['refunded']) }}</div></td>
            <td><div class="label">{{ __('documents.corrections') }}</div><div class="big">{{ $money($report['totals']['reversed']) }}</div></td>
            <td><div class="label">{{ __('documents.net') }}</div><div class="big">{{ $money($report['totals']['net']) }}</div></td>
        </tr>
    </table>

    <h2>{{ __('documents.by_method') }}</h2>
    <table class="lines" style="margin-top: 0">
        <thead>
            <tr>
                <th>{{ __('documents.method') }}</th>
                <th class="num">{{ __('documents.count') }}</th>
                <th class="num">{{ __('documents.received') }}</th>
                <th class="num">{{ __('documents.refunds') }}</th>
                <th class="num">{{ __('documents.corrections') }}</th>
                <th class="num">{{ __('documents.net') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['methods'] as $method)
                <tr>
                    <td>{{ $method['method'] }} <span class="muted">{{ $method['currency'] }}</span></td>
                    <td class="num">{{ $method['count'] }}</td>
                    <td class="num">{{ $money($method['received'], $method['currency']) }}</td>
                    <td class="num">{{ $money($method['refunded'], $method['currency']) }}</td>
                    <td class="num">{{ $money($method['reversed'], $method['currency']) }}</td>
                    <td class="num"><strong>{{ $money($method['net'], $method['currency']) }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">{{ __('documents.no_payments') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>{{ __('documents.by_staff') }}</h2>
    <table class="lines" style="margin-top: 0">
        <thead>
            <tr><th>{{ __('documents.staff') }}</th><th class="num">{{ __('documents.count') }}</th><th class="num">{{ __('documents.net') }}</th></tr>
        </thead>
        <tbody>
            @foreach ($report['staff'] as $member)
                <tr><td>{{ $member['name'] }}</td><td class="num">{{ $member['count'] }}</td><td class="num">{{ $money($member['net']) }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <h2>{{ __('documents.transactions') }}</h2>
    <table class="lines" style="margin-top: 0">
        <thead>
            <tr>
                <th>{{ __('documents.time') }}</th>
                <th>{{ __('documents.receipt') }}</th>
                <th>{{ __('documents.booking') }}</th>
                <th>{{ __('documents.method') }}</th>
                <th class="num">{{ __('documents.amount') }}</th>
                <th>{{ __('documents.staff') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($report['rows'] as $row)
                <tr>
                    <td>{{ \Carbon\CarbonImmutable::parse($row['time'])->setTimezone($timezone)->format('H:i') }}</td>
                    <td>{{ $row['receipt_number'] ?? '—' }} @if ($row['kind'] !== 'payment')<span class="tag">{{ __('enums.payment_kind.'.$row['kind']) }}</span>@endif</td>
                    <td>{{ $row['booking'] }} <span class="muted">{{ $row['guest'] }}</span></td>
                    <td>{{ $row['method'] }}</td>
                    <td class="num">{{ $money($row['amount'], $row['currency']) }}</td>
                    <td>{{ $row['staff'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
