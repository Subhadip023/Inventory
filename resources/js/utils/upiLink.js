/**
 * Link a UPI app opens when its QR is scanned, or null if the ID can't be one.
 * Without an amount the payer types it in.
 */
export default function upiLink({ upiId, name, amount = 0, note = '' }) {
    const id = (upiId || '').trim();
    if (!/^[\w.-]+@[a-z][a-z0-9.-]*$/i.test(id)) return null;

    // Kept short: a longer link makes a finer QR that is harder to scan. Other alphabets
    // take nine signs a letter; UPI apps show the bank's name for the ID in any case.
    const payee = (name || '').replace(/[^\x20-\x7E]/g, '').trim().slice(0, 25) || id.split('@')[0];
    const parts = [`pa=${id}`, `pn=${encodeURIComponent(payee)}`, 'cu=INR'];
    if (amount > 0) parts.push(`am=${Number(amount).toFixed(2)}`);
    // Some apps refuse signs such as "/" in the note.
    const plain = note.replace(/[^A-Za-z0-9-]+/g, '-');
    if (plain) parts.push(`tn=${plain}`);

    return `upi://pay?${parts.join('&')}`;
}
