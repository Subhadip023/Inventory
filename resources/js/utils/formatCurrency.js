const inr = new Intl.NumberFormat('en-IN', {
    style: 'currency',
    currency: 'INR',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

/** Format a number (or numeric string) as Indian rupees, e.g. ₹1,23,456.00. */
export function formatCurrency(value) {
    const n = Number(value);
    return inr.format(Number.isFinite(n) ? n : 0);
}

/** Date only, Indian format, e.g. 01 Dec 2026. */
export function formatDate(value) {
    if (!value) return '—';
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return '—';
    return d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'Asia/Kolkata' });
}
