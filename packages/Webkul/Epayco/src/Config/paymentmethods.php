<?php

return [
    'epayco'  => [
        'code'        => 'epayco',
        'title'       => 'Epayco',
        'description' => 'Pago seguro con ePayco',
        'class'       => 'Webkul\Epayco\Payment\Epayco',
        'active'      => config('core.sales.payment_methods.epayco.active', false),
        'sort'        => config('core.sales.payment_methods.epayco.sort', 1),
        'image'        => config('core.sales.payment_methods.epayco.image', null)
    ],
];
