import React from 'react';
import { Link } from '@inertiajs/react';
import { HiPencilAlt } from 'react-icons/hi';

const FIELDS = [
    ['bill_prefix', 'Bill prefix'],
    ['reg_upi_id', 'UPI ID'],
    ['registration_number', 'Drug licence no.'],
    ['gst_number', 'GST number'],
];

/** The stores this user owns: what is printed on their bills, and a link to change it. */
export default function StoreSettings({ stores }) {
    return (
        <ul className="divide-y divide-slate-200 dark:divide-slate-700">
            {stores.map((store) => (
                <li key={store.id} className="flex flex-col gap-3 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-start sm:justify-between">
                    <div className="min-w-0">
                        <h3 className="font-semibold text-slate-800 dark:text-slate-100">
                            {store.name} <span className="text-xs font-normal text-slate-500 dark:text-slate-400">{store.type_name}</span>
                        </h3>
                        <dl className="mt-2 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                            {FIELDS.map(([key, label]) => (
                                <React.Fragment key={key}>
                                    <dt className="text-slate-500 dark:text-slate-400">{label}</dt>
                                    <dd className={store[key] ? 'break-all text-slate-800 dark:text-slate-100' : 'text-amber-700 dark:text-amber-400'}>{store[key] || 'Not set'}</dd>
                                </React.Fragment>
                            ))}
                        </dl>
                    </div>
                    <Link
                        href={route('shops.edit', store.id)}
                        className="flex shrink-0 items-center justify-center gap-1 rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700"
                    >
                        <HiPencilAlt className="h-5 w-5" /> Edit store
                    </Link>
                </li>
            ))}
        </ul>
    );
}
