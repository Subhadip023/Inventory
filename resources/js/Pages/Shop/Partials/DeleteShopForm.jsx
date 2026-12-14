import DangerButton from '@/Components/Buttons/DangerButton';
import InputError from '@/Components/Form/InputError';
import InputLabel from '@/Components/Form/InputLabel';
import Modal from '@/Components/Modal/Modal';
import SecondaryButton from '@/Components/Buttons/SecondaryButton';
import TextInput from '@/Components/Form/TextInput';
import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';

export default function DeleteShopForm({ store, className = '' }) {
    const [confirming, setConfirming] = useState(false);
    const [typedName, setTypedName] = useState('');
    const passwordInput = useRef();

    const { data, setData, delete: destroy, processing, reset, errors, clearErrors } = useForm({
        password: '',
    });

    const nameMatches = typedName.trim() === store.name;

    const closeModal = () => {
        setConfirming(false);
        setTypedName('');
        clearErrors();
        reset();
    };

    const deleteShop = (e) => {
        e.preventDefault();
        if (!nameMatches) return;

        destroy(route('shops.destroy', store.id), {
            onSuccess: () => closeModal(),
            onError: () => passwordInput.current?.focus(),
            onFinish: () => reset('password'),
        });
    };

    return (
        <section className={`rounded-md border border-red-300 p-5 dark:border-red-800 ${className}`}>
            <h2 className="text-lg font-medium text-red-700 dark:text-red-400">Delete this shop</h2>
            <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                Permanently deletes <strong>{store.name}</strong> with all its products, stock batches,
                orders, invoices, customers and payments, and removes every staff member's access.
                This cannot be undone.
            </p>

            <DangerButton type="button" className="mt-4" onClick={() => setConfirming(true)}>
                Delete Shop
            </DangerButton>

            <Modal show={confirming} onClose={closeModal}>
                <form onSubmit={deleteShop} className="p-6">
                    <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">
                        Delete {store.name}?
                    </h2>
                    <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                        All of this shop's data will be permanently deleted. Type the shop name and
                        your password to confirm.
                    </p>

                    <div className="mt-6">
                        <InputLabel htmlFor="confirm_shop_name" value={`Type "${store.name}"`} />
                        <TextInput
                            id="confirm_shop_name"
                            value={typedName}
                            onChange={(e) => setTypedName(e.target.value)}
                            className="mt-1 block w-3/4"
                            autoComplete="off"
                            isFocused
                        />
                    </div>

                    <div className="mt-4">
                        <InputLabel htmlFor="delete_shop_password" value="Password" />
                        <TextInput
                            id="delete_shop_password"
                            type="password"
                            name="password"
                            ref={passwordInput}
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            className="mt-1 block w-3/4"
                            placeholder="Password"
                        />
                        <InputError message={errors.password} className="mt-2" />
                    </div>

                    <div className="mt-6 flex justify-end">
                        <SecondaryButton onClick={closeModal}>Cancel</SecondaryButton>
                        <DangerButton className="ms-3" disabled={processing || !nameMatches || !data.password}>
                            Delete Shop
                        </DangerButton>
                    </div>
                </form>
            </Modal>
        </section>
    );
}
