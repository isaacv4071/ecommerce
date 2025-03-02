<?php

return [
    [
        'key'    => 'sales.payment_methods.epayco',
        'name'   => 'Epayco',
        'info'   => 'Configuración del método de pago Epayco',
        'sort'   => 1,
        'fields' => [
            [
                'name'          => 'title',
                'title'         => 'Nombre del método',
                'type'          => 'text',
                'validation'    => 'required',
                'channel_based' => false,
                'locale_based'  => true,
            ], 
            [
                'name'          => 'description',
                'title'         => 'Descripción',
                'type'          => 'textarea',
                'channel_based' => false,
                'locale_based'  => true,
            ], 
            [
                'name'          => 'active',
                'title'         => 'Estado',
                'type'          => 'boolean',
                'validation'    => 'required',
                'channel_based' => false,
                'locale_based'  => true,
            ],
            [
                'name'          => 'sort',
                'title'         => 'Orden de clasificación',
                'type'          => 'number',
                'validation'    => 'required',
                'channel_based' => false,
                'locale_based'  => true,
            ],
            [
                'name'          => 'public_key',
                'title'         => 'Llave Pública',
                'type'          => 'text',
                'validation'    => 'required',
                'channel_based' => false,
                'locale_based'  => false,
            ],
            [
                'name'          => 'private_key',
                'title'         => 'Llave Privada',
                'type'          => 'text',
                'validation'    => 'required',
                'channel_based' => false,
                'locale_based'  => false,
            ],
            [
                'name'          => 'username',
                'title'         => 'Usuario API',
                'type'          => 'text',
                'validation'    => 'required',
                'channel_based' => false,
                'locale_based'  => false,
            ],
            [
                'name'          => 'password',
                'title'         => 'Contraseña API',
                'type'          => 'password',
                'validation'    => 'required',
                'channel_based' => false,
                'locale_based'  => false,
            ],
            [
                'name'          => 'test_mode',
                'title'         => 'Modo Prueba',
                'type'          => 'boolean',
                'validation'    => 'required',
                'channel_based' => false,
                'locale_based'  => false,
            ],
            [
                'name'          => 'image',
                'title'         => 'Logo del Método de Pago',
                'type'          => 'image',
                'validation'    => 'image|mimes:jpeg,png,jpg,gif,svg|max:2048',
                'channel_based' => false,
                'locale_based'  => false,
            ]
        ]
    ]
];
