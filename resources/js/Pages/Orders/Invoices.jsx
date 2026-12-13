import React from 'react';
import InvoicePrint from '@/Components/Invoice/InvoicePrint';

/** Several invoices, printed in one go from the Orders list. */
export default function Invoices({ invoices }) {
    return (
        <InvoicePrint
            invoices={invoices}
            title={`${invoices.length} invoices · ${invoices[0]?.shop.name ?? ''}`}
            backHref={route('orders.index')}
            backLabel="Back to orders"
        />
    );
}
