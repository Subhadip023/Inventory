import React from 'react';
import { Link } from '@inertiajs/react';
import GuestLayout from '@/Layouts/GuestLayout';

const Section = ({ title, children }) => (
    <section className="mt-6">
        <h2 className="font-semibold text-gray-900 dark:text-white">{title}</h2>
        <p className="mt-1 text-sm leading-relaxed text-gray-600 dark:text-gray-300">{children}</p>
    </section>
);

/** Public privacy policy. Keep it true: change it when the app stores or sends something new. */
const Privacy = () => (
    <GuestLayout title="Privacy policy">
        <h1 className="text-2xl font-bold text-gray-900 dark:text-white sm:text-3xl">Privacy policy</h1>
        <p className="mt-2 text-sm text-gray-500 dark:text-gray-400">Inventory is used by medicine shops to keep stock and make bills. Last changed: 25 December 2026.</p>

        <Section title="What is kept">
            For people who sign in: name, email, phone, address and photo if given, and a record of what they did, with the time, IP address and browser.
            For customers and suppliers of a shop: name, phone, address, GSTIN, drug licence number, and their bills and payments.
        </Section>
        <Section title="What it is used for">
            Only to run the shop: bills, stock, dues, returns and accounts. It is not sold or used for advertising.
        </Section>
        <Section title="Who can see it">
            The shop&apos;s owner, the staff they allow, and the people who run this website. A shop can&apos;t see another shop&apos;s customers or bills.
            It is given to others only when the law asks for it.
        </Section>
        <Section title="Google Drive">
            A backup of the data is saved every night to a Google Drive account of the people who run this website.
            The app can only reach the backup files it made there. It does not read any other Google data.
        </Section>
        <Section title="Cookies and other websites">
            Cookies are used only to keep you signed in and safe. Fonts are loaded from Bunny Fonts and some pictures from Pixabay, so those websites see your IP address.
        </Section>
        <Section title="How long it is kept">
            Bills are kept as long as tax and medicine laws need them. Backups are kept longer, one for each month.
        </Section>
        <Section title="Your details">
            To see, correct or remove your details, ask the shop you deal with. Bills can&apos;t always be removed, because the law asks shops to keep them.
        </Section>

        <Link href={route('home')} className="mt-8 inline-block text-sm font-semibold text-blue-600 hover:underline dark:text-blue-400">Back to the start page</Link>
    </GuestLayout>
);

export default Privacy;
