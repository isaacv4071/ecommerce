<?php

namespace Webkul\Epayco\Console\Commands;

use Illuminate\Console\Command;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Epayco\Services\EpaycoService;
use Illuminate\Support\Facades\Log;

class SyncPendingOrders extends Command
{
    /**
     * El nombre y firma del comando en la consola.
     */
    protected $signature = 'epayco:sync-pending';

    /**
     * La descripción del comando.
     */
    protected $description = 'Sincroniza el estado de las órdenes pendientes de ePayco que no recibieron el Webhook.';

    protected OrderRepository $orderRepository;
    protected EpaycoService $epaycoService;

    public function __construct(OrderRepository $orderRepository, EpaycoService $epaycoService)
    {
        parent::__construct();
        $this->orderRepository = $orderRepository;
        $this->epaycoService   = $epaycoService;
    }

    /**
     * Ejecuta el comando.
     */
    public function handle()
    {
        $this->info('Iniciando sincronización de órdenes pendientes de ePayco...');

        // Buscar órdenes en estado "pending_payment" creadas hace más de 15 minutos
        $pendingOrders = $this->orderRepository->scopeQuery(function($query) {
            return $query->where('status', 'pending_payment')
                         ->whereHas('payment', function($q) {
                             $q->where('method', 'epayco');
                         })
                         ->where('created_at', '<', now()->subMinutes(15));
        })->get();

        if ($pendingOrders->isEmpty()) {
            $this->info('No hay órdenes pendientes para sincronizar.');
            return;
        }

        foreach ($pendingOrders as $order) {
            $this->comment("Procesando Orden #{$order->id}...");

            // Intentamos buscar una transacción previa para obtener la referencia de ePayco
            // Si no hay transacción, intentamos buscar por referencia de factura
            $transaction = $order->transactions()->first();
            
            // Si no tenemos referencia de ePayco aún, no podemos consultar la API directamente por ID de orden
            // a menos que usemos la referencia de factura si ePayco lo permite.
            // Para este flujo, ePayco suele requerir la 'ref_payco'.
            
            if ($transaction && $transaction->transaction_id) {
                $statusData = $this->epaycoService->getTransactionStatus($transaction->transaction_id);
                
                if ($statusData) {
                    $this->updateOrderStatus($order, $statusData);
                }
            } else {
                $this->warn("Orden #{$order->id} no tiene un ID de transacción asociado para consultar.");
            }
        }

        $this->info('Sincronización completada.');
    }

    protected function updateOrderStatus($order, $data)
    {
        $responseCode = (int) ($data['x_cod_response'] ?? 0);

        if ($responseCode === 1) { // Aceptada
            $this->info("Orden #{$order->id} marcada como PAGADA.");
            // Aquí se debería disparar la lógica de facturación similar al controlador
            // Por simplicidad en el comando, solo actualizamos el estado
            $this->orderRepository->update(['status' => 'processing'], $order->id);
        } elseif (in_array($responseCode, [2, 4])) { // Rechazada o Fallida
            $this->info("Orden #{$order->id} marcada como CANCELADA.");
            $this->orderRepository->cancel($order->id);
        }
    }
}
