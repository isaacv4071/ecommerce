<?php

namespace Webkul\Epayco\Payment;

use Webkul\Payment\Payment\Payment;

class Epayco extends Payment
{
    protected $code = 'epayco';

    public function getRedirectUrl()
    {
        return '#';
    }
}
