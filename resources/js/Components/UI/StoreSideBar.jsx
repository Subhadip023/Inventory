import React from 'react';
import { Sidebar, SidebarCollapse, SidebarItem, SidebarItemGroup, SidebarItems } from "flowbite-react";
import {
    HiArrowSmRight,
    HiChartPie,
    HiCalculator,
    HiCash,
    HiClipboardList,
    HiClock,
    HiOutlineMinusSm,
    HiOutlinePlusSm,
    HiDocumentText,
    HiShoppingBag,
    HiOfficeBuilding,
    HiTruck,
    HiIdentification,
    HiUserCircle,
    HiUserGroup,
} from "react-icons/hi";
import { Link, usePage } from '@inertiajs/react';
import { twMerge } from "tailwind-merge";

const customSidebarTheme = {
    root: {
        inner: "h-full overflow-y-auto overflow-x-hidden bg-white py-4 px-3 dark:bg-slate-800"
    }
};

const chevron = (theme, open) => {
    const IconComponent = open ? HiOutlineMinusSm : HiOutlinePlusSm;
    return <IconComponent aria-hidden className={twMerge(theme.label.icon.open[open ? "on" : "off"])} />;
};

const StoreSideBar = ({ classNames = '', signOut }) => {
    const { expiry_alert_count: expiryAlerts = 0, can_manage_pricing: canManagePricing, can_manage_purchases: canManagePurchases, can_manage_finance: canManageFinance, can_manage_staff: canManageStaff, order_book_count: phoneOrders } = usePage().props;

    return (
        <section className={`h-full ${classNames}`}>
            <Sidebar aria-label="Store Sidebar Navigation" theme={customSidebarTheme} className="h-full w-full">
                <SidebarItems>
                    <SidebarItemGroup>
                        <SidebarItem as={Link} href={route('shop.dashboard')} icon={HiChartPie} active={route().current('shop.dashboard')}>
                            Dashboard
                        </SidebarItem>

                        <SidebarCollapse
                            icon={HiShoppingBag}
                            label="Inventory"
                            renderChevronIcon={chevron}
                            open={
                                route().current('products.index') ||
                                route().current('products.edit') ||
                                route().current('batches.index')
                            }
                        >
                            <SidebarItem as={Link} href={route('products.index')} active={route().current('products.index')}>
                                Products Catalog
                            </SidebarItem>
                            <SidebarItem as={Link} href={route('batches.index')} active={route().current('batches.index')}>
                                Stock / Batches
                            </SidebarItem>
                        </SidebarCollapse>

                        <SidebarItem as={Link} href={route('orders.index')} active={route().current('orders.*')} icon={HiDocumentText}>
                            Orders
                        </SidebarItem>

                        <SidebarItem
                            as={Link}
                            href={route('order-book.index')}
                            active={route().current('order-book.*')}
                            icon={HiClipboardList}
                            label={phoneOrders > 0 ? String(phoneOrders) : undefined}
                            title={phoneOrders > 0 ? `${phoneOrders} phone order(s) to supply` : undefined}
                        >
                            Order book
                        </SidebarItem>

                        {canManagePurchases && (
                            <SidebarItem as={Link} href={route('purchases.index')} active={route().current('purchases.*')} icon={HiTruck}>
                                Purchases
                            </SidebarItem>
                        )}

                        {canManagePurchases && (
                            <SidebarItem as={Link} href={route('suppliers.index')} active={route().current('suppliers.*')} icon={HiOfficeBuilding}>
                                Suppliers
                            </SidebarItem>
                        )}

                        {canManageFinance && (
                            <SidebarCollapse icon={HiCash} label="Finance" renderChevronIcon={chevron} open={route().current('finance.*')}>
                                <SidebarItem as={Link} href={route('finance.index')} active={route().current('finance.index')}>
                                    Cash book
                                </SidebarItem>
                                <SidebarItem as={Link} href={route('finance.expenses')} active={route().current('finance.expenses')}>
                                    Expenses
                                </SidebarItem>
                                <SidebarItem as={Link} href={route('finance.profit')} active={route().current('finance.profit')}>
                                    Monthly profit
                                </SidebarItem>
                                <SidebarItem as={Link} href={route('finance.dues')} active={route().current('finance.dues')}>
                                    Dues
                                </SidebarItem>
                                <SidebarItem as={Link} href={route('finance.loans.index')} active={route().current('finance.loans.*')}>
                                    Loans and cards
                                </SidebarItem>
                            </SidebarCollapse>
                        )}

                        <SidebarItem
                            as={Link}
                            href={route('expiry.index')}
                            active={route().current('expiry.index')}
                            icon={HiClock}
                            label={expiryAlerts > 0 ? String(expiryAlerts) : undefined}
                            labelColor="red"
                            title={expiryAlerts > 0 ? `${expiryAlerts} batch(es) expired or expiring within 30 days` : undefined}
                        >
                            Expiry Alerts
                        </SidebarItem>

                        {canManagePricing && (
                            <SidebarItem as={Link} href={route('pricing-formulas.index')} active={route().current('pricing-formulas.index')} icon={HiCalculator}>
                                Pricing formulas
                            </SidebarItem>
                        )}

                        <SidebarItem as={Link} href={route('customers.index')} active={route().current('customers.*')} icon={HiUserGroup}>
                            Customers
                        </SidebarItem>

                        {canManageStaff && (
                            <SidebarItem as={Link} href={route('staff.index')} active={route().current('staff.index') || route().current('users.*')} icon={HiIdentification}>
                                Staff
                            </SidebarItem>
                        )}

                        <SidebarItem as={Link} href={route('profile.edit')} active={route().current('profile.edit')} icon={HiUserCircle}>
                            Profile & Settings
                        </SidebarItem>

                        <SidebarItem onClick={signOut} icon={HiArrowSmRight} className="cursor-pointer">
                            Sign Out
                        </SidebarItem>
                    </SidebarItemGroup>
                </SidebarItems>
            </Sidebar>
        </section>
    );
};

export default StoreSideBar;
