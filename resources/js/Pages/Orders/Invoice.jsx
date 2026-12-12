import React, { useEffect } from 'react';
import { Head, Link } from '@inertiajs/react';
import { HiArrowLeft, HiPrinter } from 'react-icons/hi';
import amountInWords from '@/utils/amountInWords';

const money = (v) =>
    (Number(v) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const formatDateTime = (value) =>
    value
        ? new Date(value).toLocaleString('en-IN', {
              day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit',
              hour12: true, timeZone: 'Asia/Kolkata',
          })
        : '—';

const Line = ({ label, value }) =>
    value ? (
        <div>
            <span className="font-semibold">{label}:</span> {value}
        </div>
    ) : null;

const TotalRow = ({ label, value, strong = false, tone = '' }) => (
    <div className={`flex justify-between py-0.5 ${strong ? 'text-base font-bold border-t border-black mt-1 pt-1' : ''} ${tone}`}>
        <span>{label}</span>
        <span className="font-mono">{value < 0 ? '− ' : ''}₹{money(Math.abs(value))}</span>
    </div>
);

/**
 * Printable A4 tax invoice. Deliberately not wrapped in DashboardLayout so it
 * prints cleanly; colours are kept to black/grey for monochrome printers.
 */
export default function Invoice({ invoice, shop, customer, items, gst_summary = [], totals }) {
    useEffect(() => {
        if (new URLSearchParams(window.location.search).get('print') === '1') {
            // Give fonts and the logo a moment to load.
            const t = setTimeout(() => window.print(), 400);
            return () => clearTimeout(t);
        }
    }, []);

    const hasSchedule = items.some((i) => i.schedule);
    const statusLabel = { paid: 'PAID', partial: 'PARTLY PAID', unpaid: 'UNPAID' }[invoice.payment_status] || '';

    return (
        <>
            <Head title={`${invoice.number} · ${shop.name}`} />
            <style>{`
                @page { size: A4; margin: 10mm; }
                @media print {
                    html, body { background: #fff !important; }
                    .invoice-sheet { box-shadow: none !important; margin: 0 !important; width: auto !important; min-height: auto !important; padding: 0 !important; }
                    thead { display: table-header-group; }
                    tr { break-inside: avoid; }
                }
            `}</style>

            {/* Toolbar (screen only) */}
            <div className="print:hidden sticky top-0 z-10 bg-slate-800 text-white">
                <div className="mx-auto flex max-w-[210mm] items-center justify-between px-4 py-3">
                    <Link href={route('orders.show', invoice.order_id)} className="flex items-center gap-2 text-sm hover:underline">
                        <HiArrowLeft className="h-4 w-4" /> Back to order
                    </Link>
                    <button
                        onClick={() => window.print()}
                        className="flex items-center gap-2 rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold hover:bg-blue-700"
                    >
                        <HiPrinter className="h-5 w-5" /> Print / Save PDF
                    </button>
                </div>
            </div>

            <div className="min-h-screen bg-slate-200 py-6 print:bg-white print:py-0">
                <div className="invoice-sheet mx-auto min-h-[297mm] w-[210mm] bg-white p-[10mm] text-[12px] leading-snug text-black shadow-lg">
                    {/* Shop header */}
                    <header className="flex items-start justify-between gap-4 border-b-2 border-black pb-3">
                        <div className="flex items-start gap-3">
                            {shop.logo && <img src={shop.logo} alt="" className="h-16 w-16 object-contain" />}
                            <div>
                                <h1 className="text-2xl font-bold uppercase tracking-wide">{shop.name}</h1>
                                {shop.address && <div>{shop.address}</div>}
                                <div className="flex flex-wrap gap-x-4">
                                    <Line label="Phone" value={shop.phone} />
                                    <Line label="Email" value={shop.email} />
                                </div>
                                <div className="flex flex-wrap gap-x-4">
                                    <Line label="GSTIN" value={shop.gst_number} />
                                    <Line label="D.L. No." value={shop.dl_number} />
                                </div>
                            </div>
                        </div>
                        <div className="text-right">
                            <div className="text-lg font-bold uppercase">{shop.gst_number ? 'Tax Invoice' : 'Bill of Supply'}</div>
                            <div className="text-xs uppercase text-gray-600">{shop.type} Pharmacy</div>
                            {statusLabel && (
                                <div className="mt-2 inline-block border border-black px-2 py-0.5 text-xs font-bold">{statusLabel}</div>
                            )}
                        </div>
                    </header>

                    {/* Bill-to and invoice meta */}
                    <section className="grid grid-cols-2 gap-4 border-b border-black py-3">
                        <div>
                            <div className="mb-1 text-xs font-bold uppercase text-gray-600">Bill To</div>
                            {customer ? (
                                <>
                                    <div className="text-sm font-bold">{customer.name}</div>
                                    {customer.address && <div className="whitespace-pre-line">{customer.address}</div>}
                                    <Line label="Phone" value={customer.phone} />
                                    <Line label="GSTIN" value={customer.gst_number} />
                                    <Line label="D.L. No." value={customer.dl_number} />
                                </>
                            ) : (
                                <div className="text-sm font-bold">Cash Customer</div>
                            )}
                        </div>
                        <div className="text-right">
                            <Line label="Invoice No." value={invoice.number} />
                            <Line label="Date" value={formatDateTime(invoice.date)} />
                            <Line label="Billed by" value={invoice.billed_by} />
                            {invoice.payment_modes.length > 0 && (
                                <Line label="Payment" value={invoice.payment_modes.map((m) => (m === 'online' ? 'Online/UPI' : 'Cash')).join(', ')} />
                            )}
                        </div>
                    </section>

                    {/* Items */}
                    <table className="mt-3 w-full border-collapse text-[11px]">
                        <thead>
                            <tr className="border-y border-black bg-gray-100 text-left uppercase print:bg-gray-100">
                                <th className="px-1 py-1.5 w-6">#</th>
                                <th className="px-1 py-1.5">Product</th>
                                {hasSchedule && <th className="px-1 py-1.5">Sch.</th>}
                                <th className="px-1 py-1.5">HSN</th>
                                <th className="px-1 py-1.5">Batch</th>
                                <th className="px-1 py-1.5">Exp.</th>
                                <th className="px-1 py-1.5 text-right">MRP</th>
                                <th className="px-1 py-1.5 text-right">Qty</th>
                                <th className="px-1 py-1.5 text-right">Rate</th>
                                <th className="px-1 py-1.5 text-right">GST%</th>
                                <th className="px-1 py-1.5 text-right">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            {items.map((item, idx) => (
                                <tr key={item.id} className="border-b border-gray-300 align-top">
                                    <td className="px-1 py-1">{idx + 1}</td>
                                    <td className="px-1 py-1">
                                        <div className="font-semibold">{item.name}</div>
                                        {item.manufacturer && <div className="text-[10px] text-gray-600">{item.manufacturer}</div>}
                                    </td>
                                    {hasSchedule && <td className="px-1 py-1 font-bold">{item.schedule || ''}</td>}
                                    <td className="px-1 py-1 font-mono">{item.hsn || '—'}</td>
                                    <td className="px-1 py-1 font-mono">{item.batch_no || '—'}</td>
                                    <td className="px-1 py-1 font-mono">{item.expiry || '—'}</td>
                                    <td className="px-1 py-1 text-right font-mono">{item.mrp !== null ? money(item.mrp) : '—'}</td>
                                    <td className="px-1 py-1 text-right font-mono">{item.quantity}</td>
                                    <td className="px-1 py-1 text-right font-mono">{money(item.rate)}</td>
                                    <td className="px-1 py-1 text-right font-mono">{item.gst_rate}</td>
                                    <td className="px-1 py-1 text-right font-mono">{money(item.amount)}</td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="border-b border-black font-semibold">
                                <td className="px-1 py-1" colSpan={hasSchedule ? 7 : 6}>
                                    {items.length} item line(s)
                                </td>
                                <td className="px-1 py-1 text-right font-mono">{totals.total_quantity}</td>
                                <td className="px-1 py-1" colSpan={2} />
                                <td className="px-1 py-1 text-right font-mono">{money(items.reduce((sum, i) => sum + i.amount, 0))}</td>
                            </tr>
                        </tfoot>
                    </table>

                    {/* GST summary */}
                    {gst_summary.length > 0 && (
                        <table className="mt-3 w-full border-collapse text-[11px] break-inside-avoid">
                            <thead>
                                <tr className="border-y border-black text-left uppercase">
                                    <th className="px-1 py-1">GST Rate</th>
                                    <th className="px-1 py-1 text-right">Taxable Value</th>
                                    <th className="px-1 py-1 text-right">CGST</th>
                                    <th className="px-1 py-1 text-right">SGST</th>
                                    <th className="px-1 py-1 text-right">Total GST</th>
                                </tr>
                            </thead>
                            <tbody>
                                {gst_summary.map((g) => (
                                    <tr key={g.rate} className="border-b border-gray-300">
                                        <td className="px-1 py-0.5">{g.rate}%</td>
                                        <td className="px-1 py-0.5 text-right font-mono">{money(g.taxable)}</td>
                                        <td className="px-1 py-0.5 text-right font-mono">{money(g.cgst)} <span className="text-gray-500">@{g.rate / 2}%</span></td>
                                        <td className="px-1 py-0.5 text-right font-mono">{money(g.sgst)} <span className="text-gray-500">@{g.rate / 2}%</span></td>
                                        <td className="px-1 py-0.5 text-right font-mono">{money(g.tax)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}

                    {/* Totals */}
                    <section className="mt-3 grid grid-cols-5 gap-6 break-inside-avoid">
                        <div className="col-span-3 space-y-2">
                            <div>
                                <div className="text-xs font-bold uppercase text-gray-600">Amount in words</div>
                                <div className="font-semibold">{amountInWords(totals.net)}</div>
                            </div>
                            {shop.upi_id && totals.due > 0 && (
                                <div>
                                    <span className="font-semibold">Pay via UPI:</span> <span className="font-mono">{shop.upi_id}</span>
                                </div>
                            )}
                            <div className="text-[10px] text-gray-700">
                                {totals.prices_include_tax
                                    ? 'Rates are inclusive of GST.'
                                    : 'Rates are exclusive of GST; GST is charged on the taxable value.'}
                            </div>
                            {hasSchedule && (
                                <div className="text-[10px] text-gray-700">
                                    Items marked with a schedule (H / H1 / X) are prescription drugs and are sold only against a valid prescription.
                                </div>
                            )}
                        </div>
                        <div className="col-span-2">
                            <TotalRow label="Sub Total" value={totals.subtotal} />
                            {totals.discount > 0 && <TotalRow label={`Discount (${totals.discount_percent}%)`} value={-totals.discount} />}
                            <div className="my-1 border-t border-gray-300" />
                            <TotalRow label="Taxable Value" value={totals.taxable} />
                            <TotalRow label={totals.prices_include_tax ? 'GST (included)' : 'GST'} value={totals.tax} />
                            {totals.round_off !== 0 && <TotalRow label="Round Off" value={totals.round_off} />}
                            <TotalRow label="Net Amount" value={totals.net} strong />
                            <TotalRow label="Paid" value={totals.paid} />
                            {totals.due > 0 && <TotalRow label="Balance Due" value={totals.due} strong />}
                        </div>
                    </section>

                    {/* Footer */}
                    <footer className="mt-10 flex items-end justify-between break-inside-avoid">
                        <div className="text-[10px] text-gray-600">
                            <div>Please check medicines and expiry dates before leaving the counter.</div>
                            <div>This is a computer-generated invoice.</div>
                        </div>
                        <div className="text-center">
                            <div className="mb-8 text-xs">For <span className="font-bold">{shop.name}</span></div>
                            <div className="border-t border-black px-6 pt-1 text-xs">Authorised Signatory</div>
                        </div>
                    </footer>
                </div>
            </div>
        </>
    );
}
