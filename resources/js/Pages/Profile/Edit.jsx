import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import DeleteUserForm from './Partials/DeleteUserForm';
import StoreSettings from './Partials/StoreSettings';
import ThemeForm from './Partials/ThemeForm';
import UpdatePasswordForm from './Partials/UpdatePasswordForm';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm';
import { HiUser, HiShoppingBag, HiKey, HiMoon, HiExclamationCircle } from 'react-icons/hi';

export default function Edit({ mustVerifyEmail, status, stores = [] }) {
    return (
        <DashboardLayout head="Profile & Settings">
            <div className="space-y-6 max-w-5xl mx-auto">
                <div className="border-b border-slate-200 dark:border-slate-700 pb-4">
                    <h1 className="text-2xl sm:text-3xl font-bold text-mainColor">
                        Profile & Settings
                    </h1>
                    <p className="text-sm text-slate-500 dark:text-slate-400 mt-1">
                        Your account details, stores, theme and password.
                    </p>
                </div>

                <div className="space-y-6">
                    <CardContainer>
                        <div className="flex items-center gap-3 border-b border-slate-200 dark:border-slate-700 pb-4 mb-6">
                            <div className="p-2.5 rounded-lg bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400">
                                <HiUser className="text-xl" />
                            </div>
                            <div>
                                <h2 className="text-base font-semibold text-slate-800 dark:text-slate-100">
                                    Profile Information
                                </h2>
                                <p className="text-xs text-slate-500 dark:text-slate-400">
                                    Update your account's name and primary email address.
                                </p>
                            </div>
                        </div>
                        <UpdateProfileInformationForm
                            mustVerifyEmail={mustVerifyEmail}
                            status={status}
                        />
                    </CardContainer>

                    {stores.length > 0 && (
                        <CardContainer>
                            <div className="flex items-center gap-3 border-b border-slate-200 dark:border-slate-700 pb-4 mb-6">
                                <div className="p-2.5 rounded-lg bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400">
                                    <HiShoppingBag className="text-xl" />
                                </div>
                                <div>
                                    <h2 className="text-base font-semibold text-slate-800 dark:text-slate-100">
                                        Store settings
                                    </h2>
                                    <p className="text-xs text-slate-500 dark:text-slate-400">
                                        What is printed on your bills. Edit a store to change these, its address, logo or pricing.
                                    </p>
                                </div>
                            </div>
                            <StoreSettings stores={stores} />
                        </CardContainer>
                    )}

                    <CardContainer>
                        <div className="flex items-center gap-3 border-b border-slate-200 dark:border-slate-700 pb-4 mb-6">
                            <div className="p-2.5 rounded-lg bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400">
                                <HiMoon className="text-xl" />
                            </div>
                            <div>
                                <h2 className="text-base font-semibold text-slate-800 dark:text-slate-100">
                                    Appearance
                                </h2>
                                <p className="text-xs text-slate-500 dark:text-slate-400">
                                    Light or dark. Saved to your account, so it is the same on every device.
                                </p>
                            </div>
                        </div>
                        <ThemeForm />
                    </CardContainer>

                    <CardContainer>
                        <div className="flex items-center gap-3 border-b border-slate-200 dark:border-slate-700 pb-4 mb-6">
                            <div className="p-2.5 rounded-lg bg-amber-50 dark:bg-amber-900/30 text-amber-600 dark:text-amber-400">
                                <HiKey className="text-xl" />
                            </div>
                            <div>
                                <h2 className="text-base font-semibold text-slate-800 dark:text-slate-100">
                                    Security & Password
                                </h2>
                                <p className="text-xs text-slate-500 dark:text-slate-400">
                                    Ensure your account is using a strong, unique password to stay secure.
                                </p>
                            </div>
                        </div>
                        <UpdatePasswordForm />
                    </CardContainer>

                    <CardContainer className="border-red-200 dark:border-red-900/40">
                        <div className="flex items-center gap-3 border-b border-slate-200 dark:border-slate-700 pb-4 mb-6">
                            <div className="p-2.5 rounded-lg bg-red-50 dark:bg-red-900/30 text-red-600 dark:text-red-400">
                                <HiExclamationCircle className="text-xl" />
                            </div>
                            <div>
                                <h2 className="text-base font-semibold text-red-600 dark:text-red-400">
                                    Danger Zone: Delete Account
                                </h2>
                                <p className="text-xs text-slate-500 dark:text-slate-400">
                                    Permanently delete your account and remove access to all associated stores.
                                </p>
                            </div>
                        </div>
                        <DeleteUserForm />
                    </CardContainer>
                </div>
            </div>
        </DashboardLayout>
    );
}
