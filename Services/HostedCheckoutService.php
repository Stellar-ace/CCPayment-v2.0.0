<?php

namespace Paymenter\Extensions\Gateways\CCPayment\Services;

use Paymenter\Extensions\Gateways\CCPayment\Exceptions\ApiException;
use Paymenter\Extensions\Gateways\CCPayment\Helpers\Logger;

/**
 * Hosted Checkout via createInvoiceUrl (customer-selected currency).
 *
 * Official: POST /createInvoiceUrl
 * priceFiatId must match the order currency (getFiatList).
 */
class HostedCheckoutService
{
    /**
     * Known fiat IDs (fallback if getFiatList fails).
     * Confirmed: USD=1033, INR=1014
     */
    private const FIAT_IDS = [
        'USD' => '1033',
        'INR' => '1014',
        'EUR' => '1021',
        'GBP' => '1023',
        'CNY' => '1020',
        'JPY' => '1024',
        'AUD' => '1015',
        'CAD' => '1016',
        'HKD' => '1025',
        'SGD' => '1028',
        'KRW' => '1026',
        'BRL' => '1017',
        'RUB' => '1027',
        'TRY' => '1029',
        'NGN' => '1030',
        'PHP' => '1031',
        'THB' => '1032',
        'VND' => '1034',
        'IDR' => '1035',
        'MYR' => '1036',
        'AED' => '1013',
        'SAR' => '1037',
        'CHF' => '1018',
        'NZD' => '1038',
        'SEK' => '1039',
        'NOK' => '1040',
        'DKK' => '1022',
        'MXN' => '1041',
        'ZAR' => '1042',
        'PLN' => '1043',
    ];

    private CCPaymentClient $client;
    private Logger $logger;

    /** @var array<string,string>|null symbol => fiatId */
    private static ?array $fiatCache = null;

    public function __construct(string $appId, string $appSecret, Logger $logger)
    {
        $this->client = new CCPaymentClient($appId, $appSecret, $logger);
        $this->logger = $logger;
    }

    /**
     * Create hosted invoice URL.
     *
     * @return string invoiceUrl
     * @throws ApiException
     */
    public function createCheckout(
        string $orderId,
        string $price,
        string $currency,
        string $product = '',
        ?string $returnUrl = null,
        ?string $closeUrl = null,
        ?string $notifyUrl = null,
        ?int $expiredAt = null,
        ?string $buyerEmail = null
    ): string {
        $this->logger->info('Creating hosted invoice (createInvoiceUrl)', [
            'orderId' => $orderId,
            'price' => $price,
            'currency' => $currency,
        ]);

        $this->validateParams($orderId, $price);

        $body = [
            'orderId' => $orderId,
            'price' => $price,
        ];

        if ($product !== '') {
            $body['product'] = mb_substr($product, 0, 119);
        }
        if ($returnUrl) {
            $body['returnUrl'] = $returnUrl;
        }
        if ($closeUrl) {
            $body['closeUrl'] = $closeUrl;
        }
        if ($notifyUrl) {
            $body['notifyUrl'] = $notifyUrl;
        }
        if ($expiredAt !== null) {
            $body['expiredAt'] = $expiredAt;
        }
        if ($buyerEmail !== null && $buyerEmail !== '') {
            $body['buyerEmail'] = $buyerEmail;
        }

        $priceFiatId = $this->resolveFiatId($currency);
        if ($priceFiatId === null) {
            throw new ApiException(
                'Unsupported currency for CCPayment pricing: ' . $currency .
                '. Call getFiatList or set a supported fiat code (e.g. USD, INR).'
            );
        }
        $body['priceFiatId'] = $priceFiatId;

        $this->logger->info('Using priceFiatId', [
            'currency' => $currency,
            'priceFiatId' => $priceFiatId,
        ]);

        try {
            $data = $this->client->post('/createInvoiceUrl', $body);

            $invoiceUrl = $data['invoiceUrl'] ?? null;
            if (empty($invoiceUrl)) {
                throw new ApiException('Missing invoiceUrl in createInvoiceUrl response');
            }

            $this->logger->info('Invoice created successfully', [
                'orderId' => $orderId,
                'invoiceUrl' => $invoiceUrl,
            ]);

            return $invoiceUrl;
        } catch (ApiException $e) {
            $this->logger->error('Failed to create invoice', [
                'orderId' => $orderId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Resolve symbol (USD, INR, ...) to CCPayment priceFiatId.
     * Prefers live getFiatList; falls back to known map.
     */
    private function resolveFiatId(string $currency): ?string
    {
        $symbol = strtoupper(trim($currency));
        if ($symbol === '') {
            $symbol = 'USD';
        }

        // Numeric ID passed directly
        if (ctype_digit($symbol)) {
            return $symbol;
        }

        // Live list from API
        $map = $this->fetchFiatMap();
        if (isset($map[$symbol])) {
            return $map[$symbol];
        }

        // Static fallback (includes INR=1014, USD=1033)
        if (isset(self::FIAT_IDS[$symbol])) {
            return self::FIAT_IDS[$symbol];
        }

        return null;
    }

    /**
     * @return array<string,string> SYMBOL => fiatId
     */
    private function fetchFiatMap(): array
    {
        if (self::$fiatCache !== null) {
            return self::$fiatCache;
        }

        try {
            $data = $this->client->post('/getFiatList', []);
            $fiats = $data['fiats'] ?? [];
            $map = [];
            foreach ($fiats as $fiat) {
                $sym = strtoupper((string) ($fiat['symbol'] ?? ''));
                $id = (string) ($fiat['fiatId'] ?? '');
                if ($sym !== '' && $id !== '') {
                    $map[$sym] = $id;
                }
            }
            if ($map !== []) {
                self::$fiatCache = $map;
                $this->logger->debug('Loaded fiat list', ['count' => count($map)]);
                return $map;
            }
        } catch (\Throwable $e) {
            $this->logger->warning('getFiatList failed, using static fiat IDs', [
                'error' => $e->getMessage(),
            ]);
        }

        self::$fiatCache = self::FIAT_IDS;
        return self::$fiatCache;
    }

    public function getInvoiceOrderInfo(string $orderId): array
    {
        $this->logger->info('Querying invoice order', ['orderId' => $orderId]);

        return $this->client->post('/getInvoiceOrderInfo', [
            'orderId' => $orderId,
        ]);
    }

    private function validateParams(string $orderId, string $price): void
    {
        $len = strlen($orderId);
        if ($len < 3 || $len > 64) {
            throw new ApiException('orderId must be 3–64 characters');
        }
        if (!is_numeric($price) || (float) $price <= 0) {
            throw new ApiException('price must be a positive number');
        }
    }
}
