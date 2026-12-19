<?php

namespace Paymenter\Extensions\Gateways\CCPayment;

use App\Classes\Extension\Gateway;
use App\Helpers\ExtensionHelper;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * CCPayment Gateway for Paymenter
 *
 * Cryptocurrency payments via CCPayment Hosted Checkout (API v2).
 * https://ccpayment.com
 *
 * Version: 2.0.0
 */
class CCPayment extends Gateway
{
    public function boot()
    {
        // Load dependent classes (Paymenter does not PSR-4 autoload extension subfolders)
        $base = __DIR__;
        require_once $base . '/Helpers/Logger.php';
        require_once $base . '/Exceptions/ApiException.php';
        require_once $base . '/Exceptions/SignatureException.php';
        require_once $base . '/Exceptions/WebhookException.php';
        require_once $base . '/DTO/WebhookPayload.php';
        require_once $base . '/Services/SignatureService.php';
        require_once $base . '/Services/CCPaymentClient.php';
        require_once $base . '/Services/HostedCheckoutService.php';
        require_once $base . '/Services/WebhookService.php';

        require __DIR__ . '/routes.php';
    }

    public function getConfig($values = [])
    {
        return [
            [
                'name' => 'app_id',
                'label' => 'App ID',
                'type' => 'text',
                'required' => true,
                'description' => 'Your CCPayment App ID (Dashboard → Developer)',
            ],
            [
                'name' => 'app_secret',
                'label' => 'App Secret',
                'type' => 'password',
                'encrypted' => true,
                'required' => true,
                'description' => 'Your CCPayment App Secret (keep secure)',
            ],
            [
                'name' => 'currency',
                'label' => 'Currency',
                'type' => 'text',
                'required' => true,
                'default' => 'USD',
                'description' => 'Fiat currency for invoice pricing (e.g. USD, EUR)',
            ],
            [
                'name' => 'debug_mode',
                'label' => 'Debug Mode',
                'type' => 'checkbox',
                'required' => false,
                'default' => false,
                'description' => 'Enable detailed logging',
            ],
        ];
    }

    /**
     * @param  Invoice  $invoice
     * @param  float    $total
     * @return string
     */
    public function pay(Invoice $invoice, $total)
    {
        // Ensure classes are loaded even if boot order differs
        $this->loadDependencies();

        $debug = (bool) $this->config('debug_mode');
        $appId = (string) $this->config('app_id');
        $appSecret = (string) $this->config('app_secret');
        $currency = strtoupper((string) ($this->config('currency') ?: 'USD'));

        if ($appId === '' || $appSecret === '') {
            throw new \RuntimeException('CCPayment is not configured (missing App ID or App Secret).');
        }

        $orderId = 'INV' . $invoice->id . 'T' . time();
        $description = 'Invoice #' . ($invoice->number ?? $invoice->id);
        $price = number_format((float) $total, 2, '.', '');

        // Prefer invoice currency if available
        if (!empty($invoice->currency_code)) {
            $currency = strtoupper((string) $invoice->currency_code);
        }

        $returnUrl = $this->safeRoute('invoices.show', $invoice);
        if ($returnUrl) {
            $returnUrl .= (str_contains($returnUrl, '?') ? '&' : '?') . 'checkPayment=true';
        }
        $closeUrl = $this->safeRoute('invoices.show', $invoice);

        // Do NOT pass notifyUrl unless domain is whitelisted in CCPayment dashboard.
        // Use the global Webhook URL configured at: Dashboard → Developer → Webhook URL
        // (must be https://yourdomain.com/extensions/gateways/ccpayment/webhook)
        $notifyUrl = null;

        if ($debug) {
            Log::info('[CCPayment] Creating invoice', [
                'invoice_id' => $invoice->id,
                'orderId' => $orderId,
                'price' => $price,
                'currency' => $currency,
            ]);
        }

        $checkout = new \Paymenter\Extensions\Gateways\CCPayment\Services\HostedCheckoutService(
            $appId,
            $appSecret,
            new \Paymenter\Extensions\Gateways\CCPayment\Helpers\Logger($debug)
        );

        // Buyer email for CCPayment payment confirmation emails
        $buyerEmail = null;
        try {
            if (!empty($invoice->user) && !empty($invoice->user->email)) {
                $buyerEmail = (string) $invoice->user->email;
            } elseif (method_exists($invoice, 'user') && $invoice->user) {
                $buyerEmail = (string) ($invoice->user->email ?? '');
            }
        } catch (\Throwable $e) {
            // ignore
        }
        if ($buyerEmail === '') {
            $buyerEmail = null;
        }

        try {
            return $checkout->createCheckout(
                $orderId,
                $price,
                $currency,
                $description,
                $returnUrl ?: null,
                $closeUrl ?: null,
                $notifyUrl,
                null,
                $buyerEmail
            );
        } catch (\Paymenter\Extensions\Gateways\CCPayment\Exceptions\ApiException $e) {
            Log::error('[CCPayment] API error: ' . $e->getMessage(), ['code' => $e->getCode()]);
            throw new \RuntimeException('CCPayment error: ' . $e->getMessage());
        }
    }

