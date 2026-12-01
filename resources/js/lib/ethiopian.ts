/**
 * Ethiopian calendar, same maths as app/Calendar/EthiopianDate.php (D26).
 * 13 months: 12 x 30 days + Pagume (5, or 6 when year % 4 === 3).
 */
const EPOCH = 1723856;

export interface EthiopianDate {
    year: number;
    month: number;
    day: number;
}

const mod = (a: number, b: number) => ((a % b) + b) % b;
const div = (a: number, b: number) => Math.trunc(a / b);

export function isLeapYear(year: number): boolean {
    return mod(year, 4) === 3;
}

export function daysInMonth(year: number, month: number): number {
    if (month < 1 || month > 13) throw new RangeError(`Month ${month} does not exist.`);
    return month === 13 ? (isLeapYear(year) ? 6 : 5) : 30;
}

function gregorianToJdn(y: number, m: number, d: number): number {
    const a = div(14 - m, 12);
    const yy = y + 4800 - a;
    const mm = m + 12 * a - 3;
    return d + div(153 * mm + 2, 5) + 365 * yy + div(yy, 4) - div(yy, 100) + div(yy, 400) - 32045;
}

function jdnToGregorian(jdn: number): [number, number, number] {
    const a = jdn + 32044;
    const b = div(4 * a + 3, 146097);
    const c = a - div(146097 * b, 4);
    const d = div(4 * c + 3, 1461);
    const e = c - div(1461 * d, 4);
    const m = div(5 * e + 2, 153);
    return [100 * b + d - 4800 + div(m, 10), m + 3 - 12 * div(m, 10), e - div(153 * m + 2, 5) + 1];
}

export function toJdn({ year, month, day }: EthiopianDate): number {
    return EPOCH + 365 + 365 * (year - 1) + div(year, 4) + 30 * month + day - 31;
}

export function fromJdn(jdn: number): EthiopianDate {
    const r = mod(jdn - EPOCH, 1461);
    const n = mod(r, 365) + 365 * div(r, 1460);
    const year = 4 * div(jdn - EPOCH - r, 1461) + div(r, 365) - div(r, 1460);
    return { year, month: div(n, 30) + 1, day: mod(n, 30) + 1 };
}

/** From an ISO date string (YYYY-MM-DD), read as a calendar day (no time zone shift). */
export function fromIsoDate(iso: string): EthiopianDate {
    const [y, m, d] = iso.split('-').map(Number) as [number, number, number];
    return fromJdn(gregorianToJdn(y, m, d));
}

export function toIsoDate(date: EthiopianDate): string {
    if (date.day < 1 || date.day > daysInMonth(date.year, date.month)) {
        throw new RangeError('Invalid Ethiopian date.');
    }
    const [y, m, d] = jdnToGregorian(toJdn(date));
    return `${String(y).padStart(4, '0')}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
}
