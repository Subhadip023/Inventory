import React from 'react';
import { Link } from '@inertiajs/react';
import { Badge } from 'flowbite-react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import BackupStatus from '@/Components/UI/BackupStatus';
import CardContainer from '@/Components/UI/CardContainer';
import { formatCurrency, formatDate } from '@/utils/formatCurrency';

const StatCard = ({ label, value, sub, href }) => {
    const body = (
        <div className="h-full rounded-xl border border-gray-200 bg-white p-4 transition hover:shadow-md dark:border-gray-700 dark:bg-gray-800">
            <div className="text-sm text-slate-500 dark:text-slate-400">{label}</div>
            <div className="mt-1 text-2xl font-bold text-slate-800 dark:text-white">{value}</div>
            {sub && <div className="mt-1 text-xs text-slate-500 dark:text-slate-400">{sub}</div>}
        </div>
    );
    return href ? <Link href={href}>{body}</Link> : body;
};

const SectionHeader = ({ title, href, linkText }) => (
    <div className="mb-3 flex items-center justify-between">
        <h2 className="text-lg font-semibold text-slate-800 dark:text-white">{title}</h2>
        {href && <Link href={href} className="text-sm text-blue-600 dark:text-blue-400 hover:underline">{linkText} →</Link>}
    </div>
);

const ShopStatus = ({ status }) =>
    status === 'inactive' ? <Badge color="failure" className="w-fit">Suspended</Badge> : <Badge color="info" className="w-fit">Active</Badge>;

const Dashboard = ({ stats, backup, topShops, recentShops, recentUsers }) => {
    return (
        <DashboardLayout head="Dashboard">
            <CardContainer className="w-full">
                <h1 className="mt-2 text-3xl font-bold text-mainColor">Platform overview</h1>
                <p className="mb-6 text-sm text-slate-500 dark:text-slate-400">All shops on the platform. Sales figures are bill totals.</p>
                <BackupStatus backup={backup} />

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <StatCard
                        label="Shops"
                        value={stats.shops}
                        sub={`${stats.active_shops} active · ${stats.suspended_shops} suspended · ${stats.retail_shops} retail / ${stats.wholesale_shops} wholesale`}
                        href={route('superadmin.shops.index')}
                    />
                    <StatCard
                        label="Users"
                        value={stats.users}
                        sub={`${stats.new_users_30d} new in 30 days · ${stats.super_admins} super admin${stats.super_admins === 1 ? '' : 's'}`}
                        href={route('superadmin.users.index')}
                    />
                    <StatCard label="Sales today" value={formatCurrency(stats.revenue_today)} sub={`${stats.orders_today} bill${stats.orders_today === 1 ? '' : 's'} today`} />
                    <StatCard label="Sales, last 30 days" value={formatCurrency(stats.revenue_30d)} sub={`${stats.orders} bills all time`} />
                    <StatCard
                        label="Universal products"
                        value={stats.universal_products}
                        sub={stats.unverified_products > 0 ? `${stats.unverified_products} waiting for verification` : 'All verified'}
                        href={route('universal-products.index')}
                    />
                    <StatCard label="Medicine categories" value={stats.medicine_categories} href={route('medicine-categories.index')} />
                </div>

                <div className="mt-8 grid grid-cols-1 gap-6 xl:grid-cols-3">
                    <div>
                        <SectionHeader title="Top shops, last 30 days" href={route('superadmin.shops.index')} linkText="All shops" />
                        {topShops.length === 0 ? (
                            <p className="text-sm text-slate-500 dark:text-slate-400">No shops yet.</p>
                        ) : (
                            <ul className="divide-y divide-gray-200 rounded-lg border border-gray-200 dark:divide-gray-700 dark:border-gray-700">
                                {topShops.map((shop) => (
                                    <li key={shop.id} className="flex items-center justify-between p-3">
                                        <div>
                                            <div className="font-semibold text-slate-800 dark:text-white">{shop.name}</div>
                                            <div className="text-xs text-slate-500 dark:text-slate-400">{shop.type_name} · {shop.orders_count} bills</div>
                                        </div>
                                        <div className="font-mono font-semibold text-slate-800 dark:text-white">{formatCurrency(shop.revenue)}</div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    <div>
                        <SectionHeader title="Newest shops" href={route('superadmin.shops.index')} linkText="All shops" />
                        {recentShops.length === 0 ? (
                            <p className="text-sm text-slate-500 dark:text-slate-400">No shops yet.</p>
                        ) : (
                            <ul className="divide-y divide-gray-200 rounded-lg border border-gray-200 dark:divide-gray-700 dark:border-gray-700">
                                {recentShops.map((shop) => (
                                    <li key={shop.id} className="flex items-center justify-between p-3">
                                        <div>
                                            <div className="font-semibold text-slate-800 dark:text-white">{shop.name}</div>
                                            <div className="text-xs text-slate-500 dark:text-slate-400">{shop.owner?.name || '—'} · {formatDate(shop.created_at)}</div>
                                        </div>
                                        <ShopStatus status={shop.status} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    <div>
                        <SectionHeader title="Newest users" href={route('superadmin.users.index')} linkText="All users" />
                        <ul className="divide-y divide-gray-200 rounded-lg border border-gray-200 dark:divide-gray-700 dark:border-gray-700">
                            {recentUsers.map((user) => (
                                <li key={user.id} className="flex items-center justify-between p-3">
                                    <div>
                                        <div className="font-semibold text-slate-800 dark:text-white">{user.name}</div>
                                        <div className="text-xs text-slate-500 dark:text-slate-400">{user.email} · {formatDate(user.created_at)}</div>
                                    </div>
                                    {user.is_super_admin && <Badge color="failure" className="w-fit">Super admin</Badge>}
                                </li>
                            ))}
                        </ul>
                    </div>
                </div>
            </CardContainer>
        </DashboardLayout>
    );
};

export default Dashboard;
