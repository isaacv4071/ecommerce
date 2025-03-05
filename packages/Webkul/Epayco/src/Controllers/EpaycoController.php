<?php

namespace Webkul\Epayco\Controllers;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Checkout\Facades\Cart;

class EpaycoController extends Controller
{
    protected $orderRepository;

    public function __construct(OrderRepository $orderRepository)
    {
        $this->orderRepository = $orderRepository;
    }

    /**
     * Confirma el pago recibido desde ePayco.
     */
    public function confirmation(Request $request)
    {
        $data = $request->all();

        if (isset($data['x_signature'])) {
            // Valida el pago (se recomienda robustecer la verificación de la firma)
            if ($data['x_response'] == 'Aceptada') {
                $order = $this->orderRepository->findWhere([
                    'id' => $data['x_id_invoice']
                ])->first();

                if ($order) {
                    $order->update(['status' => 'paid']);
                    return response()->json(['message' => 'Pago confirmado'], 200);
                }
            }
        }

        return response()->json(['message' => 'Pago no aprobado'], 400);
    }

    /**
     * Devuelve la configuración para el checkout de ePayco.
     * Se extrae el monto real del carrito activo de Bagisto.
     */
    public function getCheckoutConfig(Request $request)
    {
        $cart = Cart::getCart();

        if (! $cart) {
            return response()->json(['message' => 'No hay carrito activo.'], 404);
        }

        // Extrae el total a pagar desde el carrito
        $amount = (float) $cart->grand_total;
        $amountFormatted = number_format($amount, 2, '.', '');

        // Calcula los impuestos (ajusta la lógica según tus requerimientos)
        $taxBase = number_format($amount * 0.81, 2, '.', '');
        $tax     = number_format($amount * 0.19, 2, '.', '');

        return response()->json([
            'external'       => "false",
            'currency'       => "COP",
            'name'           => "Compra en " . config('app.name'),
            'description'    => "Pago seguro con ePayco",
            'invoice_prefix' => "Pedido-",
            'response'       => route('shop.checkout.onepage.success'),
            'confirmation'   => route('epayco.confirmation'),
            'country'        => "CO",
            'lang'           => "es",
            'tax_base'       => $taxBase,
            'tax'            => $tax,
            'tax_ico'        => "0",
            'amount'         => $amountFormatted,
        ]);
    }
}