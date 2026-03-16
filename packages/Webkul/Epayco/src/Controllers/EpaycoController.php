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
use Webkul\Epayco\Services\EpaycoService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

class EpaycoController extends Controller
{
    protected OrderRepository $orderRepository;
    protected InvoiceRepository $invoiceRepository;
    protected OrderTransactionRepository $orderTransactionRepository;
    protected OrderItemRepository $orderItemRepository;
    protected EpaycoService $epaycoService;

    public function __construct(
        OrderRepository $orderRepository,
        InvoiceRepository $invoiceRepository,
        OrderTransactionRepository $orderTransactionRepository,
        OrderItemRepository $orderItemRepository,
        EpaycoService $epaycoService
    ) {
        $this->orderRepository              = $orderRepository;
        $this->invoiceRepository            = $invoiceRepository;
        $this->orderTransactionRepository   = $orderTransactionRepository;
        $this->orderItemRepository          = $orderItemRepository;
        $this->epaycoService                = $epaycoService;
    }

    /**
     * Devuelve la configuración para el checkout de ePayco.
     */
    public function getCheckoutConfig(Request $request)
    {
        $cart = Cart::getCart();

        if (!$cart) {
            return response()->json(['message' => 'No hay carrito activo.'], 404);
        }

        // Validación de stock en tiempo real
        foreach ($cart->items as $item) {
            if (!$item->product->haveSufficientQuantity($item->quantity)) {
                return response()->json([
                    'message' => "El producto '{$item->name}' ya no tiene suficiente stock disponible."
                ], 422);
            }
        }

        $currentCartData = (new OrderResource($cart))->jsonSerialize();

        $order = null;
        $sessionKey = 'cart_' . $cart->id . '_order';
        $orderIdFromSession = session()->get($sessionKey);

        if ($orderIdFromSession) {
            $order = $this->orderRepository->find($orderIdFromSession);
        }

        if (!$order) {
            $order = $this->orderRepository->findOneWhere(['cart_id' => $cart->id]);
        }

        if ($order) {
            $order = $this->orderRepository->update($currentCartData, $order->id);
        } else {
            $order = $this->orderRepository->create($currentCartData);
            session()->put($sessionKey, $order->id);
        }

        if (isset($currentCartData['items']) && count($currentCartData['items'])) {
            $this->orderItemRepository->deleteWhere(['order_id' => $order->id]);

            foreach ($currentCartData['items'] as $item) {
                Event::dispatch('checkout.order.orderitem.save.before', $item);
                $orderItem = $this->orderItemRepository->create(array_merge($item, ['order_id' => $order->id]));
                if (!empty($item['children'])) {
                    foreach ($item['children'] as $child) {
                        $this->orderItemRepository->create(array_merge($child, [
                            'order_id'  => $order->id,
                            'parent_id' => $orderItem->id,
                        ]));
                    }
                }
                $this->orderItemRepository->manageInventory($orderItem);
                Event::dispatch('checkout.order.orderitem.save.after', $orderItem);
            }
        }

        session()->put('epayco_order_id', $order->id);

        $amount = (float) $cart->grand_total;
        $tax = (float) $cart->tax_total;
        $taxBase = $amount - $tax;

        $confirmationUrl = core()->getConfigData('sales.payment_methods.epayco.confirmation_url') ?: route('epayco.confirmation');

        // Generar invoice consistente para el mismo pedido
        $invoice = 'Pedido-' . $order->id;

        $billingAddress = $cart->billing_address;

        return response()->json([
            'external'     => "false",
            'currency'     => $cart->cart_currency_code ?: "COP",
            'name'         => "Compra en " . config('app.name'),
            'description'  => "Pago seguro con ePayco - Orden #" . $order->id,
            'invoice'      => $invoice,
            'response'     => route('epayco.success'),
            'rejected'     => route('epayco.rejected'),
            'confirmation' => $confirmationUrl,
            'country'      => $billingAddress->country ?? "CO",
            'lang'         => app()->getLocale(),
            'tax_base'     => number_format($taxBase, 2, '.', ''),
            'tax'          => number_format($tax, 2, '.', ''),
            'tax_ico'      => "0",
            'amount'       => number_format($amount, 2, '.', ''),
            'cart_id'      => $cart->id,
            
            // Datos del cliente para ePayco (Antifraude)
            'email_billing'    => $cart->customer_email ?? $billingAddress->email,
            'name_billing'     => $billingAddress->name,
            'address_billing'  => $billingAddress->address1,
            'type_doc_billing' => 'CC', // Opcional: podrías hacerlo dinámico si tienes el dato
            'mobilephone_billing' => $billingAddress->phone,
            'number_doc_billing'  => '', // Opcional
        ]);
    }

    public function rejected()
    {
        session()->flash('error', 'El pago fue rechazado o cancelado.');
        return redirect()->route('shop.checkout.cart.index');
    }

