<?php

namespace Webkul\Epayco\Controllers;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Webkul\Checkout\Facades\Cart;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Repositories\InvoiceRepository;
use Webkul\Sales\Repositories\OrderTransactionRepository;
use Webkul\Sales\Repositories\OrderItemRepository;
use Webkul\Sales\Transformers\OrderResource;
use Illuminate\Support\Facades\Event;

class EpaycoController extends Controller
{
    protected OrderRepository $orderRepository;
    protected InvoiceRepository $invoiceRepository;
    protected OrderTransactionRepository $orderTransactionRepository;
    protected OrderItemRepository $orderItemRepository;

    public function __construct(
        OrderRepository $orderRepository,
        InvoiceRepository $invoiceRepository,
        OrderTransactionRepository $orderTransactionRepository,
        OrderItemRepository $orderItemRepository
    ) {
        $this->orderRepository              = $orderRepository;
        $this->invoiceRepository            = $invoiceRepository;
        $this->orderTransactionRepository   = $orderTransactionRepository;
        $this->orderItemRepository = $orderItemRepository;
    }

    /**
     * Devuelve la configuración para el checkout de ePayco.
     * Se genera un invoice único usando el formato "Pedido-{cart_id}-{unique}".
     */
    public function getCheckoutConfig(Request $request)
    {
        $cart = Cart::getCart();

        if (!$cart) {
            return response()->json(['message' => 'No hay carrito activo.'], 404);
        }

        // Obtener los datos actualizados del carrito usando el resource de Order
        $currentCartData = (new OrderResource($cart))->jsonSerialize();

        // Intentar recuperar la orden desde la sesión, para evitar duplicados
        $order = null;
        $sessionKey = 'cart_' . $cart->id . '_order';
        $orderIdFromSession = session()->get($sessionKey);

        if ($orderIdFromSession) {
            $order = $this->orderRepository->find($orderIdFromSession);
        }

        // Si no se encontró en la sesión, buscar en la base de datos una orden asociada al carrito
        if (!$order) {
            $order = $this->orderRepository->findOneWhere(['cart_id' => $cart->id]);
        }

        // Si se encuentra una orden, se actualiza con los datos actuales del carrito;
        // de lo contrario, se crea y se guarda su ID en la sesión.
        if ($order) {
            $order = $this->orderRepository->update($currentCartData, $order->id);
        } else {
            $order = $this->orderRepository->create($currentCartData);
            session()->put($sessionKey, $order->id);
        }

        // Sincronizar los ítems de la orden con los ítems actuales del carrito.
        // Se elimina la información actual y se vuelven a crear los registros.
        if (isset($currentCartData['items']) && count($currentCartData['items'])) {
            // Se eliminan los ítems existentes asociados a la orden usando el repositorio
            $this->orderItemRepository->deleteWhere(['order_id' => $order->id]);

            // Se recorren los ítems del carrito y se crean nuevos ítems en la orden
            foreach ($currentCartData['items'] as $item) {
                Event::dispatch('checkout.order.orderitem.save.before', $item);

                $orderItem = $this->orderItemRepository->create(array_merge($item, ['order_id' => $order->id]));

                // En caso de que el ítem tenga hijos (productos compuestos, por ejemplo), se recrean también.
                if (!empty($item['children'])) {
                    foreach ($item['children'] as $child) {
                        $this->orderItemRepository->create(array_merge($child, [
                            'order_id'  => $order->id,
                            'parent_id' => $orderItem->id,
                        ]));
                    }
                }

                // Se gestiona el inventario según la lógica definida en el repositorio de ítems
                $this->orderItemRepository->manageInventory($orderItem);

                // Se guardan los links descargables, en caso de ser un producto descargable
                //$this->downloadableLinkPurchasedRepository->saveLinks($orderItem, 'available');

                Event::dispatch('checkout.order.orderitem.save.after', $orderItem);
            }
        }

        // Se guarda el ID de la orden en la sesión para utilizarlo en el flujo de ePayco
        session()->put('epayco_order_id', $order->id);

        // Configuración del checkout para ePayco
        $amount = (float) $cart->grand_total;
        $amountFormatted = number_format($amount, 2, '.', '');
        $taxBase = number_format($amount * 0.81, 2, '.', '');
        $tax     = number_format($amount * 0.19, 2, '.', '');

        // Se genera un invoice único con el formato "Pedido-{order_id}-{unique}"
        $invoice = 'Pedido-' . $order->id . '-' . uniqid();

        return response()->json([
            'external'     => "false",
            'currency'     => "COP",
            'name'         => "Compra en " . config('app.name'),
            'description'  => "Pago seguro con ePayco",
            'invoice'      => $invoice,
            'response'     => route('epayco.success'),
            'rejected'     => route('epayco.rejected'),
            'confirmation' => 'https://9485-191-108-134-173.ngrok-free.app/epayco/confirmation', // Se recomienda utilizar un valor de config.
            'country'      => "CO",
            'lang'         => "es",
            'tax_base'     => $taxBase,
            'tax'          => $tax,
            'tax_ico'      => "0",
            'amount'       => $amountFormatted,
            'cart_id'      => $cart->id,
        ]);
    }

