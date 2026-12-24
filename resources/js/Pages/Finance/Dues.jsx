import React from 'react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import StatCard from '@/Components/UI/StatCard';
import { round2 } from '@/utils/billing';
import { formatCurrency } from '@/utils/formatCurrency';
import DuesTable from './DuesTable';

const sum = (rows, key) => round2(rows.reduce((total, r) => total + r[key], 0));

/** Who owes the shop and whom it owes, the longest waiting first. */
const Dues = ({ customers, suppliers, customerAdvances, canOpenSuppliers }) => {
    const late = round2(sum(customers, 'up_to_60') + sum(customers, 'over_60'));

    return (
        <DashboardLayout head="Dues">
            <CardContainer className="w-full">
                <div className="mb-4 mt-4">
                    <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">Dues</h1>
                    <p className="text-sm text-slate-500 dark:text-slate-400">Unpaid bills on both sides, the longest waiting first.</p>
                </div>

                <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <StatCard label="Customers owe you" value={formatCurrency(sum(customers, 'due'))} sub={customerAdvances > 0 ? `You also hold ${formatCurrency(customerAdvances)} of customers' advances` : `${customers.length} customer(s)`} />
                    <StatCard label="Older than 30 days" value={formatCurrency(late)} tone={late > 0 ? 'text-red-600 dark:text-red-400' : undefined} sub="Of what customers owe you. Call them first." />
                    <StatCard label="You owe suppliers" value={formatCurrency(sum(suppliers, 'due'))} sub={`${suppliers.length} supplier(s)`} />
                </div>

                <h2 className="mb-2 text-lg font-bold text-slate-800 dark:text-white">Customers who owe you</h2>
                {customers.length === 0 ? <div className="py-6 text-center text-slate-400">No customer owes you money.</div>
                    : <DuesTable who="Customer" rows={customers} link={(id) => route('customers.show', id)} />}

                <h2 className="mb-2 mt-8 text-lg font-bold text-slate-800 dark:text-white">Suppliers you owe</h2>
                {suppliers.length === 0 ? <div className="py-6 text-center text-slate-400">You owe no supplier.</div>
                    : <DuesTable who="Supplier" rows={suppliers} link={(id) => (canOpenSuppliers ? route('suppliers.show', id) : null)} />}
            </CardContainer>
        </DashboardLayout>
    );
};

export default Dues;
