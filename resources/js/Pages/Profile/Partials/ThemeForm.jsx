import React, { useEffect } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import FormSelect from '@/Components/Form/FormSelect';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import { applyTheme } from '@/utils/theme';

const themes = [
    { id: 'light', name: 'Light' },
    { id: 'dark', name: 'Dark' },
    { id: 'system', name: 'System (same as this device)' },
];

export default function ThemeForm() {
    const { theme_mode } = usePage().props;
    const form = useForm({ theme: theme_mode });

    // Shown at once; goes back to the saved theme if the page is left without saving.
    const changeTheme = (e) => {
        applyTheme(e.target.value);
        form.setData('theme', e.target.value);
    };
    useEffect(() => () => applyTheme(theme_mode), [theme_mode]);

    const save = (e) => {
        e.preventDefault();
        form.post(route('settings.store'), { preserveScroll: true });
    };

    return (
        <form onSubmit={save} className="space-y-4">
            <FormSelect id="theme" label="Theme" options={themes} width="w-full sm:w-72" value={form.data.theme} onChange={changeTheme} error={form.errors.theme} />
            <PrimaryButton disabled={form.processing}>Save</PrimaryButton>
        </form>
    );
}
