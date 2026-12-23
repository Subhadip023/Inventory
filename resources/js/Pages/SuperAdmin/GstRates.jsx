import React, { useState } from 'react';
import axios from 'axios';
import { router, useForm } from '@inertiajs/react';
import { Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from 'flowbite-react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import AddButton from '@/Components/Buttons/AddButton';
import CancelButton from '@/Components/Buttons/CancelButton';
import SaveButton from '@/Components/Buttons/SaveButton';
import Modal from '@/Components/Modal/Modal';
import ConfirmModal from '@/Components/Modal/ConfirmModal';
import FormInput from '@/Components/Form/FormInput';
import FormSelect from '@/Components/Form/FormSelect';
import Icons from '@/Components/UI/Icons';

/**
 * GST by HSN: rules that suggest a product's GST rate from its HSN code,
 * and a preview-then-apply tool to update the whole catalogue when rates change.
 */
function GstRates({ rules, slabs }) {
    const [formOpen, setFormOpen] = useState(false);
    const [deleting, setDeleting] = useState(null);
    const [preview, setPreview] = useState(null); // { rule, count, items } while open
    const [loadingPreview, setLoadingPreview] = useState(null);

    const form = useForm({ id: null, hsn_prefix: '', gst_rate: '', description: '', effective_from: '' });

    const openAdd = () => {
        form.reset();
        form.clearErrors();
        setFormOpen(true);
    };

    const openEdit = (rule) => {
        form.clearErrors();
        form.setData({ id: rule.id, hsn_prefix: rule.hsn_prefix, gst_rate: String(rule.gst_rate), description: rule.description || '', effective_from: rule.effective_from });
        setFormOpen(true);
    };

    const save = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => { setFormOpen(false); form.reset(); } };
        form.data.id
            ? form.put(route('superadmin.gst-rates.update', form.data.id), options)
            : form.post(route('superadmin.gst-rates.store'), options);
    };

    const openPreview = (rule) => {
        setLoadingPreview(rule.id);
        axios.get(route('superadmin.gst-rates.preview', rule.id))
            .then(({ data }) => setPreview({ rule, ...data }))
            .finally(() => setLoadingPreview(null));
    };

    const apply = () => {
        router.post(route('superadmin.gst-rates.apply', preview.rule.id), {}, {
            preserveScroll: true,
            onFinish: () => setPreview(null),
        });
    };

    return (
        <DashboardLayout head={'GST by HSN'}>
            <ConfirmModal
                open={!!deleting}
                title="Delete rule"
                message={`Delete the rule for HSN ${deleting?.hsn_prefix}* (${deleting?.gst_rate}%)? Products keep their current GST rate.`}
                onConfirm={() => router.delete(route('superadmin.gst-rates.destroy', deleting.id), { preserveScroll: true, onFinish: () => setDeleting(null) })}
                onCancel={() => setDeleting(null)}
            />

            {/* Add / edit rule */}
            <Modal show={formOpen} onClose={() => setFormOpen(false)} maxWidth="md:w-1/3">
                <form onSubmit={save} className="px-8 py-5">
                    <h2 className="text-2xl sm:text-3xl font-bold text-mainColor mt-2 mb-4">{form.data.id ? 'Edit' : 'Add'} GST rule</h2>
                    <FormInput id="hsn_prefix" label="HSN code or prefix *" placeholder="e.g. 30 or 3004 or 30049099" value={form.data.hsn_prefix} onChange={(e) => form.setData('hsn_prefix', e.target.value)} error={form.errors.hsn_prefix} />
                    <p className="text-xs text-gray-500 dark:text-gray-400 -mt-1 mb-2">A longer code wins over a shorter one: a rule for 300490 overrides the rule for 30.</p>
                    <FormSelect
                        id="gst_rate"
                        label="GST rate *"
                        options={[{ id: '', name: 'Select slab' }, ...slabs.map((r) => ({ id: String(r), name: `${r}%` }))]}
                        value={form.data.gst_rate}
                        onChange={(e) => form.setData('gst_rate', e.target.value)}
                        error={form.errors.gst_rate}
                    />
                    <FormInput id="effective_from" type="date" label="Effective from *" value={form.data.effective_from} onChange={(e) => form.setData('effective_from', e.target.value)} error={form.errors.effective_from} />
                    <FormInput id="description" label="Note" placeholder="e.g. Notification 9/2025-CT(Rate)" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} error={form.errors.description} />
                    <div className="flex justify-end gap-x-2 mt-4">
                        <CancelButton type="button" onClick={() => setFormOpen(false)}>Cancel</CancelButton>
                        <SaveButton type="submit" disable={form.processing}>Save</SaveButton>
                    </div>
                </form>
            </Modal>

            {/* Preview before applying to the catalogue */}
            <Modal show={!!preview} onClose={() => setPreview(null)} maxWidth="md:w-2/3">
                {preview && (
                    <div className="px-8 py-5">
                        <h2 className="text-2xl sm:text-3xl font-bold text-mainColor mt-2 mb-4">
                            Apply {preview.rule.gst_rate}% to HSN {preview.rule.hsn_prefix}*
                        </h2>
                        {preview.count === 0 ? (
                            <p className="text-sm text-gray-600 dark:text-gray-300">Every product under this rule already has {preview.rule.gst_rate}% GST. Nothing to change.</p>
                        ) : (
                            <>
                                <p className="text-sm text-gray-700 dark:text-gray-200 mb-3">
                                    <strong>{preview.count}</strong> catalogue product{preview.count === 1 ? '' : 's'} will change.
                                    Old bills are not affected. Check the list for exceptions (e.g. Nil-rated life-saving drugs) and fix those individually afterwards.
                                </p>
                                <div className="max-h-80 overflow-y-auto border rounded dark:border-gray-600">
                                    <table className="w-full text-sm">
                                        <thead className="bg-gray-100 dark:bg-gray-700 sticky top-0">
                                            <tr><th className="text-left p-2">Product</th><th className="text-left p-2">HSN</th><th className="text-right p-2">Now</th><th className="text-right p-2">New</th></tr>
                                        </thead>
                                        <tbody>
                                            {preview.items.map((p) => (
                                                <tr key={p.id} className="border-t dark:border-gray-600">
                                                    <td className="p-2">{p.name}<span className="text-xs text-gray-500 dark:text-gray-400 block">{p.manufacturer}</span></td>
                                                    <td className="p-2 font-mono text-xs">{p.hsn_code}</td>
                                                    <td className="p-2 text-right font-mono">{p.from === null ? 'Missing' : `${p.from}%`}</td>
                                                    <td className="p-2 text-right font-mono font-bold">{p.to}%</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                {preview.count > preview.items.length && <p className="text-xs text-gray-500 dark:text-gray-400 mt-1">Showing first {preview.items.length}.</p>}
                            </>
                        )}
                        <div className="flex justify-end gap-x-2 mt-4">
                            <CancelButton type="button" onClick={() => setPreview(null)}>Close</CancelButton>
                            {preview.count > 0 && <SaveButton type="button" onClick={apply}>Update {preview.count} product{preview.count === 1 ? '' : 's'}</SaveButton>}
                        </div>
                    </div>
                )}
            </Modal>

            <CardContainer className="w-full">
                <h1 className="text-2xl sm:text-3xl font-bold text-mainColor mt-2 mb-4">GST by HSN</h1>
                <p className="text-sm text-gray-600 dark:text-gray-300 -mt-4 mb-4 max-w-3xl">
                    Rules suggest a product's GST rate from its HSN code and flag products whose rate doesn't match.
                    When the government changes a rate, add a rule with the new rate and its start date, then use <strong>Preview &amp; apply</strong> to update the catalogue.
                    Bills already made keep the rate they were made with.
                </p>
                <div className="my-5 flex justify-end">
                    <AddButton onClick={openAdd}>Add rule</AddButton>
                </div>
                <Table hoverable className="w-full">
                    <TableHead>
                        <TableRow>
                            <TableHeadCell>HSN</TableHeadCell>
                            <TableHeadCell>GST</TableHeadCell>
                            <TableHeadCell>Effective from</TableHeadCell>
                            <TableHeadCell>Note</TableHeadCell>
                            <TableHeadCell>Catalogue</TableHeadCell>
                            <TableHeadCell><span className="sr-only">Actions</span></TableHeadCell>
                        </TableRow>
                    </TableHead>
                    <TableBody className="divide-y">
                        {rules.length === 0 && (
                            <TableRow><TableCell colSpan={6} className="text-center text-gray-500 dark:text-gray-400">No rules yet.</TableCell></TableRow>
                        )}
                        {rules.map((rule) => (
                            <TableRow key={rule.id}>
                                <TableCell className="font-mono">{rule.hsn_prefix}*</TableCell>
                                <TableCell className="font-bold">{rule.gst_rate}%</TableCell>
                                <TableCell>
                                    {rule.effective_from}
                                    {!rule.in_force && <span className="ml-1 text-xs text-amber-600 dark:text-amber-400 font-semibold">(upcoming)</span>}
                                </TableCell>
                                <TableCell className="text-xs text-gray-600 dark:text-gray-300 max-w-xs">{rule.description}</TableCell>
                                <TableCell>
                                    {!rule.in_force ? (
                                        <span className="text-xs text-gray-400">Starts later</span>
                                    ) : rule.mismatches > 0 ? (
                                        <button type="button" onClick={() => openPreview(rule)} className="text-xs font-semibold text-amber-700 dark:text-amber-400 underline">
                                            {loadingPreview === rule.id ? 'Loading…' : `${rule.mismatches} differ · Preview & apply`}
                                        </button>
                                    ) : (
                                        <span className="text-xs text-green-600 dark:text-green-400 font-semibold">All match</span>
                                    )}
                                </TableCell>
                                <TableCell className="whitespace-nowrap">
                                    <button type="button" onClick={() => openEdit(rule)} title="Edit"><Icons name="edit" className="text-mainColor" /></button>
                                    <button type="button" onClick={() => setDeleting(rule)} title="Delete"><Icons name="delete" /></button>
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </CardContainer>
        </DashboardLayout>
    );
}

export default GstRates;
