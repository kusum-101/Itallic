<?php

/*
 * Modules a "user" of a company can be given (User Master > Add User), each with the actions
 * View / Add / Edit / Delete. Owner and admin open everything.
 *
 * A module says which route names each action covers:
 *   'resource' => 'items'   the usual names: view = items.index, .show, .export
 *                           add = .create, .store   edit = .edit, .update   delete = .destroy
 *   'voucher'  => 'sales'   a voucher type (routes/web.php): view = sales-register, sales-register.export,
 *                           sales.show   add = sales, sales.store   edit = sales.edit, .update, .verify
 *                           delete = sales.destroy
 *   'routes'   => ['view' => [...], 'add' => [...]]   more names (or the only ones), per action
 * A module offers only the actions it has routes for (a report: View only).
 *
 * The sidebar, list pages' Add / Edit / Delete buttons and the green (+) hide what the user may
 * not do, and App\Http\Middleware\CheckModuleAccess stops the URL too. A route in no module
 * (logout, select-company, profile, dropdown helpers like terms.options) is open to everyone logged in.
 */

return [

    'actions' => ['view' => 'View', 'add' => 'Add', 'edit' => 'Edit', 'delete' => 'Delete'],

    'modules' => [

        'General' => [
            'dashboard' => ['label' => 'Dashboard', 'routes' => ['view' => ['dashboardUser']]],
        ],

        'Account Master' => [
            'groups'  => ['label' => 'Groups & Chart of Accounts', 'resource' => 'groups', 'routes' => ['view' => ['chart-of-accounts']]],
            'ledgers' => ['label' => 'Ledgers (Customer / Vendor)', 'resource' => 'ledgers'],
        ],

        'Inventory Master' => [
            'stock-groups'     => ['label' => 'Stock Group',        'resource' => 'stock-groups'],
            'stock-categories' => ['label' => 'Stock Category',     'resource' => 'stock-categories'],
            'items'            => ['label' => 'Item',               'resource' => 'items', 'routes' => ['add' => ['copy-allocation-details']]],
            'units'            => ['label' => 'Unit',               'resource' => 'units'],
            'godowns'          => ['label' => 'Godown',             'resource' => 'godowns'],
            'terms'            => ['label' => 'Terms & Conditions', 'resource' => 'terms'],
        ],

        'Account Vouchers' => [
            'payment'     => ['label' => 'Payment',  'voucher' => 'payment'],
            'purchase'    => ['label' => 'Purchase', 'voucher' => 'purchase'],
            'incoming'    => ['label' => 'Incoming Vouchers', 'routes' => [
                'view' => ['incoming-purchases', 'incoming-purchases.show', 'incoming-purchases.document'],
                'add'  => ['incoming-purchases.accept'],
                'edit' => ['incoming-purchases.reject', 'incoming-purchases.dismiss'],
            ]],
            'contra'      => ['label' => 'Contra',   'voucher' => 'contra'],
            'receipt'     => ['label' => 'Receipt',  'voucher' => 'receipt'],
            'journal'     => ['label' => 'Journal',  'voucher' => 'journal'],
            'sales'       => ['label' => 'Sales',    'voucher' => 'sales'],
            'credit-note' => ['label' => 'Credit Note',     'routes' => ['view' => ['credit-note-register']]],
            'cheque'      => ['label' => 'Cheque Register', 'routes' => ['view' => ['cheque-register']]],
        ],

        'Inventory Vouchers' => [
            'material-inward'  => ['label' => 'Material Inward', 'voucher' => 'material-inward', 'routes' => [
                'view' => ['material-inward.document'],
                'add'  => ['material-inward.pending-pos'],
                'edit' => ['material-inward.pending-pos'],
            ]],
            'material-outward' => ['label' => 'Material Outward', 'voucher' => 'material-outward', 'routes' => ['view' => ['material-outward.document']]],
            'godown-transfer'  => ['label' => 'Godown Transfer',  'voucher' => 'godown-transfer', 'routes' => ['view' => ['godown-transfer.document']]],
            'physical-stock'   => ['label' => 'Physical Stock',   'routes' => ['view' => ['physical-stock']]],
        ],

        'Commercial Vouchers' => [
            'purchase-orders' => ['label' => 'Purchase Order', 'resource' => 'purchase-orders', 'routes' => ['view' => ['purchase-order', 'purchase-order-document']]],
            'work-orders'     => ['label' => 'Work Order',     'resource' => 'work-orders',     'routes' => ['view' => ['work-order-document']]],
            // Send a quotation's lines to vendors for rates; Edit = change the deadline
            'rate-card'       => ['label' => 'RFQ',      'resource' => 'rate-cards', 'routes' => ['view' => ['rate-card'], 'add' => ['rate-cards.decline', 'rate-cards.undecline']]],
            'quotations'      => ['label' => 'Quotation',      'resource' => 'quotations',      'routes' => ['view' => ['quotation-document'], 'add' => ['quotation']]],
            'sales-orders'    => ['label' => 'Sales Order',    'resource' => 'sales-orders',    'routes' => ['view' => ['sales-order-document']]],
        ],

        'Reports' => [
            'day-book'       => ['label' => 'Day Book',            'routes' => ['view' => ['day-book']]],
            'balance-sheet'  => ['label' => 'Balance Sheet',       'routes' => ['view' => ['balance-sheet']]],
            'group-report'   => ['label' => 'Group Report',        'routes' => ['view' => ['group-report']]],
            'profit-loss'    => ['label' => 'Profit & Loss A/c',   'routes' => ['view' => ['profit-loss']]],
            'ledger-summary' => ['label' => 'Ledger Summary',      'routes' => ['view' => ['ledger-summary']]],
            'stock-summary'  => ['label' => 'Stock Summary',       'routes' => ['view' => ['stock-summary']]],
            'all-vouchers'   => ['label' => 'All Vouchers',        'routes' => ['view' => ['all-vouchers']]],
            'gst-sale'       => ['label' => 'Gst Sale',            'routes' => ['view' => ['gst-sale']]],
            'payment-due'    => ['label' => 'Payment Due Details', 'routes' => ['view' => ['payment-due']]],
            'leave-summary'  => ['label' => 'Leave Summary',       'routes' => ['view' => ['leave-summary']]],
        ],

        'HR' => [
            'daily-reports' => ['label' => 'Daily Reports', 'routes' => ['view' => ['daily-reports']]],
            'attendance'    => ['label' => 'Attendance',    'routes' => ['view' => ['attendance']]],
            'leave'         => ['label' => 'Leave',         'routes' => ['view' => ['leave']]],
        ],
    ],

    // Only the owner and admins: adding users and giving them modules
    'admin_routes' => ['users.*', 'departments.*', 'positions.*'],

    // Only the owner: changing the company itself
    'owner_routes' => ['company-setting', 'company.edit', 'company.update'],
];
