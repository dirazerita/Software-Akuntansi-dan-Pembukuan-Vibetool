/** "1.250.000,5" -> 1250000.5 */
export const baca = (s) => {
    if (typeof s === 'number') return s;
    const t = String(s ?? '').replace(/[^\d,-]/g, '').replace(',', '.');
    const n = parseFloat(t);
    return Number.isFinite(n) ? n : 0;
};

const f = (digit) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: digit });
export const tulis = (n) => f(2).format(Math.round((n + Number.EPSILON) * 100) / 100);
export const tulisQty = (n) => f(4).format(n);

/** Bulatkan ke sen, setengah menjauhi nol, sama dengan hitungan di server. */
export const sen = (n) => (Math.sign(n) * Math.round(Math.abs(n) * 100 + 1e-7)) / 100;
