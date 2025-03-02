<?php

namespace Webkul\Epayco\Controllers;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Webkul\Sales\Repositories\OrderRepository;

class EpaycoController extends Controller
{
    protected $orderRepository;

    public function __construct(OrderRepository $orderRepository)
    {
        $this->orderRepository = $orderRepository;
    }

    public function confirmation(Request $request)
    {
        $data = $request->all();

        if (isset($data['x_signature'])) {
            // Validar el pago
            if ($data['x_response'] == 'Aceptada') {
                // Buscar pedido por referencia
                $order = $this->orderRepository->findWhere([
                    'id' => $data['x_id_invoice']
                ])->first();

                if ($order) {
                    // Marcar el pedido como pagado
                    $order->update(['status' => 'paid']);

                    return response()->json(['message' => 'Pago confirmado'], 200);
                }
            }
        }

        return response()->json(['message' => 'Pago no aprobado'], 400);
    }
}
