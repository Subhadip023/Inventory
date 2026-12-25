<?php

namespace App\Support;

/**
 * What a shop's owner can let a worker do, beyond what every worker may do
 * (make bills, take payments, customers, order book, see stock). The owner can
 * always do all of it. Only list a permission here once the server checks it:
 * see the can... methods on User.
 */
class ShopPermissions
{
    /** name => [what it allows, what else to know] */
    public const ALL = [
        'stock.manage' => ['Change stock', 'Add, correct and delete stock, products and selling prices.'],
        'orders.manage_profit' => ['See cost and profit', 'Purchase prices and the profit on bills. Also lets them sell below cost.'],
        'orders.return_items' => ['Take returns', 'Take back sold medicine and give money back.'],
        'orders.override_credit' => ['Approve credit', 'Set credit limits, and bill a customer over their limit.'],
        'purchases.manage' => ['Purchases and suppliers', 'Enter supplier bills, which add stock, and pay suppliers. Shows purchase prices.'],
        'finance.manage' => ['Finance', 'Cash book, expenses, monthly profit, dues and loans.'],
    ];

    /** Roles every shop starts with. The owner can change or delete them. */
    public const DEFAULT_ROLES = [
        'Manager' => ['stock.manage', 'orders.manage_profit', 'orders.return_items', 'purchases.manage'],
        'Billing staff' => [],
        'Accountant' => ['orders.manage_profit', 'purchases.manage', 'finance.manage'],
    ];
}
