import React, { useEffect, useRef, useState } from 'react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow, TextInput, Pagination, Tooltip } from "flowbite-react";
import paginationOptions from '@/utils/paginationOptions';
import CardContainer from '@/Components/UI/CardContainer';
import AddButton from '@/Components/Buttons/AddButton';
import { FaSearch } from "react-icons/fa";
import { HiPlusCircle, HiPencilAlt } from 'react-icons/hi';
import axios from 'axios';
import AsyncSelect from 'react-select/async';
import AsyncCreatableSelect from 'react-select/async-creatable';
import FormSelect from '@/Components/Form/FormSelect';
import { Link, useForm } from '@inertiajs/react';
import Icons from '@/Components/UI/Icons';
import ConfirmModal from '@/Components/Modal/ConfirmModal';
import FormInput from '@/Components/Form/FormInput';
import CancelButton from '@/Components/Buttons/CancelButton';
import SaveButton from '@/Components/Buttons/SaveButton';
import DialogModal from '@/Components/Modal/DialogModal';
import FormTextArea from '@/Components/Form/FormTextArea';
import HighlightText from '@/Components/UI/HighLightText';
import Checkbox from '@/Components/Form/Checkbox';
import ImportModal from './ImportModal';
import { HiUpload } from 'react-icons/hi';

