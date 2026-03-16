<?php

namespace Webkul\Epayco\Payment;

use Webkul\Payment\Payment\Payment;
use Webkul\Epayco\Services\EpaycoService;

class Epayco extends Payment
{
    protected $code = 'epayco';

    /**
     * Procesa un reembolso.
     * Bagisto llama a este método cuando se crea un "Refund" en el admin.
     *
     * @param  \Webkul\Sales\Contracts\Refund  $refund
     * @param  int  $orderId
     * @return bool
     */
    public function refund($refund, $orderId)
    {
        $transactionId = $refund->order->transactions()
            ->where('status', 'paid')
            ->first()
            ->transaction_id ?? null;

        if (!$transactionId) {
            return false;
        }

        $epaycoService = app(EpaycoService::class);
        
        return $epaycoService->processRefund($transactionId, $refund->adjustment_refund);
    }

    public function getRedirectUrl()
    {
        return route('epayco.checkout.config');
    }
}
