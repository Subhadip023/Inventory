import React from 'react';
import InvoicePrint from '@/Components/Invoice/InvoicePrint';

/** One printable invoice. The bill itself is in Components/Invoice/InvoiceSheet. */
export default function Invoice(props) {
    return (
        <InvoicePrint
            invoices={[props]}
            title={`${props.invoice.number} · ${props.shop.name}`}
            backHref={route('orders.show', props.invoice.order_id)}
            backLabel="Back to order"
        />
    );
}