    /**
     * Se invoca si el pago es rechazado por ePayco.
     */
    public function rejected()
    {
        // Se utiliza un mensaje literal en lugar de una llave de traducción que no tengas creada
        session()->flash('error', 'El pago fue rechazado.');
        return redirect()->route('shop.checkout.cart.index');
    }

    /**
     * Se invoca cuando el pago es completado exitosamente.
     * Transforma el carrito en los datos necesarios para crear la orden,
     * crea la orden, desactiva el carrito y redirige a la vista de éxito.
     */
    public function success(Request $request)
    {
        // Recuperamos el ID de la orden de la sesión
        $orderId = session()->get('epayco_order_id');

        if (!$orderId) {
            session()->flash('error', 'No se encontró información de la orden.');
            return redirect()->route('shop.checkout.cart.index');
        }

        // Simplemente desactivamos el carrito (la orden ya fue creada)
        Cart::deActivateCart();

        session()->flash('order_id', $orderId);
        return redirect()->route('shop.checkout.onepage.success');
    }

    /**
     * Endpoint de confirmación (callback) de ePayco.
     *
     * Primero se valida que la respuesta (x_response) sea "Aceptada" o "Rechazada". 
     * Luego se utiliza el invoice recibido (con el formato "Pedido-{order_id}-{unique}") para localizar la orden,
     * se crea una factura con estado "paid" o "pending" en función del resultado,
     * y posteriormente se registra la transacción utilizando el repositorio OrderTransactionRepository.
     *
     * Este método se invoca desde el endpoint 'epayco.confirmation' y no altera los métodos preexistentes.
     */
    public function confirmation(Request $request)
    {
        $invoiceStr = $request->input('x_id_invoice');
        $xResponse  = $request->input('x_response');

        if (!$invoiceStr) {
            return response()->json(['message' => 'No se recibió x_id_invoice.'], 400);
        }

        // Se asume que el invoice tiene el formato "Pedido-{order_id}-{unique}"
        $parts = explode('-', $invoiceStr);
        if (count($parts) < 3) {
            return response()->json(['message' => 'Formato de x_id_invoice inválido.'], 400);
        }
        $orderIdStr = $parts[1];

        $order = $this->orderRepository->find($orderIdStr);
        if (!$order) {
            return response()->json(['message' => 'No se encontró una orden asociada al x_id_invoice.'], 404);
        }

        if (!in_array($xResponse, ['Aceptada', 'Rechazada'])) {
            return response()->json(['message' => 'Respuesta de pago no válida.'], 400);
        }

        // Extraer el ID de la orden como entero, considerando que $order puede ser un array u objeto
        if (is_array($order)) {
            $orderIdInt = (int) $order['id'];
        } else {
            $orderIdInt = (int) $order->getKey();
        }

        // Preparar los items de la factura a partir de los items de la orden.
        $invoiceItems = [];
        foreach ($order->items as $orderItem) {
            if ($orderItem->qty_to_invoice > 0) {
                $invoiceItems[$orderItem->id] = $orderItem->qty_to_invoice;
            }
        }

        // Armar el arreglo de datos para la factura.
        $dataInvoice = [
            'order_id' => $orderIdInt,
            'invoice'  => [
                'items' => $invoiceItems,
            ],
        ];

        // Definir los estados de la factura, la orden y las transacción.
        $invoiceState = $xResponse === 'Aceptada' ? 'paid' : 'pending';
        $orderState   = $xResponse === 'Aceptada' ? 'processing' : 'canceled';
        $transactionState   = $xResponse === 'Aceptada' ? 'paid' : 'pending';

        try {
            $invoice = $this->invoiceRepository->create($dataInvoice, $invoiceState, $orderState);
            $createdInvoiceId = $invoice->id;
        } catch (\Exception $e) {
            return response()->json(['message' => 'Error al crear la factura: ' . $e->getMessage()], 500);
        }

        // Obtener el método de pago desde la orden.
        // Se asume que la orden tiene una relación o propiedad "payment" con el atributo "method".
        $paymentMethod = isset($order->payment) && isset($order->payment->method)
            ? $order->payment->method
            : 'epayco';

        // Crear la transacción utilizando OrderTransactionRepository con los campos esperados.
        try {
            $transactionData = [
                'transaction_id' => $invoiceStr,
                'order_id'       => $orderIdInt,
                'invoice_id'     => $createdInvoiceId,
                'payment_method' => $paymentMethod,
                'status' => $transactionState,
                'amount'         => $order->grand_total,
                'response_data'  => json_encode($request->all()),
            ];

            $transaction = $this->orderTransactionRepository->create($transactionData);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Error al crear la transacción: ' . $e->getMessage()], 500);
        }

        return response()->json([
            'message'        => 'Factura y transacción creadas correctamente.',
            'invoice_id'     => $createdInvoiceId,
            'transaction_id' => $transaction->id,
        ], 200);
    }
}
