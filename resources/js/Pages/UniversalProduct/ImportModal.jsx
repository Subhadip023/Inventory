import React, { useState } from 'react';
import axios from 'axios';
import { router } from '@inertiajs/react';
import { HiUpload, HiDownload } from 'react-icons/hi';
import DialogModal, { ModalFooter } from '@/Components/Modal/DialogModal';
import CancelButton from '@/Components/Buttons/CancelButton';
import SaveButton from '@/Components/Buttons/SaveButton';
import Checkbox from '@/Components/Form/Checkbox';

const STATUS = {
    new: { label: 'New', cls: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300' },
    duplicate: { label: 'Duplicate', cls: 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300' },
    skipped: { label: 'Skipped', cls: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' },
    error: { label: 'Error', cls: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' },
};

/**
 * Upload a CSV -> preview every row (nothing saved) -> import only the "new" rows.
 */
export default function ImportModal({ show, onClose, limits }) {
    const [file, setFile] = useState(null);
    const [verified, setVerified] = useState(true);
    // Import options: changing any of them means the file must be checked again.
    const [options, setOptions] = useState({ default_hsn: '', create_categories: true, skip_discontinued: true });
    const setOption = (key, value) => { setOptions((o) => ({ ...o, [key]: value })); setResult(null); };
    const [result, setResult] = useState(null);
    const [filter, setFilter] = useState('all');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);

    const close = () => {
        setFile(null);
        setResult(null);
        setError(null);
        setFilter('all');
        onClose();
    };

    const pickFile = (e) => {
        const f = e.target.files[0] || null;
        setFile(f);
        setResult(null);
        setError(null);
        // Catch files the server will refuse before uploading them.
        if (f && limits && f.size > limits.effective_mb * 1024 * 1024) {
            setError(serverIsLimit
                ? `This file is ${(f.size / 1024 / 1024).toFixed(1)} MB but the server only accepts ${limits.server_mb} MB uploads. Raise upload_max_filesize and post_max_size in php.ini (and client_max_body_size in nginx), or split the file.`
                : `This file is ${(f.size / 1024 / 1024).toFixed(1)} MB; the limit is ${limits.app_mb} MB. Split it into smaller files.`);
        }
    };
    const serverIsLimit = limits && limits.server_mb !== null && limits.server_mb < limits.app_mb;
    const tooBig = file && limits && file.size > limits.effective_mb * 1024 * 1024;

    const runPreview = () => {
        if (!file) return;
        const body = new FormData();
        body.append('file', file);
        body.append('default_hsn', options.default_hsn);
        body.append('create_categories', options.create_categories ? '1' : '0');
        body.append('skip_discontinued', options.skip_discontinued ? '1' : '0');
        setBusy(true);
        setError(null);
        axios.post(route('universal-products.import.preview'), body)
            .then(({ data }) => { setResult(data); setFilter(data.summary.error ? 'error' : 'all'); })
            .catch((e) => {
                const errs = e.response?.data?.errors || {};
                setError(errs.file?.[0] || errs.default_hsn?.[0] || e.response?.data?.message || 'Could not read the file.');
            })
            .finally(() => setBusy(false));
    };

    const runImport = () => {
        router.post(route('universal-products.import'), { file, verified, ...options }, {
            forceFormData: true,
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: close,
            onError: (errors) => setError(errors.file || 'Import failed.'),
        });
    };

    const rows = result ? result.rows.filter((r) => filter === 'all' || r.status === filter) : [];
    const s = result?.summary;

    return (
        <DialogModal
            show={show}
            onClose={close}
            maxWidth="6xl"
            icon={HiUpload}
            iconBgClass="bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400"
            title="Import products from CSV"
            description="Check every row first. Nothing is saved until you click Import."
        >
            <div className="space-y-4">
                <div className="flex flex-col md:flex-row md:items-end gap-4">
                    <div className="flex-1">
                        <label htmlFor="import_file" className="block text-sm font-semibold mb-1">CSV file</label>
                        <input
                            id="import_file"
                            type="file"
                            accept=".csv,text/csv"
                            onChange={pickFile}
                            className="block w-full text-sm border border-slate-300 dark:border-slate-600 rounded-lg cursor-pointer bg-slate-50 dark:bg-slate-700 file:mr-3 file:py-2 file:px-3 file:border-0 file:bg-indigo-600 file:text-white"
                        />
                        <p className="text-xs text-slate-500 dark:text-slate-400 mt-1">
                            Columns: name, salt_composition, manufacturer, category, hsn_code, gst_rate, drug_schedule, description.
                            Leave GST blank to fill it from the HSN rule. From Excel: File → Save As → CSV UTF-8.
                        </p>
                        {limits && (
                            <p className="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                Up to <strong>{limits.effective_mb} MB</strong> and {Number(limits.max_rows).toLocaleString('en-IN')} rows per file.
                                {serverIsLimit && (
                                    <span className="text-amber-600 dark:text-amber-400"> The server's PHP upload limit ({limits.server_mb} MB) is lower than the app's ({limits.app_mb} MB): raise upload_max_filesize and post_max_size to allow bigger files.</span>
                                )}
                            </p>
                        )}
                    </div>
                    <a href={route('universal-products.import.template')} className="inline-flex items-center gap-1 text-sm font-semibold text-indigo-600 dark:text-indigo-400 hover:underline whitespace-nowrap">
                        <HiDownload /> Download template
                    </a>
                    <SaveButton type="button" onClick={runPreview} disabled={!file || busy || tooBig}>{busy && !result ? 'Checking… (large files take a while)' : 'Check file'}</SaveButton>
                </div>

                {/* Options for files that lack HSN/GST or use other dosage forms (e.g. public medicine datasets) */}
                <div className="grid md:grid-cols-3 gap-4 rounded-lg border border-slate-200 dark:border-slate-700 p-3 bg-slate-50 dark:bg-slate-800/50">
                    <div>
                        <label htmlFor="default_hsn" className="block text-sm font-semibold mb-1">Default HSN (optional)</label>
                        <input
                            id="default_hsn"
                            type="text"
                            inputMode="numeric"
                            placeholder="e.g. 30049099"
                            value={options.default_hsn}
                            onChange={(e) => setOption('default_hsn', e.target.value)}
                            className="w-full text-sm rounded-lg border-slate-300 dark:border-slate-600 dark:bg-slate-700"
                        />
                        <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                            Used for rows with no HSN, so GST is filled from its rule. 30049099 (medicines in measured doses) suits most
                            medicine lists; confirm with your CA. Leave blank to keep rows without HSN as errors.
                        </p>
                    </div>
                    <label className="flex items-start gap-2 text-sm">
                        <Checkbox checked={options.create_categories} onChange={(e) => setOption('create_categories', e.target.checked)} />
                        <span>
                            <strong>Add missing categories</strong>
                            <span className="block text-[11px] text-slate-500 dark:text-slate-400">Dosage forms like "Infusion" or "Spray" are created instead of being errors.</span>
                        </span>
                    </label>
                    <label className="flex items-start gap-2 text-sm">
                        <Checkbox checked={options.skip_discontinued} onChange={(e) => setOption('skip_discontinued', e.target.checked)} />
                        <span>
                            <strong>Skip discontinued</strong>
                            <span className="block text-[11px] text-slate-500 dark:text-slate-400">Rows whose status is Discontinued / Inactive are not imported.</span>
                        </span>
                    </label>
                </div>

                {error && <div className="text-sm text-red-600 dark:text-red-400 bg-red-50 dark:bg-red-900/30 rounded-lg p-3">{error}</div>}

                {result && (
                    <>
                        <div className="flex flex-wrap gap-2 text-sm">
                            {[['all', `All ${s.total}`], ['new', `New ${s.new}`], ['duplicate', `Duplicates ${s.duplicate}`], ['skipped', `Discontinued ${s.skipped ?? 0}`], ['error', `Errors ${s.error}`]].map(([key, label]) => (
                                <button
                                    key={key}
                                    type="button"
                                    onClick={() => setFilter(key)}
                                    className={`px-3 py-1 rounded-full border text-xs font-semibold ${filter === key ? 'bg-indigo-600 text-white border-indigo-600' : 'border-slate-300 dark:border-slate-600'}`}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>

                        {result.new_categories?.length > 0 && (
                            <p className="text-xs text-indigo-700 dark:text-indigo-300">
                                New categories to be added ({result.new_categories.length}): {result.new_categories.slice(0, 30).join(', ')}
                                {result.new_categories.length > 30 ? '…' : ''}
                            </p>
                        )}
                        {result.truncated && (
                            <p className="text-xs text-slate-500 dark:text-slate-400">
                                Showing a sample: all rows with errors first (up to 500), then examples of new and duplicate rows. The counts above cover every row.
                            </p>
                        )}
                        <div className="max-h-[45vh] overflow-auto border border-slate-200 dark:border-slate-700 rounded-lg">
                            <table className="w-full text-xs">
                                <thead className="bg-slate-100 dark:bg-slate-800 sticky top-0">
                                    <tr className="text-left">
                                        <th className="p-2">Row</th>
                                        <th className="p-2">Status</th>
                                        <th className="p-2">Name</th>
                                        <th className="p-2">Manufacturer</th>
                                        <th className="p-2">Category</th>
                                        <th className="p-2">HSN</th>
                                        <th className="p-2 text-right">GST</th>
                                        <th className="p-2">Sch</th>
                                        <th className="p-2">Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.length === 0 && <tr><td colSpan={9} className="p-4 text-center text-slate-500 dark:text-slate-400">No rows here.</td></tr>}
                                    {rows.map((r) => (
                                        <tr key={r.line} className="border-t border-slate-100 dark:border-slate-700 align-top">
                                            <td className="p-2 font-mono text-slate-500 dark:text-slate-400">{r.line}</td>
                                            <td className="p-2"><span className={`px-2 py-0.5 rounded font-semibold ${STATUS[r.status].cls}`}>{STATUS[r.status].label}</span></td>
                                            <td className="p-2 font-semibold">{r.data.name}<span className="block font-normal text-slate-500 dark:text-slate-400">{r.data.salt_composition}</span></td>
                                            <td className="p-2">{r.data.manufacturer}</td>
                                            <td className="p-2">{r.data.category}</td>
                                            <td className="p-2 font-mono">{r.data.hsn_code}</td>
                                            <td className="p-2 text-right font-mono">{r.data.gst_rate === null ? '–' : `${r.data.gst_rate}%`}</td>
                                            <td className="p-2">{r.data.drug_schedule}</td>
                                            <td className="p-2">
                                                {r.errors.map((m, i) => <div key={`e${i}`} className="text-red-600 dark:text-red-400">{m}</div>)}
                                                {r.warnings.map((m, i) => <div key={`w${i}`} className="text-amber-600 dark:text-amber-400">{m}</div>)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox checked={verified} onChange={(e) => setVerified(e.target.checked)} />
                            Mark imported products as verified
                        </label>
                        {s.error > 0 && (
                            <p className="text-xs text-amber-700 dark:text-amber-400">Rows with errors will be skipped. Fix them in the file and import again: rows already imported will show as duplicates.</p>
                        )}
                    </>
                )}
            </div>

            <ModalFooter className="mt-4">
                <CancelButton type="button" onClick={close}>Cancel</CancelButton>
                <SaveButton type="button" onClick={runImport} disabled={!result || s.new === 0 || busy}>
                    {result ? `Import ${s.new} new product${s.new === 1 ? '' : 's'}` : 'Import'}
                </SaveButton>
            </ModalFooter>
        </DialogModal>
    );
}
