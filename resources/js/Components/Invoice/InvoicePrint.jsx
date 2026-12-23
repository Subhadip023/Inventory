import React, { useEffect, useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import { HiArrowLeft, HiPrinter } from 'react-icons/hi';
import InvoiceSheet from '@/Components/Invoice/InvoiceSheet';

// How the half-A4 bills go onto paper. Remembered per browser.
const LAYOUTS = {
    a5: {
        label: 'A5 paper: 1 bill per sheet',
        hint: 'Choose A5 / landscape in the print dialog',
        css: `
            @page { size: A5 landscape; margin: 5mm; }
            @media print {
                /* 148mm less 2 x 5mm margin, minus a hair so it never spills to another page. */
                .invoice-sheet { width: auto !important; min-height: 137mm !important; padding: 0 !important; }
                .invoice-sheet:not(:last-child) { break-after: page; }
            }
        `,
    },
    a4x2: {
        label: 'A4 paper: 2 bills per sheet',
        hint: 'Choose A4 / portrait, margins "None" in the print dialog. Cut along the dotted line',
        css: `
            @page { size: A4 portrait; margin: 0; }
            @media print {
                /* Two halves of 297mm, minus a hair. */
                .invoice-sheet { min-height: 148mm !important; box-sizing: border-box; }
                .invoice-sheet:nth-child(odd):not(:last-child) { border-bottom: 1px dashed #888; }
                .invoice-sheet:nth-child(even):not(:last-child) { break-after: page; }
            }
        `,
    },
};

/** Width of a bill on screen: 210mm at 96 pixels an inch, plus a little air. */
const SHEET_PX = 794 + 16;

const STORAGE_KEY = 'invoice-print-layout';

/**
 * Print page for one or more invoices (see InvoiceSheet). Not wrapped in
 * DashboardLayout so it prints cleanly. ?print=1 opens the print dialog on load.
 */
export default function InvoicePrint({ invoices, title, backHref, backLabel }) {
    const [layout, setLayout] = useState(() => {
        const saved = typeof window !== 'undefined' ? window.localStorage.getItem(STORAGE_KEY) : null;
        return LAYOUTS[saved] ? saved : 'a5';
    });

    useEffect(() => {
        window.localStorage.setItem(STORAGE_KEY, layout);
    }, [layout]);

    useEffect(() => {
        if (new URLSearchParams(window.location.search).get('print') === '1') {
            // Give fonts and the logo a moment to load.
            const t = setTimeout(() => window.print(), 400);
            return () => clearTimeout(t);
        }
    }, []);

    // Shrink bills to fit a narrow screen. Printing always uses the real size.
    const [fit, setFit] = useState(1);
    useEffect(() => {
        const update = () => setFit(Math.min(1, document.documentElement.clientWidth / SHEET_PX));
        update();
        window.addEventListener('resize', update);
        return () => window.removeEventListener('resize', update);
    }, []);

    const current = LAYOUTS[layout];
    const sheets = layout === 'a4x2' ? Math.ceil(invoices.length / 2) : invoices.length;

    return (
        <>
            <Head title={title} />
            <style>{`
                @media screen { .invoice-sheet { zoom: ${fit}; } }
                @media print {
                    html, body { background: #fff !important; }
                    .invoice-sheet { box-shadow: none !important; margin: 0 !important; width: 210mm !important; }
                    .invoice-sheet thead { display: table-header-group; }
                    .invoice-sheet tr { break-inside: avoid; }
                }
                ${current.css}
            `}</style>

            {/* Toolbar (screen only) */}
            <div className="print:hidden sticky top-0 z-10 bg-slate-800 text-white">
                <div className="mx-auto flex max-w-[230mm] flex-wrap items-center justify-between gap-3 px-4 py-3">
                    <Link href={backHref} className="flex items-center gap-2 text-sm hover:underline">
                        <HiArrowLeft className="h-4 w-4" /> {backLabel}
                    </Link>
                    <div className="flex flex-col items-center text-xs">
                        <select
                            aria-label="Paper size"
                            value={layout}
                            onChange={(e) => setLayout(e.target.value)}
                            className="rounded border-slate-600 bg-slate-700 py-1 pl-2 pr-8 text-sm text-white"
                        >
                            {Object.entries(LAYOUTS).map(([key, l]) => (
                                <option key={key} value={key}>{l.label}</option>
                            ))}
                        </select>
                        <span className="mt-1 text-slate-300">
                            {invoices.length} bill{invoices.length === 1 ? '' : 's'} on {sheets} sheet{sheets === 1 ? '' : 's'} · {current.hint}
                        </span>
                    </div>
                    <button
                        onClick={() => window.print()}
                        className="flex items-center gap-2 rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold hover:bg-blue-700"
                    >
                        <HiPrinter className="h-5 w-5" /> Print / Save PDF
                    </button>
                </div>
            </div>

            <div className="min-h-screen space-y-6 bg-slate-200 py-6 dark:bg-slate-900 print:space-y-0 print:bg-white dark:print:bg-white print:py-0">
                {invoices.map((inv) => (
                    <InvoiceSheet key={inv.invoice.order_id} {...inv} />
                ))}
            </div>
        </>
    );
}
