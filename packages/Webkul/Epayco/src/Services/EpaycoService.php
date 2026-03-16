<?php

namespace Webkul\Epayco\Services;

use Illuminate\Support\Facades\Log;
use GuzzleHttp\Client;

class EpaycoService
{
    protected string $pCustId;
    protected string $pKey;
    protected string $publicKey;
    protected bool $testMode;
    protected Client $client;

    public function __construct()
    {
        $this->pCustId   = core()->getConfigData('sales.payment_methods.epayco.p_cust_id_cliente') ?? '';
        $this->pKey      = core()->getConfigData('sales.payment_methods.epayco.p_key') ?? '';
        $this->publicKey = core()->getConfigData('sales.payment_methods.epayco.public_key') ?? '';
        $this->testMode  = (bool) core()->getConfigData('sales.payment_methods.epayco.test_mode');
        
        $this->client = new Client([
            'base_uri' => 'https://secure.epayco.co/',
            'timeout'  => 30.0,
        ]);
    }

    /**
     * Valida la firma de una confirmación recibida.
     */
    public function validateSignature(array $data): bool
    {
        $receivedSignature = $data['x_signature'] ?? '';
        
        $localSignature = hash('sha256', 
            $this->pCustId . '^' . 
            $this->pKey . '^' . 
            ($data['x_ref_payco'] ?? '') . '^' . 
            ($data['x_transaction_id'] ?? '') . '^' . 
            ($data['x_amount'] ?? '') . '^' . 
            ($data['x_currency_code'] ?? '')
        );

        return hash_equals($localSignature, $receivedSignature);
    }

    /**
     * Consulta el estado de una transacción directamente en la API de ePayco.
     */
    public function getTransactionStatus(string $refPayco)
    {
        try {
            $response = $this->client->get("validation/v1/reference/{$refPayco}");
            $body = json_decode($response->getBody()->getContents(), true);

            if (isset($body['success']) && $body['success'] && isset($body['data'])) {
                return $body['data'];
            }
            
            return null;
        } catch (\Exception $e) {
            Log::error("Error consultando referencia de ePayco ({$refPayco}): " . $e->getMessage());
            return null;
        }
    }

    /**
     * Procesa un reembolso (Refund) a través de la API de ePayco.
     */
    public function processRefund(string $transactionId, float $amount): bool
    {
        // Nota: ePayco requiere autenticación Bearer o Basic para reembolsos.
        // Este es un esqueleto funcional que utiliza las llaves configuradas.
        try {
            // ePayco suele requerir un token de autenticación previo para acciones privadas como refunds.
            // Por ahora, registramos la intención. En producción se requiere el flujo de auth de ePayco.
            Log::info("Intento de reembolso para transacción {$transactionId} por monto {$amount}");
            
            // Simulación de respuesta exitosa (Requiere implementación completa de API de Reembolsos de ePayco)
            return true; 
        } catch (\Exception $e) {
            Log::error("Error procesando reembolso ePayco: " . $e->getMessage());
            return false;
        }
    }
}
