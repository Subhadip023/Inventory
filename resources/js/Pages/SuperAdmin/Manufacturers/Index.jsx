import React, { useRef, useState } from 'react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow, TextInput, Pagination, Tooltip } from 'flowbite-react';
import { FaSearch } from 'react-icons/fa';
import { HiPencilAlt, HiTrash, HiSwitchHorizontal, HiBan, HiCheckCircle } from 'react-icons/hi';
import AsyncSelect from 'react-select/async';
import axios from 'axios';
import { Link, router, useForm } from '@inertiajs/react';
import { toast } from 'react-toastify';
import CardContainer from '@/Components/UI/CardContainer';
import AddButton from '@/Components/Buttons/AddButton';
import CancelButton from '@/Components/Buttons/CancelButton';
import SaveButton from '@/Components/Buttons/SaveButton';
import FormInput from '@/Components/Form/FormInput';
import FormSelect from '@/Components/Form/FormSelect';
import Modal from '@/Components/Modal/Modal';
import ConfirmModal from '@/Components/Modal/ConfirmModal';

export default function Index({ manufacturers, filters = {} }) {
    const [search, setSearch] = useState(filters.search || '');
    const [status, setStatus] = useState(filters.status || 'all');
    const searchTimer = useRef(null);
    const mergeTimer = useRef(null);

    // Add / rename share one form; id set means rename.
    const [openForm, setOpenForm] = useState(false);
    const form = useForm({ id: null, name: '' });

    const [mergeSource, setMergeSource] = useState(null);
    const [mergeTarget, setMergeTarget] = useState(null);
    const mergeForm = useForm({ target_id: '' });

    const [deleting, setDeleting] = useState(null);
    const [toggling, setToggling] = useState(null);

    // Search and status always travel together; any change starts again at page 1.
    const visit = (overrides = {}) => router.get(route('superadmin.manufacturers.index'), {
        search: search.trim() || undefined,
        status: status !== 'all' ? status : undefined,
        ...overrides,
    }, { preserveState: true, preserveScroll: true, replace: true });

    const onSearch = (e) => {
        const text = e.target.value;
        setSearch(text);
        clearTimeout(searchTimer.current);
        searchTimer.current = setTimeout(() => visit({ search: text.trim() || undefined }), 350);
    };

    const onStatus = (e) => {
        setStatus(e.target.value);
        visit({ status: e.target.value !== 'all' ? e.target.value : undefined });
    };

    const confirmToggle = (e) => {
        e.preventDefault();
        router.patch(route('superadmin.manufacturers.toggle', toggling.id), {}, {
            preserveScroll: true,
            onFinish: () => setToggling(null),
        });
    };

    const openAdd = () => {
        form.clearErrors();
        form.setData({ id: null, name: '' });
        setOpenForm(true);
    };

    const openRename = (m) => {
        form.clearErrors();
        form.setData({ id: m.id, name: m.name });
        setOpenForm(true);
    };

    const closeForm = () => {
        setOpenForm(false);
        form.reset();
    };

    const submitForm = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: closeForm };
        if (form.data.id) form.put(route('superadmin.manufacturers.update', form.data.id), options);
        else form.post(route('superadmin.manufacturers.store'), options);
    };

    // Merge target picker: server search, without the manufacturer being merged.
    const loadTargets = (text) => new Promise((resolve) => {
        clearTimeout(mergeTimer.current);
        mergeTimer.current = setTimeout(() => {
            axios.get(route('superadmin.manufacturers.search'), { params: { q: text } })
                .then(({ data }) => resolve((data.data ?? [])
                    .filter(m => m.id !== mergeSource?.id)
                    .map(m => ({ value: m.id, label: m.name }))))
                .catch(() => resolve([]));
        }, 250);
    });

    const openMerge = (m) => {
        mergeForm.clearErrors();
        mergeForm.setData('target_id', '');
        setMergeTarget(null);
        setMergeSource(m);
    };

    const closeMerge = () => {
        setMergeSource(null);
        setMergeTarget(null);
        mergeForm.reset();
    };

    const submitMerge = (e) => {
        e.preventDefault();
        mergeForm.post(route('superadmin.manufacturers.merge', mergeSource.id), { preserveScroll: true, onSuccess: closeMerge });
    };

    const confirmDelete = (e) => {
        e.preventDefault();
        router.delete(route('superadmin.manufacturers.destroy', deleting.id), {
            preserveScroll: true,
            onError: (errors) => toast.error(errors.manufacturer || 'Could not delete.'),
            onFinish: () => setDeleting(null),
        });
    };

    const selectStyles = {
        control: (base) => ({ ...base, minHeight: '42px', borderRadius: '0.5rem', fontSize: '0.875rem' }),
        menu: (base) => ({ ...base, fontSize: '0.875rem' }),
    };

    return (
        <DashboardLayout head='Manufacturers'>
            <ConfirmModal
                open={!!deleting}
                title='Delete Manufacturer'
                message={`Delete ${deleting?.name}? Only manufacturers with no products can be deleted.`}
                confirmText='Delete'
                onConfirm={confirmDelete}
                onCancel={() => setDeleting(null)}
            />

            <ConfirmModal
                open={!!toggling}
                title={toggling?.is_active ? 'Disable Manufacturer' : 'Enable Manufacturer'}
                message={toggling?.is_active
                    ? `Disable ${toggling?.name}? Shops won't see its ${toggling?.universal_products_count} product(s) when adding new products, and it can't be given to products or imported. Existing stock and bills are not affected.`
                    : `Enable ${toggling?.name}? Its products become available to shops again.`}
                confirmText={toggling?.is_active ? 'Disable' : 'Enable'}
                onConfirm={confirmToggle}
                onCancel={() => setToggling(null)}
            />

            {/* Add / rename */}
            <Modal show={openForm} onClose={closeForm} maxWidth='md:w-1/2'>
                <form onSubmit={submitForm} className='mx-10 my-5'>
                    <h2 className='text-2xl font-bold text-mainColor my-6'>{form.data.id ? 'Rename' : 'Add'} Manufacturer</h2>
                    <FormInput
                        id='name'
                        label='Manufacturer Name'
                        type='text'
                        placeholder='e.g. Cipla Ltd'
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        error={form.errors.name}
                        required
                    />
                    {form.data.id && (
                        <p className='text-sm text-gray-500 dark:text-gray-400 mt-1'>Every product of this manufacturer shows the new name.</p>
                    )}
                    <div className='flex justify-end items-center gap-x-2 my-5'>
                        <CancelButton type='button' onClick={closeForm}>Cancel</CancelButton>
                        <SaveButton type='submit' disabled={form.processing}>{form.data.id ? 'Rename' : 'Save'}</SaveButton>
                    </div>
                </form>
            </Modal>

            {/* Merge */}
            <Modal show={!!mergeSource} onClose={closeMerge} maxWidth='md:w-1/2'>
                <form onSubmit={submitMerge} className='mx-10 my-5'>
                    <h2 className='text-2xl font-bold text-mainColor my-6'>Merge {mergeSource?.name}</h2>
                    <p className='text-sm text-gray-600 dark:text-gray-300 mb-4'>
                        Its {mergeSource?.universal_products_count ?? 0} product(s) move to the manufacturer you choose,
                        then <span className='font-semibold'>{mergeSource?.name}</span> is deleted. This can't be undone.
                    </p>
                    <label htmlFor='merge_target' className='mb-2 block text-sm font-medium text-gray-900 dark:text-white'>Merge into</label>
                    <AsyncSelect
                        key={mergeSource?.id}
                        inputId='merge_target'
                        cacheOptions={false}
                        defaultOptions
                        loadOptions={loadTargets}
                        value={mergeTarget}
                        onChange={(o) => { setMergeTarget(o); mergeForm.setData('target_id', o?.value ?? ''); }}
                        placeholder='Search manufacturer...'
                        loadingMessage={() => 'Searching...'}
                        noOptionsMessage={() => 'No manufacturer found'}
                        classNamePrefix='react-select'
                        menuPlacement='auto'
                        styles={selectStyles}
                    />
                    {mergeForm.errors.target_id && <div className='text-red-500 text-sm mt-1'>{mergeForm.errors.target_id}</div>}
                    <div className='flex justify-end items-center gap-x-2 my-5'>
                        <CancelButton type='button' onClick={closeMerge}>Cancel</CancelButton>
                        <SaveButton type='submit' disabled={mergeForm.processing || !mergeTarget}>Merge</SaveButton>
                    </div>
                </form>
            </Modal>

            <CardContainer className='w-full'>
                <h1 className='text-3xl font-bold text-mainColor mt-6 mb-4'>Manufacturers</h1>

                <div className='flex flex-col sm:flex-row items-center justify-between w-full mb-4 gap-4'>
                    <div className='w-full sm:w-1/2'>
                        <TextInput icon={FaSearch} placeholder='Search manufacturer...' value={search} onChange={onSearch} />
                    </div>
                    <div className='flex items-end gap-2'>
                        <FormSelect
                            id='status'
                            label='Status'
                            width='w-40'
                            value={status}
                            onChange={onStatus}
                            options={[
                                { id: 'all', name: 'All' },
                                { id: 'active', name: 'Active' },
                                { id: 'disabled', name: 'Disabled' },
                            ]}
                        />
                        <div className='my-2'><AddButton onClick={openAdd}>Add Manufacturer</AddButton></div>
                    </div>
                </div>

                <div className='overflow-x-auto w-full'>
                    <Table hoverable>
                        <TableHead>
                            <TableRow>
                                <TableHeadCell>Name</TableHeadCell>
                                <TableHeadCell>Products</TableHeadCell>
                                <TableHeadCell>Status</TableHeadCell>
                                <TableHeadCell><span className='sr-only'>Actions</span></TableHeadCell>
                            </TableRow>
                        </TableHead>
                        <TableBody className='divide-y'>
                            {manufacturers.data.length === 0 && (
                                <TableRow>
                                    <TableCell colSpan={4} className='text-center py-6 text-gray-500 dark:text-gray-400'>No manufacturers found.</TableCell>
                                </TableRow>
                            )}
                            {manufacturers.data.map((m) => (
                                <TableRow key={m.id}>
                                    <TableCell className={`font-semibold ${m.is_active ? 'text-gray-900 dark:text-white' : 'text-gray-400'}`}>{m.name}</TableCell>
                                    <TableCell>
                                        {m.universal_products_count > 0 ? (
                                            <Link href={route('universal-products.index', { manufacturer_id: m.id })} className='text-blue-600 dark:text-blue-400 hover:underline'>
                                                {m.universal_products_count}
                                            </Link>
                                        ) : <span className='text-gray-400'>0</span>}
                                    </TableCell>
                                    <TableCell>
                                        {m.is_active
                                            ? <span className='px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300'>Active</span>
                                            : <span className='px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-200 text-gray-600 dark:bg-gray-700 dark:text-gray-300'>Disabled</span>}
                                    </TableCell>
                                    <TableCell>
                                        <div className='flex items-center justify-end gap-3 text-lg'>
                                            <Tooltip content={m.is_active ? 'Disable (stopped selling)' : 'Enable'}>
                                                <button type='button' onClick={() => setToggling(m)} className={m.is_active ? 'text-gray-500 dark:text-gray-400 hover:text-gray-800' : 'text-green-600 dark:text-green-400 hover:text-green-800'}>
                                                    {m.is_active ? <HiBan /> : <HiCheckCircle />}
                                                </button>
                                            </Tooltip>
                                            <Tooltip content='Rename'>
                                                <button type='button' onClick={() => openRename(m)} className='text-blue-600 dark:text-blue-400 hover:text-blue-800'><HiPencilAlt /></button>
                                            </Tooltip>
                                            <Tooltip content='Merge into another'>
                                                <button type='button' onClick={() => openMerge(m)} className='text-amber-600 dark:text-amber-400 hover:text-amber-800'><HiSwitchHorizontal /></button>
                                            </Tooltip>
                                            <Tooltip content={m.universal_products_count > 0 ? 'Has products: merge instead' : 'Delete'}>
                                                <button
                                                    type='button'
                                                    onClick={() => setDeleting(m)}
                                                    disabled={m.universal_products_count > 0}
                                                    className='text-red-600 dark:text-red-400 hover:text-red-800 disabled:text-gray-300 disabled:cursor-not-allowed'
                                                >
                                                    <HiTrash />
                                                </button>
                                            </Tooltip>
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                {manufacturers.last_page > 1 && (
                    <div className='flex justify-center my-4'>
                        <Pagination
                            currentPage={manufacturers.current_page}
                            totalPages={manufacturers.last_page}
                            onPageChange={(page) => visit({ page })}
                            showIcons
                        />
                    </div>
                )}
            </CardContainer>
        </DashboardLayout>
    );
}
