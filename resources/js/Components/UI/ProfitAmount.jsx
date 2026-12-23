import React from 'react';
import { formatCurrency } from '@/utils/formatCurrency';

/** Profit from BillProfitService: green or red, with its margin. */
const ProfitAmount = ({ figures }) => {
    if (!figures || figures.profit === null) {
        return <span className="text-xs text-slate-400" title="Add the purchase price on Stock / Batches to see the profit">Cost missing</span>;
    }

    return (
        <span className={`whitespace-nowrap font-mono font-semibold ${figures.profit < 0 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400'}`}>
            {formatCurrency(figures.profit)}
            {(figures.margin !== null || figures.estimated) && (
                <span className="block text-xs font-normal">
                    {figures.margin !== null && `${figures.margin}%`}
                    {figures.estimated && <span className="ml-1 text-amber-600 dark:text-amber-400" title="Cost was not saved on this bill, so the batch's current purchase price is used">est.</span>}
                </span>
            )}
        </span>
    );
};

export default ProfitAmount;