    public function webhook(Request $request)
    {
        $this->loadDependencies();

        $debug = (bool) $this->config('debug_mode');
        $appId = (string) $this->config('app_id');
        $appSecret = (string) $this->config('app_secret');
        $logger = new \Paymenter\Extensions\Gateways\CCPayment\Helpers\Logger($debug);

        $ok = response('Success', 200)->header('Content-Type', 'text/plain; charset=utf-8');
        // CCPayment repeats a webhook until it receives "Success", so temporary problems must not answer with it.
        $retry = response('Retry', 503)->header('Content-Type', 'text/plain; charset=utf-8');

        try {
            $webhookService = new \Paymenter\Extensions\Gateways\CCPayment\Services\WebhookService(
                $appId,
                $appSecret,
                $logger
            );
            $checkout = new \Paymenter\Extensions\Gateways\CCPayment\Services\HostedCheckoutService(
                $appId,
                $appSecret,
                $logger
            );

            $payload = $webhookService->verifyAndParse($request);

            $type = $payload->getType();
            if ($type !== '' && !in_array($type, ['ApiDeposit', 'DirectDeposit'], true)) {
                return $ok;
            }

            if (!$payload->isSuccessful()) {
                return $ok;
            }

            $invoiceId = $this->extractInvoiceId($payload->getOrderId());
            if ($invoiceId === null) {
                Log::error('[CCPayment] Bad orderId: ' . $payload->getOrderId());
                return $ok;
            }

            $orderInfo = $checkout->getInvoiceOrderInfo($payload->getOrderId());

            // An order can be paid in several parts. totalPaidValue is the sum of all of them, so every
            // payment is recorded with its own paidValue under its own recordId.
            foreach ($orderInfo['paidList'] ?? [] as $payment) {
                $recordId = (string) ($payment['recordId'] ?? '');
                $amount = round((float) ($payment['paidValue'] ?? 0), 2);

                if ($recordId === '' || $amount <= 0 || strtolower((string) ($payment['status'] ?? '')) !== 'success') {
                    continue;
                }

                if (!empty($payment['isFlaggedAsRisky'])) {
                    Log::warning('[CCPayment] Risky payment not credited', ['invoice_id' => $invoiceId, 'tx' => $recordId]);
                    continue;
                }

                ExtensionHelper::addPayment($invoiceId, 'CCPayment', $amount, null, $recordId);

                Log::info('[CCPayment] Payment recorded', [
                    'invoice_id' => $invoiceId,
                    'amount' => $amount,
                    'tx' => $recordId,
                ]);
            }
        } catch (\Paymenter\Extensions\Gateways\CCPayment\Exceptions\WebhookException $e) {
            Log::error('[CCPayment] Webhook rejected: ' . $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('[CCPayment] Webhook error: ' . $e->getMessage());

            return $retry;
        }

        return $ok;
    }

    private function loadDependencies(): void
    {
        $base = __DIR__;
        $files = [
            '/Helpers/Logger.php',
            '/Exceptions/ApiException.php',
            '/Exceptions/SignatureException.php',
            '/Exceptions/WebhookException.php',
            '/DTO/WebhookPayload.php',
            '/Services/SignatureService.php',
            '/Services/CCPaymentClient.php',
            '/Services/HostedCheckoutService.php',
            '/Services/WebhookService.php',
        ];
        foreach ($files as $file) {
            $path = $base . $file;
            if (is_file($path)) {
                require_once $path;
            }
        }
    }

    private function safeRoute(string $name, $params = null): string
    {
        try {
            if ($params !== null) {
                return route($name, $params);
            }
            return route($name);
        } catch (\Throwable $e) {
            // Fallbacks for installs with different route names
            if ($name === 'extensions.gateways.ccpayment.webhook') {
                return url('/extensions/gateways/ccpayment/webhook');
            }
            if (is_object($params) && isset($params->id)) {
                return url('/invoices/' . ($params->number ?? $params->id));
            }
            return url('/');
        }
    }

    private function extractInvoiceId(string $orderId): ?int
    {
        if (preg_match('/^INV(\d+)T\d+$/', $orderId, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/^INV-(\d+)-\d+$/', $orderId, $m)) {
            return (int) $m[1];
        }
        return null;
    }
}
