import { describe, expect, it } from 'vitest';
import { daysInMonth, fromIsoDate, isLeapYear, toIsoDate } from './ethiopian';

// Same known dates as tests/Unit/Calendar/EthiopianDateTest.php.
const known: [number, number, number, string][] = [
    [2000, 1, 1, '2007-09-12'],
    [1983, 9, 20, '1991-05-28'],
    [2016, 1, 1, '2023-09-12'],
    [2015, 13, 6, '2023-09-11'],
    [2017, 1, 1, '2024-09-11'],
    [2016, 13, 5, '2024-09-10'],
    [2018, 1, 1, '2025-09-11'],
    [2019, 1, 1, '2026-09-11'],
];

describe('Ethiopian calendar', () => {
    it.each(known)('%i-%i-%i is %s', (year, month, day, iso) => {
        expect(toIsoDate({ year, month, day })).toBe(iso);
        expect(fromIsoDate(iso)).toEqual({ year, month, day });
    });

    it('round-trips every day for 120 years', () => {
        const start = Date.UTC(1950, 0, 1);
        for (let i = 0; i < 365 * 120; i++) {
            const iso = new Date(start + i * 86_400_000).toISOString().slice(0, 10);
            expect(toIsoDate(fromIsoDate(iso))).toBe(iso);
        }
    });

    it('knows leap years and month lengths', () => {
        expect(isLeapYear(2015)).toBe(true);
        expect(isLeapYear(2016)).toBe(false);
        expect(daysInMonth(2015, 13)).toBe(6);
        expect(daysInMonth(2016, 13)).toBe(5);
        expect(() => toIsoDate({ year: 2016, month: 13, day: 6 })).toThrow(RangeError);
    });
});