    /**
     * Se invoca cuando el cliente es redirigido de vuelta al sitio.
     */
    public function success(Request $request)
    {
        $orderId = session()->get('epayco_order_id');
        $refPayco = $request->query('ref_payco') ?: $request->query('x_ref_payco');

        if (!$orderId) {
            session()->flash('error', 'No se encontró información de la orden.');
            return redirect()->route('shop.checkout.cart.index');
        }

        // Si tenemos la referencia, podemos intentar consultar el estado final para mostrar info al cliente
        if ($refPayco) {
            $transactionData = $this->epaycoService->getTransactionStatus($refPayco);
            if ($transactionData) {
                session()->flash('epayco_transaction', [
                    'ref'    => $refPayco,
                    'status' => $transactionData['x_response'] ?? 'Procesada',
                    'bank'   => $transactionData['x_bank_name'] ?? '',
                ]);
            }
        }

        Cart::deActivateCart();
        session()->flash('order_id', $orderId);
        
        return redirect()->route('shop.checkout.onepage.success');
    }

    /**
     * Endpoint de confirmación (callback) de ePayco (Webhook).
     */
    public function confirmation(Request $request)
    {
        $allData = $request->all();
        Log::info('ePayco Confirmation Received', $allData);

        // 1. Validar Firma usando el Servicio
        if (!$this->epaycoService->validateSignature($allData)) {
            Log::error('ePayco Invalid Signature on Webhook', ['received' => $request->input('x_signature')]);
            return response()->json(['message' => 'Firma inválida.'], 403);
        }

        $x_transaction_id = $request->input('x_transaction_id');
        $x_amount         = $request->input('x_amount');
        $invoiceStr       = $request->input('x_id_invoice');
        $xCodResponse     = (int) $request->input('x_cod_response');

        // 2. Validar Duplicados de Transacción
        $existingTransaction = $this->orderTransactionRepository->findOneByField('transaction_id', $x_transaction_id);
        if ($existingTransaction) {
            Log::info("Transacción de ePayco {$x_transaction_id} ya procesada anteriormente.");
            return response()->json(['message' => 'Transacción ya procesada.'], 200);
        }

        if (!$invoiceStr) {
            return response()->json(['message' => 'No se recibió x_id_invoice.'], 400);
        }

        $parts = explode('-', $invoiceStr);
        if (count($parts) < 2) {
            return response()->json(['message' => 'Formato de x_id_invoice inválido.'], 400);
        }
        $orderIdStr = $parts[1];

        $order = $this->orderRepository->find($orderIdStr);
        if (!$order) {
            return response()->json(['message' => 'No se encontró la orden.'], 404);
        }

        // Determinar estados basados en x_cod_response
        switch ($xCodResponse) {
            case 1:
                $invoiceState = 'paid';
                $orderState   = 'processing';
                $transactionStatus = 'paid';
                break;
            case 3:
                $invoiceState = 'pending';
                $orderState   = 'pending_payment';
                $transactionStatus = 'pending';
                break;
            case 2:
            case 4:
            default:
                $invoiceState = 'rejected';
                $orderState   = 'canceled';
                $transactionStatus = 'failed';
                break;
        }

        // Si la orden ya está procesada, no repetir
        if ($order->status === 'processing' || $order->status === 'completed') {
            return response()->json(['message' => 'La orden ya ha sido procesada.'], 200);
        }

        try {
            if ($orderState === 'canceled') {
                $this->orderRepository->cancel($order->id);
            } else {
                $this->orderRepository->update(['status' => $orderState], $order->id);
            }

            if ($xCodResponse === 1) {
                $invoiceItems = [];
                foreach ($order->items as $orderItem) {
                    if ($orderItem->qty_to_invoice > 0) {
                        $invoiceItems[$orderItem->id] = $orderItem->qty_to_invoice;
                    }
                }

                if (!empty($invoiceItems)) {
                    $invoice = $this->invoiceRepository->create([
                        'order_id' => $order->id,
                        'invoice'  => ['items' => $invoiceItems],
                    ], $invoiceState, $orderState);
                    $createdInvoiceId = $invoice->id;
                }
            }

            $this->orderTransactionRepository->create([
                'transaction_id' => $x_transaction_id,
                'order_id'       => $order->id,
                'invoice_id'     => $createdInvoiceId ?? null,
                'payment_method' => $order->payment->method ?? 'epayco',
                'status'         => $transactionStatus,
                'amount'         => $x_amount,
                'response_data'  => json_encode($allData),
            ]);

            return response()->json(['message' => 'Confirmación procesada correctamente.'], 200);

        } catch (\Exception $e) {
            Log::error('Error processing ePayco confirmation: ' . $e->getMessage());
            return response()->json(['message' => 'Error interno.'], 500);
        }
    }
}
