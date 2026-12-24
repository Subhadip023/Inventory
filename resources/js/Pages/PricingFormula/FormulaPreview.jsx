import React from 'react';
import { formatCurrency } from '@/utils/formatCurrency';

const money = (v) => (v === null ? '—' : formatCurrency(v));

const Count = ({ label, value, tone = '' }) => (
    <span className={value > 0 ? tone : 'text-slate-500 dark:text-slate-400'}><b>{value}</b> {label}</span>
);

/** What a formula does to the shop's batches that have no typed price. `preview` comes from the server. */
export default function FormulaPreview({ preview, isWholesale }) {
    const { rows, total, changed, below_cost: belowCost, fallback } = preview;

    if (total === 0) {
        return <p className="text-sm text-slate-500 dark:text-slate-400">No batches to preview: every batch in stock has its own {isWholesale ? 'wholesale rate' : 'selling price'}, or there is no stock.</p>;
    }

    return (
        <div className="text-sm text-slate-800 dark:text-slate-100">
            <div className="mb-2 flex flex-wrap gap-x-4">
                <Count label={`of ${total} batch(es) change`} value={changed} tone="text-blue-600 dark:text-blue-400" />
                <Count label="below cost" value={belowCost} tone="text-red-600 dark:text-red-400" />
                <Count label="get no price from the formula" value={fallback} tone="text-amber-600 dark:text-amber-400" />
            </div>
            <div className="max-h-64 overflow-y-auto rounded border border-slate-200 dark:border-slate-700">
                <table className="w-full text-xs">
                    <thead className="sticky top-0 bg-slate-100 text-left dark:bg-slate-700">
                        <tr>
                            <th className="p-2">Medicine · batch</th>
                            <th className="p-2 text-right">Cost</th>
                            <th className="p-2 text-right">MRP</th>
                            <th className="p-2 text-right">{isWholesale ? 'Rate now' : 'Price now'}</th>
                            <th className="p-2 text-right">{isWholesale ? 'New rate' : 'New price'}</th>
                            <th className="p-2" />
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((r) => (
                            <tr key={r.id} className="border-t border-slate-200 dark:border-slate-700">
                                <td className="p-2">{r.name} · {r.batch_no}</td>
                                <td className="p-2 text-right font-mono">{money(r.cost)}</td>
                                <td className="p-2 text-right font-mono">{money(r.mrp)}</td>
                                <td className="p-2 text-right font-mono">{money(r.old)}</td>
                                <td className={`p-2 text-right font-mono ${r.changed ? 'font-bold' : ''}`}>{money(r.new)}</td>
                                <td className="p-2">
                                    {r.below_cost && <span className="text-red-600 dark:text-red-400">Below cost </span>}
                                    {r.fallback && <span className="text-amber-600 dark:text-amber-400">Formula not used</span>}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {total > rows.length && <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">Showing {rows.length} of {total}, problems first.</p>}
        </div>
    );
}
