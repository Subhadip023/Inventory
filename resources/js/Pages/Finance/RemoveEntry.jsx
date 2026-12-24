import React from 'react';
import { router } from '@inertiajs/react';
import ConfirmModal from '@/Components/Modal/ConfirmModal';
import { formatCurrency } from '@/utils/formatCurrency';

/** Asks before taking out a wrong entry. `entry` is { id, title, amount } or null. */
const RemoveEntry = ({ entry, onClose }) => (
    <ConfirmModal
        open={Boolean(entry)}
        title="Remove entry"
        confirmText="Remove entry"
        cancelText="Keep it"
        message={entry ? `Remove "${entry.title}" of ${formatCurrency(Math.abs(entry.amount))}? Do this only if it was entered by mistake.` : ''}
        onConfirm={() => router.delete(route('finance.entries.destroy', entry.id), { preserveScroll: true, onFinish: onClose })}
        onCancel={onClose}
    />
);

export default RemoveEntry;
