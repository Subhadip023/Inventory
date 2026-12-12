/** Mirrors Batch::EXPIRY_BUCKETS on the server. */
export const EXPIRY_BUCKETS = [
    { key: 'expired', label: 'Expired', range: 'Past expiry date', tone: 'red' },
    { key: '30', label: 'Within 30 days', range: '0–30 days', tone: 'orange' },
    { key: '60', label: '31–60 days', range: '31–60 days', tone: 'amber' },
    { key: '90', label: '61–90 days', range: '61–90 days', tone: 'yellow' },
];

/** Whole days from today (local date) to a YYYY-MM-DD expiry date; negative once expired. */
export function daysUntil(dateString) {
    if (!dateString) return null;
    const [y, m, d] = dateString.slice(0, 10).split('-').map(Number);
    const expiry = new Date(y, m - 1, d);
    const now = new Date();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    return Math.round((expiry - today) / 86400000);
}

/** Text and colour for a days-left value. */
export function expiryStatus(daysLeft) {
    if (daysLeft === null || daysLeft === undefined) return { text: 'No expiry date', tone: 'gray' };
    if (daysLeft < 0) return { text: `Expired ${-daysLeft} day${daysLeft === -1 ? '' : 's'} ago`, tone: 'red' };
    if (daysLeft === 0) return { text: 'Expires today', tone: 'red' };
    if (daysLeft <= 30) return { text: `${daysLeft} day${daysLeft === 1 ? '' : 's'} left`, tone: 'orange' };
    if (daysLeft <= 60) return { text: `${daysLeft} days left`, tone: 'amber' };
    if (daysLeft <= 90) return { text: `${daysLeft} days left`, tone: 'yellow' };
    return { text: `${daysLeft} days left`, tone: 'green' };
}
