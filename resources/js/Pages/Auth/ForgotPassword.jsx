import InputError from '@/Components/Form/InputError';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import InputLabel from '@/Components/Form/InputLabel';
import TextInput from '@/Components/Form/TextInput';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { HiArrowLeft, HiOutlineMail } from 'react-icons/hi';

export default function ForgotPassword({ status }) {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
    });

    const submit = (e) => {
        e.preventDefault();

        post(route('password.email'));
    };

    return (
        <GuestLayout>
            <Head title="Forgot Password" />

            <div className="mb-6">
                <Link
                    href={route('login')}
                    className="inline-flex items-center text-sm font-medium text-gray-500 dark:text-gray-400 hover:text-mainColor transition-colors gap-1.5"
                >
                    <HiArrowLeft className="w-4 h-4" />
                    Back to sign in
                </Link>
            </div>

            <h1 className="text-2xl sm:text-3xl font-bold tracking-tight text-gray-900 dark:text-white">
                Reset your password
            </h1>
            <div className="mt-2 mb-6 text-sm text-gray-600 dark:text-gray-400">
                Forgot your password? No problem. Just let us know your email
                address and we will email you a password reset link that will
                allow you to choose a new one.
            </div>

            {status && (
                <div className="mb-4 text-sm font-medium text-green-600 dark:text-green-400">
                    {status}
                </div>
            )}

            <form onSubmit={submit}>
                <InputLabel htmlFor="email" value="Email Address" />
                <div className="mt-1.5">
                <TextInput
                    id="email"
                    icon={HiOutlineMail}
                    placeholder="name@company.com"
                    type="email"
                    name="email"
                    value={data.email}
                    className="block w-full"
                    isFocused={true}
                    onChange={(e) => setData('email', e.target.value)}
                />
                </div>

                <InputError message={errors.email} className="mt-2" />

                <div className="mt-4 flex items-center justify-end">
                    <PrimaryButton className="ms-4" disabled={processing}>
                        Email Password Reset Link
                    </PrimaryButton>
                </div>
            </form>
        </GuestLayout>
    );
}
