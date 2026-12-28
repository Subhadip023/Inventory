import React from 'react';
import { QRCodeSVG } from 'qrcode.react';
import amountInWords from '@/utils/amountInWords';
import upiLink from '@/utils/upiLink';

const money = (v) =>
    (Number(v) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const formatDateTime = (value) =>
    value
        ? new Date(value).toLocaleString('en-IN', {
              day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit',
              hour12: true, timeZone: 'Asia/Kolkata',
          })
        : '—';

/** A calendar day as 20 Dec 2026. */
const formatDay = (day) => new Date(`${day}T00:00:00Z`).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });

const TotalRow = ({ label, value, strong = false, tone = '' }) => (
    <div className={`flex justify-between ${strong ? 'text-[11px] font-bold border-t border-black mt-0.5 pt-0.5' : ''} ${tone}`}>
        <span>{label}</span>
        <span className="font-mono">{value < 0 ? '− ' : ''}₹{money(Math.abs(value))}</span>
    </div>
);

/**
 * One printed bill, sized for half an A4 sheet (210 x 148 mm), laid out like a
 * distributor's GST invoice. Black/grey only, for monochrome printers.
 * Page size and page breaks are set by InvoicePrint, which wraps one or more of these.
 */
export default function InvoiceSheet({ copy = null, invoice, place_of_supply, is_interstate = false, shop, customer, items, gst_summary = [], totals }) {
    const statusLabel = invoice.cancelled_at ? 'CANCELLED' : { paid: 'PAID', partial: 'PARTLY PAID', unpaid: 'UNPAID' }[invoice.payment_status] || '';
    // Off for shops without a GSTIN, which may not charge GST.
    const showGst = totals.show_gst;
    const hasSchedule = items.some((i) => i.schedule);
    const hasDiscount = items.some((i) => i.discount > 0);
    // Within the state GST is split equally into CGST and SGST (as in the summary); to another state it is all IGST.
    const taxes = is_interstate ? ['IGST'] : ['CGST', 'SGST'];
    const split = (tax) => {
        if (is_interstate) return [tax];
        const cgst = Math.round((tax / 2) * 100) / 100;
        return [cgst, Math.round((tax - cgst) * 100) / 100];
    };
    const sum = (key) => items.reduce((s, i) => s + (Number(i[key]) || 0), 0);
    const taxTotals = taxes.map((_, n) => items.reduce((s, i) => s + split(i.tax)[n], 0));
    const savings = totals.mrp_value > 0 ? Math.max(0, totals.mrp_value - totals.net) : 0;

    // What is owed on earlier bills. Only information: it is not part of this bill's amount.
    const { previous } = totals;
    const toPay = totals.due + (previous ? previous.amount - previous.settled : 0);

    // Nothing is to be paid on a cancelled bill or a return. The QR carries all that is still due,
    // or when nothing is, this bill's whole amount, less returns.
    const showUpi = shop.upi_id && !invoice.cancelled_at && !invoice.against;
    const isDue = toPay > 0;
    const upiQr = showUpi ? upiLink({ upiId: shop.upi_id, name: shop.name, amount: isDue ? toPay : totals.net - totals.returned, note: invoice.number }) : null;

    const th = 'border border-black px-0.5 py-0.5 font-semibold';
    const td = 'border-x border-black px-0.5 py-[1px]';
    const num = `${td} text-right font-mono`;

    return (
        <div className="invoice-sheet mx-auto flex min-h-[148mm] w-[210mm] flex-col bg-white p-[5mm] text-[9px] leading-tight text-black shadow-lg">
            <div className="relative flex flex-1 flex-col border border-black">
                {invoice.cancelled_at && (
                    <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
                        <span className="-rotate-[20deg] border-4 border-gray-400 px-6 py-2 text-[52px] font-bold leading-none tracking-widest text-gray-400 opacity-60">CANCELLED</span>
                    </div>
                )}
                {/* Header: shop | title | invoice details */}
                <header className="grid grid-cols-[1fr_auto_1fr] border-b border-black">
                    <div className="flex items-start gap-1.5 p-1">
                        {shop.logo && <img src={shop.logo} alt="" className="h-9 w-9 object-contain" />}
                        <div>
                            <div className="text-[13px] font-bold uppercase leading-none">{shop.name}</div>
                            {shop.address && <div>{shop.address}</div>}
                            <div>
                                {[shop.phone && `Ph: ${shop.phone}`, shop.email].filter(Boolean).join(' · ')}
                            </div>
                            <div>
                                {shop.gst_number && <><b>GSTIN:</b> {shop.gst_number} </>}
                                {shop.dl_number && <><b>D.L. No.:</b> {shop.dl_number}</>}
                            </div>
                        </div>
                    </div>
                    <div className="flex flex-col items-center justify-center border-x border-black px-2 text-center">
                        <div className="text-[11px] font-bold uppercase">{invoice.title ?? (shop.gst_number ? 'Tax Invoice' : 'Invoice')}</div>
                        {copy && <div className="whitespace-nowrap text-[8px] uppercase">{copy}</div>}
                        <div className="uppercase text-gray-600">{shop.type}</div>
                        {statusLabel && <div className="mt-0.5 border border-black px-1 font-bold">{statusLabel}</div>}
                    </div>
                    <div className="flex items-start justify-between gap-1">
                    <div className="grid grid-cols-[auto_1fr] content-start gap-x-1.5 p-1">
                        <b>{invoice.against ? 'Return No.' : 'Invoice No.'}</b><span className="font-mono font-bold">{invoice.number}</span>
                        <b>Date</b><span>{formatDateTime(invoice.date)}</span>
                        {invoice.billed_by && <><b>{invoice.against ? 'Made by' : 'Billed by'}</b><span>{invoice.billed_by}</span></>}
                        {invoice.against && <><b>Against Bill</b><span><span className="font-mono">{invoice.against.number}</span>, {formatDateTime(invoice.against.date)}</span></>}
                        {invoice.payment_modes.length > 0 && (
                            <><b>Payment</b><span>{invoice.payment_modes.map((m) => (m === 'online' ? 'Online/UPI' : 'Cash')).join(', ')}</span></>
                        )}
                    </div>
                    {upiQr && (
                        <div className="shrink-0 p-0.5 text-center text-[7.5px]">
                            {/* Smooth edges: rounded to whole pixels, an ordinary screen can't be scanned. */}
                            <QRCodeSVG value={upiQr} level="L" marginSize={2} title="UPI QR code" className="mx-auto h-[22mm] w-[22mm] [&_path]:[shape-rendering:geometricPrecision]" />
                            {isDue && <div>Scan to pay <b>₹{money(toPay)}</b></div>}
                        </div>
                    )}
                    </div>
                </header>

                {/* Bill to */}
                <section className="flex flex-wrap gap-x-3 border-b border-black px-1 py-0.5">
                    <span><b>Bill To:</b> <span className="font-bold uppercase">{customer ? customer.name : 'Cash Customer'}</span></span>
                    {customer?.address && <span>{customer.address.replace(/\s*\n\s*/g, ', ')}</span>}
                    {place_of_supply && <span><b>Place of Supply:</b> {place_of_supply}</span>}
                    {customer?.phone && <span><b>Ph:</b> {customer.phone}</span>}
                    {customer?.gst_number && <span><b>GSTIN:</b> {customer.gst_number}</span>}
                    {customer?.dl_number && <span><b>D.L. No.:</b> {customer.dl_number}</span>}
                </section>

                {/* Items */}
                <table className="w-full flex-1 border-collapse text-[8.5px]">
                    <thead>
                        <tr className="bg-gray-100 text-center uppercase print:bg-gray-100">
                            <th className={`${th} w-4`}>#</th>
                            <th className={`${th} text-left`}>Item Name</th>
                            <th className={th}>Mfg</th>
                            <th className={th}>HSN</th>
                            <th className={th}>Batch</th>
                            <th className={th}>Exp</th>
                            <th className={th}>Qty</th>
                            <th className={th}>MRP</th>
                            <th className={th}>Rate</th>
                            {hasDiscount && <th className={th}>Disc</th>}
                            {showGst && (
                                <>
                                    <th className={th}>Taxable</th>
                                    {taxes.map((t) => <React.Fragment key={t}><th className={th}>{t}%</th><th className={th}>{t}</th></React.Fragment>)}
                                </>
                            )}
                            <th className={th}>Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        {items.map((item, idx) => {
                            return (
                                <tr key={item.id} className="align-top">
                                    <td className={`${td} text-center`}>{idx + 1}</td>
                                    <td className={`${td} font-semibold uppercase`}>
                                        {item.name}
                                        {item.schedule && <span className="ml-1 border border-black px-0.5 text-[7px]">{item.schedule}</span>}
                                    </td>
                                    <td className={`${td} max-w-[22mm] truncate`} title={item.manufacturer || ''}>{item.manufacturer || ''}</td>
                                    <td className={`${td} font-mono`}>{item.hsn || ''}</td>
                                    <td className={`${td} font-mono`}>{item.batch_no || ''}</td>
                                    <td className={`${td} font-mono`}>{item.expiry || ''}</td>
                                    <td className={`${num} whitespace-nowrap`}>{item.quantity}{item.unit && <span className="font-sans text-[7.5px]"> {item.unit}</span>}</td>
                                    <td className={num}>{item.mrp !== null ? money(item.mrp) : ''}</td>
                                    <td className={num}>{money(item.rate)}</td>
                                    {hasDiscount && <td className={num}>{item.discount > 0 ? money(item.discount) : ''}</td>}
                                    {showGst && (
                                        <>
                                            <td className={num}>{money(item.taxable)}</td>
                                            {split(item.tax).map((amount, n) => (
                                                <React.Fragment key={taxes[n]}><td className={num}>{item.gst_rate / taxes.length}</td><td className={num}>{money(amount)}</td></React.Fragment>
                                            ))}
                                        </>
                                    )}
                                    <td className={`${num} font-semibold`}>{money(item.amount)}</td>
                                </tr>
                            );
                        })}
                        {/* Stretches the column lines to the bottom of the items area. */}
                        <tr className="h-full">
                            {Array.from({ length: 10 + (hasDiscount ? 1 : 0) + (showGst ? 1 + 2 * taxes.length : 0) }).map((_, i) => <td key={i} className={td} />)}
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr className="font-semibold">
                            <td className={`${th} text-left`} colSpan={6}>{items.length} item(s)</td>
                            <td className={`${th} text-right font-mono`}>{totals.total_quantity}</td>
                            <td className={th} colSpan={2} />
                            {hasDiscount && <td className={`${th} text-right font-mono`}>{money(sum('discount'))}</td>}
                            {showGst && (
                                <>
                                    <td className={`${th} text-right font-mono`}>{money(sum('taxable'))}</td>
                                    {taxTotals.map((total, n) => <React.Fragment key={taxes[n]}><td className={th} /><td className={`${th} text-right font-mono`}>{money(total)}</td></React.Fragment>)}
                                </>
                            )}
                            <td className={`${th} text-right font-mono`}>{money(sum('amount'))}</td>
                        </tr>
                    </tfoot>
                </table>

                {/* Footer: GST summary + notes | totals */}
                <section className="grid grid-cols-[1fr_52mm] break-inside-avoid">
                    <div className="space-y-0.5 border-r border-black p-1">
                        {gst_summary.length > 0 && (
                            <table className="border-collapse text-[8px]">
                                <thead>
                                    <tr>
                                        <th className={th}>GST %</th>
                                        <th className={th}>Taxable</th>
                                        {taxes.map((t) => <th key={t} className={th}>{t}</th>)}
                                        <th className={th}>Total GST</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {gst_summary.map((g) => (
                                        <tr key={g.rate}>
                                            <td className={`${th} font-normal`}>{g.rate}%</td>
                                            <td className={`${th} text-right font-mono font-normal`}>{money(g.taxable)}</td>
                                            {(is_interstate ? [g.tax] : [g.cgst, g.sgst]).map((v, n) => <td key={taxes[n]} className={`${th} text-right font-mono font-normal`}>{money(v)}</td>)}
                                            <td className={`${th} text-right font-mono font-normal`}>{money(g.tax)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                        <div><b>Rs. in words:</b> {amountInWords(totals.net)}</div>
                        {invoice.reason && <div><b>Reason for return:</b> {invoice.reason}</div>}
                        {totals.mrp_value > 0 && (
                            <div>
                                <b>Customer's sales value (MRP):</b> ₹{money(totals.mrp_value)}
                                {savings > 0 && <> · <b>You save:</b> ₹{money(savings)}</>}
                            </div>
                        )}
                        {previous && (
                            <div>
                                <b>Previous balance from:</b>{' '}
                                {previous.bills.map((b) => `${b.number} (${formatDay(b.date)}) ₹${money(b.due)}`).join(', ')}
                                {previous.more > 0 && ` + ${previous.more} more`}
                            </div>
                        )}
                        {showUpi && <div><b>{isDue ? 'Pay via UPI:' : 'UPI ID:'}</b> <span className="font-mono">{shop.upi_id}</span></div>}
                        {invoice.note && <div className="whitespace-pre-line text-[8px]"><b>Terms:</b>{'\n'}{invoice.note}</div>}
                        <div className="text-[7.5px] text-gray-700">
                            {!showGst && 'GST not charged: seller is not registered under GST.'}
                            {showGst && (totals.prices_include_tax ? 'Rates are inclusive of GST.' : 'Rates are exclusive of GST; GST is charged on the taxable value.')}
                            {!invoice.against && hasSchedule && ' Items marked H / H1 / X are sold only against a valid prescription.'}
                            {!invoice.against && ' Please check medicines and expiry dates before leaving the counter.'}
                        </div>
                    </div>
                    <div className="flex flex-col p-1">
                        <TotalRow label="Sub Total" value={totals.subtotal} />
                        {totals.discount > 0 && <TotalRow label={totals.discount_percent > 0 ? `Discount (${totals.discount_percent}%)` : 'Discount'} value={-totals.discount} />}
                        {showGst && <TotalRow label="Taxable Value" value={totals.taxable} />}
                        {showGst && <TotalRow label={`${is_interstate ? 'IGST' : 'GST'}${totals.prices_include_tax ? ' (included)' : ''}`} value={totals.tax} />}
                        {totals.round_off !== 0 && <TotalRow label="Round Off" value={totals.round_off} />}
                        <TotalRow label={invoice.against ? 'Value Returned' : 'Net Amount'} value={totals.net} strong />
                        {totals.settled?.map((r) => <TotalRow key={r.label} label={r.label} value={r.value} />)}
                        {totals.returned > 0 && <TotalRow label="Items Returned" value={-totals.returned} />}
                        {totals.paid - (totals.advance_used || 0) > 0 && <TotalRow label="Paid" value={totals.paid - (totals.advance_used || 0)} />}
                        {totals.advance_used > 0 && <TotalRow label="Advance Used" value={totals.advance_used} />}
                        {totals.due > 0 && <TotalRow label="Balance Due" value={totals.due} strong />}
                        {previous && <TotalRow label="Previous Balance" value={previous.amount} />}
                        {previous?.settled > 0 && <TotalRow label="Settled Since" value={-previous.settled} />}
                        {previous && toPay > 0 && <TotalRow label="Total to Pay" value={toPay} strong />}
                        <div className="mt-auto pt-3 text-center">
                            <div>For <b>{shop.name}</b></div>
                            <div className="mt-4 border-t border-black pt-0.5">Authorised Signatory</div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    );
}
