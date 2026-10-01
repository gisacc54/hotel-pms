// Run with `npm run test:js` (TZ=America/Bogota, UTC−5): stay dates must not shift a day and
// timestamps must follow the hotel's time zone, not the machine's.
import assert from 'node:assert/strict';
import test from 'node:test';
import { EMPTY, formatDateTime, formatDecimal, formatMoney, formatStayDate, hotelHour, hotelToday } from './format.js';

test('runs under a non-UTC machine time zone', () => {
    assert.notEqual(new Date('2026-09-30T00:00:00Z').getTimezoneOffset(), 0);
});

test('stay dates never shift with the machine time zone', () => {
    assert.equal(formatStayDate('2026-09-30', 'en-US', { month: 'numeric', day: 'numeric', year: 'numeric' }), '9/30/2026');
    assert.equal(formatStayDate('2026-01-01T00:00:00.000000Z', 'en-US', { day: 'numeric' }), '1');
    assert.equal(formatStayDate('not-a-date'), EMPTY);
    assert.equal(formatStayDate(null), EMPTY);
});

test('money is formatted from decimal strings exactly and never from floats', () => {
    assert.equal(formatMoney('1234567.89', 'USD', 'en-US'), '$1,234,567.89');
    assert.equal(formatMoney('12345678901234567.89', 'USD', 'en-US'), '$12,345,678,901,234,567.89');
    assert.equal(formatMoney(1500, 'USD', 'en-US'), '$1,500.00');
    assert.equal(formatMoney(12.5, 'USD', 'en-US'), EMPTY);
    assert.equal(formatMoney(null, 'USD'), EMPTY);
    assert.equal(formatMoney('abc', 'USD'), EMPTY);
    assert.equal(formatMoney('12.5', undefined, 'en-US'), '12.5');
    assert.equal(formatDecimal('1234.500', 'en-US'), '1,234.500');
});

test('timestamps use the hotel time zone and fall back to UTC', () => {
    const options = { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' };

    assert.equal(formatDateTime('2026-09-30T21:30:00.000000Z', 'en-US', 'Africa/Dar_es_Salaam', options), '00:30');
    assert.equal(formatDateTime('2026-09-30T21:30:00.000000Z', 'en-US', 'Mars/Olympus', options), '21:30');
    assert.equal(formatDateTime('', 'en-US', 'UTC'), EMPTY);
});

test("the hotel's today can differ from the machine's today", () => {
    const now = new Date('2026-09-30T21:30:00Z');

    assert.equal(hotelToday('Africa/Dar_es_Salaam', now), '2026-10-01');
    assert.equal(hotelToday('America/Bogota', now), '2026-09-30');
});

test("the hour of day follows the hotel's clock and falls back to UTC", () => {
    const now = new Date('2026-10-01T21:30:00Z');

    assert.equal(hotelHour('Africa/Dar_es_Salaam', now), 0);
    assert.equal(hotelHour('America/Bogota', now), 16);
    assert.equal(hotelHour('Mars/Olympus', now), 21);
});
