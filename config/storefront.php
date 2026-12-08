<?php

declare(strict_types=1);

return [

    'hidden' => [

        'admin_menu' => [],

        'slide_button' => true,

        'product_variants' => true,
    ],

    'payment' => [

        'midtrans' => (bool) env('MIDTRANS_ENABLED', false),
    ],

    'disabled_pages' => [
        'admin.reports.sales',
        'admin.stock-opname.index',
        'admin.transfer.products',
        'admin.transfer.products.export',
        'admin.transfer.users',
        'admin.transfer.users.export',
    ],

];