const Index = ({ universalProducts, per_page, allCategory = [], selectedManufacturer = null, filterData = {}, gstSlabs = [0, 0.25, 3, 5, 18, 40], importLimits = null }) => {
    const [products, setProducts] = useState(universalProducts.data || []);
    const [currentPage, setCurrentPage] = useState(universalProducts.current_page || 1);
    const [totalPages, setTotalPages] = useState(universalProducts.last_page || 1);
    const [openActiveConfirmationModal, setOpenActiveConfirmationModal] = useState(false);
    const [openInactiveConfirmationModal, setOpenInactiveConfirmationModal] = useState(false);
    const [openConfirmProductDeleteModal, setOpenConfirmProductDeleteModal] = useState(false);
    const [openProductFormModal, setOpenProductFormModal] = useState(false);
    const [perPage, setPerPage] = useState(filterData['per_page'] || 10);
    const [categoryId, setCategoryId] = useState(filterData['medicine_category_id'] || null);
    const [filterVarified, setFilterVarified] = useState(filterData['verified'] || 'all');
    const [visibility, setVisibility] = useState(filterData['visibility'] || 'all');
    const [approving, setApproving] = useState(null);
    const [manufacturerId, setManufacturerId] = useState(filterData['manufacturer_id'] || 'all');
    const [searchText, setSearchText] = useState(filterData['search'] || '');
    const searchTimer = useRef(null);
    const [openImportModal, setOpenImportModal] = useState(false);
    // GST suggested from the HSN code (super admin rules), shown under the GST field.
    const [gstSuggestion, setGstSuggestion] = useState(null);

    const lookupGst = (hsn) => {
        const digits = String(hsn || '').replace(/\D/g, '');
        if (digits.length < 2) { setGstSuggestion(null); return; }
        axios.get(route('superadmin.gst-rates.suggest'), { params: { hsn: digits } })
            .then(({ data }) => {
                setGstSuggestion(data);
                // Fill an empty GST field automatically; never overwrite a typed value.
                if (data && universalProductForm.data.gst_rate === '') universalProductForm.setData('gst_rate', String(data.gst_rate));
            })
            .catch(() => setGstSuggestion(null));
    };
    const sameRate = (a, b) => a !== '' && a !== null && Math.abs(Number(a) - Number(b)) < 0.0001;

    const paginationForm = useForm();
    const productActivation = useForm();
    const universalProductForm = useForm({
        id: null,
        name: '',
        description: '',
        salt_composition: '',
        manufacturer: '',
        hsn_code: '',
        gst_rate: '',
        drug_schedule: 'OTC',
        medicine_category_id: '',
        verified: true,
    });

    const categoryOptions = [
        { id: 'all', name: 'All Categories' },
        ...allCategory.map(cat => ({ id: cat.id, name: cat.name }))
    ];

    // There can be thousands of manufacturers: the pickers ask the server for
    // up to 50 matches as you type (debounced) instead of loading them all.
    // One timer per picker, so the filter and the form never cancel each other.
    const filterTimer = useRef(null);
    const formTimer = useRef(null);
    const searchManufacturers = (text, timer, activeOnly = false) => new Promise((resolve) => {
        clearTimeout(timer.current);
        timer.current = setTimeout(() => {
            axios.get(route('superadmin.manufacturers.search'), { params: { q: text, active_only: activeOnly ? 1 : undefined } })
                .then(({ data }) => resolve(data.data ?? []))
                .catch(() => resolve([]));
        }, 250);
    });
    const loadManufacturerOptions = (text) => searchManufacturers(text, filterTimer)
        .then(list => list.map(m => ({ value: String(m.id), label: m.is_active ? m.name : `${m.name} (disabled)` })));
    // Product form works by name: picking one links it, typing a new name creates it (server side).
    // Only active manufacturers can be given to a product.
    const loadManufacturerNameOptions = (text) => searchManufacturers(text, formTimer, true)
        .then(list => list.map(m => ({ value: m.name, label: m.name })));
    const [manufacturerFilterValue, setManufacturerFilterValue] = useState(
        selectedManufacturer ? { value: String(selectedManufacturer.id), label: selectedManufacturer.name } : null
    );
    const selectStyles = {
        control: (base) => ({ ...base, minHeight: '42px', borderRadius: '0.5rem', fontSize: '0.875rem' }),
        menu: (base) => ({ ...base, fontSize: '0.875rem' }),
        menuPortal: (base) => ({ ...base, zIndex: 60 }),
    };
    const portalTarget = typeof document !== 'undefined' ? document.body : null;

    // Current filters merged with any overrides, so every filter keeps the others.
    // Search text is a filter too, so search + dropdowns + pages all agree.
    const applyFilters = (overrides = {}, options = {}) => {
        const search = searchText.trim();
        paginationForm.get(route('universal-products.index', {
            per_page: perPage,
            medicine_category_id: categoryId,
            verified: filterVarified,
            manufacturer_id: manufacturerId,
            visibility,
            search: search.length >= 2 ? search : undefined,
            ...overrides,
        }), options);
    };

    // Cleared (null) means every manufacturer.
    const filterManufacturer = (option) => {
        const value = option?.value ?? 'all';
        setManufacturerId(value);
        setManufacturerFilterValue(option);
        applyFilters({ manufacturer_id: value });
    };

    const drugScheduleOptions = [
        { id: 'OTC', name: 'OTC (Over The Counter)' },
        { id: 'H', name: 'Schedule H (Prescription)' },
        { id: 'H1', name: 'Schedule H1 (Controlled Antibiotics)' },
        { id: 'X', name: 'Schedule X (Narcotics)' },
        { id: 'G', name: 'Schedule G (Medical Supervision)' },
    ];

    const filterCategory = (e) => {
        e.preventDefault();
        const selectedCat = e.target.value;
        setCategoryId(selectedCat);
        applyFilters({ medicine_category_id: selectedCat });
    };

    const filterVarifiedChange = (e) => {
        e.preventDefault();
        const selectedVerified = e.target.value;
        setFilterVarified(selectedVerified);
        applyFilters({ verified: selectedVerified });
    };

    const filterVisibility = (e) => {
        setVisibility(e.target.value);
        applyFilters({ visibility: e.target.value });
    };

    const approve = () => productActivation.post(route('universal-products.approve', approving.id), {
        preserveScroll: true,
        onFinish: () => setApproving(null),
    });

    const allpaginationOptions = paginationOptions.filter(option => {
        if (option.id === 'all') return true;
        return option.id <= (universalProducts.total || 100);
    });

    useEffect(() => {
        setProducts(universalProducts.data || []);
        setCurrentPage(universalProducts.current_page || 1);
        setTotalPages(universalProducts.last_page || 1);
    }, [universalProducts]);

    // Searches the server with the current filters, from page 1, once typing pauses.
    // Keeps the page's state so the box doesn't lose focus while results reload.
    const searchProduct = (e) => {
        const text = e.target.value;
        setSearchText(text);
        clearTimeout(searchTimer.current);
        searchTimer.current = setTimeout(() => {
            const search = text.trim();
            applyFilters(
                { search: search.length >= 2 ? search : undefined, page: undefined },
                { preserveState: true, preserveScroll: true, replace: true },
            );
        }, 350);
    };

    const onPageChange = (page) => {
        applyFilters({ page });
    };

    const handlePerPageChange = (e) => {
        const newPerPage = e.target.value;
        setPerPage(newPerPage);
        applyFilters({ per_page: newPerPage });
    };

    const handleProductVerification = (e) => {
        e.preventDefault();
        productActivation.post(route('universal-products.changeVarifyStatus'), {
            onSuccess: () => {
                setOpenActiveConfirmationModal(false);
                setOpenInactiveConfirmationModal(false);
                productActivation.reset();
            },
        });
    };

    const handleProductFormSubmit = (e) => {
        e.preventDefault();
        if (universalProductForm.data.id) {
            universalProductForm.put(route('universal-products.update', universalProductForm.data.id), {
                onSuccess: () => {
                    setOpenProductFormModal(false);
                    universalProductForm.reset();
                },
            });
            return;
        }

        universalProductForm.post(route('universal-products.store'), {
            onSuccess: () => {
                setOpenProductFormModal(false);
                universalProductForm.reset();
            },
        });
    };

    const deleteProductSubmit = (e) => {
        e.preventDefault();
        universalProductForm.delete(route('universal-products.destroy', universalProductForm.data.id), {
            onSuccess: () => {
                setOpenConfirmProductDeleteModal(false);
                universalProductForm.reset();
            },
        });
    };

    const openAddModal = () => {
        universalProductForm.reset();
        universalProductForm.setData({
            id: null,
            name: '',
            description: '',
            salt_composition: '',
            manufacturer: '',
            hsn_code: '',
            gst_rate: '', // filled from the HSN code; medicines are 5% since 22 Sep 2025
            drug_schedule: 'OTC',
            medicine_category_id: allCategory[0]?.id || '',
            verified: true,
        });
        setGstSuggestion(null);
        setOpenProductFormModal(true);
    };

    const openEditModal = (prod) => {
        universalProductForm.setData({
            id: prod.id,
            name: prod.name || '',
            description: prod.description || '',
            salt_composition: prod.salt_composition || '',
            manufacturer: prod.manufacturer || '',
            hsn_code: prod.hsn_code || '',
            gst_rate: prod.gst_rate ?? '', // keep 0 (Nil-rated), don't blank it
            drug_schedule: prod.drug_schedule || 'OTC',
            medicine_category_id: prod.medicine_category_id || '',
            verified: Boolean(prod.verified),
        });
        setGstSuggestion(null);
        if (prod.hsn_code) lookupGst(prod.hsn_code);
        setOpenProductFormModal(true);
    };

    return (
        <DashboardLayout>
            <ConfirmModal open={openConfirmProductDeleteModal} onCancel={() => setOpenConfirmProductDeleteModal(false)} title={'Delete Master Product'} message={`Are you sure you want to delete ${universalProductForm.data.name}?`} confirmText='Delete' onConfirm={deleteProductSubmit} />

            <ConfirmModal open={approving !== null} onCancel={() => setApproving(null)} title='Show to every shop' message={`Add ${approving?.name} to the list of every shop? Check its name, HSN and GST first: ${approving?.shop?.name ?? 'the shop'} can't change it after this.`} confirmText='Approve' onConfirm={approve} />

            <ImportModal show={openImportModal} onClose={() => setOpenImportModal(false)} limits={importLimits} />

            <DialogModal
                show={openProductFormModal}
                onClose={() => { setOpenProductFormModal(false); universalProductForm.reset(); }}
                maxWidth="6xl"
                icon={universalProductForm.data.id ? HiPencilAlt : HiPlusCircle}
                iconBgClass="bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400"
                title={`${universalProductForm.data.id ? "Edit" : "Add"} Master Universal Product`}
                description="Manage universal product details, schedule, HSN, and GST rates for the master catalog."
            >
                <form onSubmit={handleProductFormSubmit} className="space-y-4">
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div className="col-span-2">
                            <FormInput id='name' label='Brand / Medicine Name' type='text' placeholder='e.g. Paracetamol 500mg' value={universalProductForm.data.name} onChange={(e) => universalProductForm.setData('name', e.target.value)} error={universalProductForm.errors.name} required />
                        </div>

                        <div className="col-span-2">
                            <FormInput id='salt_composition' label='Salt Composition / Active Ingredient' type='text' placeholder='e.g. Paracetamol IP 500mg' value={universalProductForm.data.salt_composition} onChange={(e) => universalProductForm.setData('salt_composition', e.target.value)} error={universalProductForm.errors.salt_composition} />
                        </div>

                        <div>
                            <div className='my-2'>
                                <label htmlFor='product_manufacturer' className='mb-2 block text-sm font-medium text-gray-900 dark:text-white'>Manufacturer / Pharma Company</label>
                                <AsyncCreatableSelect
                                    inputId='product_manufacturer'
                                    cacheOptions
                                    defaultOptions
                                    loadOptions={loadManufacturerNameOptions}
                                    loadingMessage={() => 'Searching...'}
                                    value={universalProductForm.data.manufacturer ? { value: universalProductForm.data.manufacturer, label: universalProductForm.data.manufacturer } : null}
                                    onChange={(o) => universalProductForm.setData('manufacturer', o?.value ?? '')}
                                    isClearable
                                    placeholder='Search or type a new one, e.g. Cipla Ltd'
                                    formatCreateLabel={(v) => `Add new manufacturer "${v}"`}
                                    classNamePrefix='react-select'
                                    menuPlacement='auto'
                                    styles={selectStyles}
                                />
                                {universalProductForm.errors.manufacturer && <div className="text-red-500">{universalProductForm.errors.manufacturer}</div>}
                            </div>
                        </div>

                        <div>
                            <FormSelect id='medicine_category_id' label='Category / Form' options={[{ id: '', name: 'Select Form' }, ...allCategory]} value={universalProductForm.data.medicine_category_id} onChange={(e) => universalProductForm.setData('medicine_category_id', e.target.value)} error={universalProductForm.errors.medicine_category_id} />
                        </div>

                        <div>
                            <FormSelect id='drug_schedule' label='Drug Schedule' options={drugScheduleOptions} value={universalProductForm.data.drug_schedule} onChange={(e) => universalProductForm.setData('drug_schedule', e.target.value)} error={universalProductForm.errors.drug_schedule} />
                        </div>

                        <div>
                            <FormInput id='hsn_code' label='HSN Code' type='text' placeholder='e.g. 30049099' value={universalProductForm.data.hsn_code} onChange={(e) => universalProductForm.setData('hsn_code', e.target.value)} onBlur={(e) => lookupGst(e.target.value)} error={universalProductForm.errors.hsn_code} />
                        </div>

                        <div>
                            <FormSelect
                                id='gst_rate'
                                label='GST Rate (%) *'
                                options={[{ id: '', name: 'Select GST slab' }, ...gstSlabs.map((r) => ({ id: String(r), name: `${r}%` }))]}
                                value={universalProductForm.data.gst_rate === '' || universalProductForm.data.gst_rate === null ? '' : String(Number(universalProductForm.data.gst_rate))}
                                onChange={(e) => universalProductForm.setData('gst_rate', e.target.value)}
                                error={universalProductForm.errors.gst_rate}
                            />
                            {gstSuggestion && (
                                sameRate(universalProductForm.data.gst_rate, gstSuggestion.gst_rate) ? (
                                    <p className="text-[11px] text-green-600 dark:text-green-400 mt-1">Matches HSN {gstSuggestion.hsn_prefix}* rule ({gstSuggestion.gst_rate}%).</p>
                                ) : (
                                    <p className="text-[11px] text-amber-600 dark:text-amber-400 mt-1">
                                        HSN {gstSuggestion.hsn_prefix}* is usually {gstSuggestion.gst_rate}%.{' '}
                                        <button type="button" className="underline font-semibold" onClick={() => universalProductForm.setData('gst_rate', String(gstSuggestion.gst_rate))}>Use {gstSuggestion.gst_rate}%</button>
                                        {' '}(keep yours if this product is an exception, e.g. a Nil-rated life-saving drug).
                                    </p>
                                )
                            )}
                        </div>

                        <div className="col-span-2">
                            <FormTextArea id={'description'} label="Description / Indications" type='textarea' value={universalProductForm.data.description} onChange={(e) => universalProductForm.setData('description', e.target.value)} placeholder='Indications, uses, precautions...' error={universalProductForm.errors.description} />
                        </div>

                        <div className='col-span-2 my-1 flex items-center gap-x-2'>
                            <Checkbox checked={universalProductForm.data.verified} onChange={(e) => universalProductForm.setData('verified', e.target.checked)} />
                            <span className="text-sm font-semibold text-slate-700 dark:text-slate-200">Verified Master Catalog Product</span>
                        </div>
                    </div>

                    <div className='flex justify-end items-center gap-x-2 pt-4 border-t border-slate-200 dark:border-slate-700'>
                        <CancelButton type="button" onClick={() => { setOpenProductFormModal(false); universalProductForm.reset(); }}>Cancel</CancelButton>
                        <SaveButton disable={universalProductForm.processing} type="submit">Save Product</SaveButton>
                    </div>
                </form>
            </DialogModal>

            {/* Verification Confirmation Modals */}
            <ConfirmModal open={openActiveConfirmationModal} onCancel={() => setOpenActiveConfirmationModal(false)} title={'Verify Product'} message='Mark this product as verified in master catalog?' confirmText='Verify' onConfirm={handleProductVerification} />
            <ConfirmModal open={openInactiveConfirmationModal} onCancel={() => setOpenInactiveConfirmationModal(false)} title={'Unverify Product'} message='Unmark this product verification status?' confirmText='Unverify' onConfirm={handleProductVerification} />

            <CardContainer className='h-fit flex flex-col items-center justify-center w-full'>
                <div className='flex items-center justify-start w-full mt-6 mb-4 text-mainColor'>
                    <h1 className='text-3xl font-bold'>Universal Master Products</h1>
                </div>

                <div className='flex flex-col sm:flex-row items-center justify-between w-full mb-4 gap-4'>
                    <div className='w-full sm:w-1/2 flex items-center justify-start'>
                        <TextInput id="search" type="text" icon={FaSearch} placeholder="Search Product / Salt / Manufacturer..." className='w-full' value={searchText} onChange={searchProduct} />
                    </div>
                    <div className='flex items-center gap-2'>
                        <button
                            type="button"
                            onClick={() => setOpenImportModal(true)}
                            className="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg border border-emerald-600 text-emerald-700 dark:text-emerald-400 text-sm font-semibold hover:bg-emerald-50 dark:hover:bg-emerald-950/40"
                        >
                            <HiUpload /> Import CSV
                        </button>
                        <AddButton onClick={openAddModal}>Add Product</AddButton>
                    </div>
                </div>

                <div className='w-full'>
                    <div className='flex flex-wrap items-center justify-end mb-4 gap-2'>
                        <FormSelect onChange={filterVarifiedChange} options={
                            [
                                { id: 'all', name: "All Verification Status" },
                                { id: '1', name: "Verified" },
                                { id: '0', name: "Unverified" },
                            ]
                        } value={filterVarified} id="Verified" label="Verified" width='w-44' />

                        <FormSelect onChange={filterVisibility} options={[
                            { id: 'all', name: 'All Products' },
                            { id: 'private', name: 'Private to a shop' },
                        ]} value={visibility} id="visibility" label="Seen by" width='w-44' />

                        <div className='my-2 w-64'>
                            <label htmlFor='manufacturer' className='mb-2 block text-sm font-medium text-gray-900 dark:text-white'>Manufacturer</label>
                            <AsyncSelect
                                inputId='manufacturer'
                                cacheOptions
                                defaultOptions
                                loadOptions={loadManufacturerOptions}
                                loadingMessage={() => 'Searching...'}
                                value={manufacturerFilterValue}
                                onChange={filterManufacturer}
                                isClearable
                                placeholder='All Manufacturers'
                                noOptionsMessage={() => 'No manufacturer found'}
                                classNamePrefix='react-select'
                                menuPortalTarget={portalTarget}
                                styles={selectStyles}
                            />
                        </div>

                        <FormSelect onChange={filterCategory} options={categoryOptions} value={categoryId || 'all'} id="category" label="Category" width='w-44' />

                        <FormSelect onChange={handlePerPageChange} options={allpaginationOptions} value={perPage} id={'per_page'} label="Per Page" width='w-32' />

                        <Link href={route('universal-products.index')} className='flex items-center text-xl justify-center bg-blue-600 hover:bg-blue-500 text-white h-10 w-10 mt-7 rounded-lg'>
                            <Tooltip content="Reset filter">
                                <Icons name='reset' />
                            </Tooltip>
                        </Link>
                    </div>

                    {products.length === 0 ? (
                        <div className="text-center py-10 text-slate-400">
                            No universal products found.
                        </div>
                    ) : (
                        <Table hoverable className='w-full'>
                            <TableHead>
                                <TableRow>
                                    <TableHeadCell>ID</TableHeadCell>
                                    <TableHeadCell>Name & Salt</TableHeadCell>
                                    <TableHeadCell>Manufacturer</TableHeadCell>
                                    <TableHeadCell>Form & Schedule</TableHeadCell>
                                    <TableHeadCell>GST %</TableHeadCell>
                                    <TableHeadCell>Status</TableHeadCell>
                                    <TableHeadCell>
                                        <span className="sr-only">Actions</span>
                                    </TableHeadCell>
                                </TableRow>
                            </TableHead>
                            <TableBody className="divide-y">
                                {products.map((prod) => (
                                    <TableRow key={prod.id}>
                                        <TableCell className="whitespace-nowrap py-3 font-mono text-xs text-slate-400">
                                            #{prod.id}
                                        </TableCell>
                                        <TableCell className="py-3">
                                            <div className="font-semibold text-slate-900 dark:text-white">
                                                <HighlightText text={prod.name} search={searchText} />
                                            </div>
                                            {prod.salt_composition && (
                                                <div className="text-xs text-slate-500 dark:text-slate-400 font-mono">
                                                    <HighlightText text={prod.salt_composition} search={searchText} />
                                                </div>
                                            )}
                                            {!prod.is_active && (
                                                <div className="text-xs text-amber-700 dark:text-amber-400">
                                                    Only {prod.shop?.name ?? 'a deleted shop'}
                                                    <button type="button" className="ml-2 font-semibold text-blue-600 hover:underline dark:text-blue-400" onClick={() => setApproving(prod)}>Approve for every shop</button>
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="py-3 text-xs text-slate-600 dark:text-slate-300">
                                            {prod.manufacturer || 'N/A'}
                                            {prod.manufacturer_ref && !prod.manufacturer_ref.is_active && (
                                                <Tooltip content="Manufacturer disabled: hidden from shops">
                                                    <span className="ml-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-gray-200 text-gray-600 dark:bg-gray-700 dark:text-gray-300">Disabled</span>
                                                </Tooltip>
                                            )}
                                        </TableCell>
                                        <TableCell className="py-3 text-xs">
                                            <span className="inline-block px-2 py-0.5 rounded bg-purple-100 dark:bg-purple-900/40 text-purple-700 dark:text-purple-300 font-semibold mr-1">
                                                {prod.medicine_category?.name || prod.category?.name || 'N/A'}
                                            </span>
                                            <span className="inline-block px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 text-[10px] font-bold">
                                                Sch {prod.drug_schedule || 'OTC'}
                                            </span>
                                        </TableCell>
                                        <TableCell className="py-3 text-xs font-mono">
                                            {prod.gst_rate !== null && prod.gst_rate !== '' ? `${Number(prod.gst_rate)}%` : <span className="text-red-600 dark:text-red-400 font-semibold">Missing</span>}
                                            {prod.suggested_gst !== null && prod.suggested_gst !== undefined && !sameRate(prod.gst_rate, prod.suggested_gst) && (
                                                <Tooltip content={`HSN rule says ${prod.suggested_gst}%. Check this product.`}>
                                                    <span className="ml-1 inline-block px-1 rounded bg-amber-100 text-amber-700 dark:bg-amber-900/50 dark:text-amber-300 text-[10px] font-bold">≠ {prod.suggested_gst}%</span>
                                                </Tooltip>
                                            )}
                                        </TableCell>
                                        <TableCell className="py-3 hover:cursor-pointer">
                                            {prod.verified ? (
                                                <div className='text-green-500 text-xl' onClick={() => { setOpenInactiveConfirmationModal(true); productActivation.setData('id', prod.id); }}>
                                                    <Tooltip content="Verified Product">
                                                        <Icons name='verified' />
                                                    </Tooltip>
                                                </div>
                                            ) : (
                                                <div className='text-red-500 text-xl' onClick={() => { setOpenActiveConfirmationModal(true); productActivation.setData('id', prod.id); }}>
                                                    <Tooltip content="Unverified Product">
                                                        <Icons name='cross' />
                                                    </Tooltip>
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap py-3 space-x-2">
                                            <button onClick={() => openEditModal(prod)} title="Edit Product">
                                                <Icons name='edit' />
                                            </button>
                                            <button onClick={() => {
                                                universalProductForm.reset();
                                                universalProductForm.setData({ id: prod.id, name: prod.name });
                                                setOpenConfirmProductDeleteModal(true);
                                            }} title="Delete Product">
                                                <Icons name='delete' />
                                            </button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}

                    {per_page !== 'all' && (
                        <div className="flex overflow-x-auto sm:justify-center my-5">
                            <Pagination currentPage={currentPage} totalPages={totalPages} onPageChange={onPageChange} />
                        </div>
                    )}
                </div>
            </CardContainer>
        </DashboardLayout>
    );
};

export default Index;
