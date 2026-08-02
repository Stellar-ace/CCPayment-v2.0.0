<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\CCPayment\Services;

use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Gateways\CCPayment\Exceptions\ApiException;
use Paymenter\Extensions\Gateways\CCPayment\Helpers\Logger;

/**
 * HTTP client for CCPayment V2 API.
 *
 * Base URL: https://ccpayment.com/ccpayment/v2
 * Auth: headers Appid, Timestamp, Sign, User-Agent
 * Body: pure JSON (never include app_id / timestamp / sign in body)
 * Success code: 10000
 */
class CCPaymentClient
{
    private const BASE_URL = 'https://ccpayment.com/ccpayment/v2';

    private const TIMEOUT = 30;
    private const RETRY_ATTEMPTS = 3;
    private const RETRY_DELAY_MS = 1000;

    private string $appId;
    private string $appSecret;
    private Logger $logger;
    private SignatureService $signatureService;

    public function __construct(
        string $appId,
        string $appSecret,
        Logger $logger
    ) {
        $this->appId = $appId;
        $this->appSecret = $appSecret;
        $this->logger = $logger;
        $this->signatureService = new SignatureService($appSecret);
    }

    /**
     * Send a signed POST request.
     *
     * @param string $endpoint e.g. '/createInvoiceUrl'
     * @param array  $data     Request body (will be JSON-encoded)
     * @return array           data portion of a successful response
     * @throws ApiException
     */
    public function post(string $endpoint, array $data = []): array
    {
        $url = self::BASE_URL . $endpoint;
        $timestamp = (string) time();

        // Exact JSON string that will be sent and signed
        $payload = $data === [] ? '' : json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $sign = $this->signatureService->generateSignature($this->appId, $timestamp, $payload);

        $headers = [
            'Content-Type' => 'application/json',
            'Accept'       => 'application/json',
            'Appid'        => $this->appId,
            'Timestamp'    => $timestamp,
            'Sign'         => $sign,
            'User-Agent'   => 'Paymenter-CCPayment/1.0',
        ];

        $this->logger->debug('API Request', [
            'method' => 'POST',
            'url'    => $url,
            'headers'=> [
                'Appid'     => $this->appId,
                'Timestamp' => $timestamp,
                'Sign'      => substr($sign, 0, 10) . '...',
            ],
            'body'   => $data,
        ]);

        $attempt = 0;
        $lastException = null;

        while ($attempt < self::RETRY_ATTEMPTS) {
            $attempt++;

            try {
                $response = Http::timeout(self::TIMEOUT)
                    ->withHeaders($headers)
                    ->withBody($payload, 'application/json')
                    ->post($url);

                $statusCode = $response->status();
                $responseBody = $response->json();

                $this->logger->debug('API Response', [
                    'status_code' => $statusCode,
                    'response'    => $responseBody,
                    'attempt'     => $attempt,
                ]);

                if ($statusCode >= 200 && $statusCode < 300) {
                    return $this->handleSuccessResponse($responseBody);
                }

                $errorMessage = $this->extractErrorMessage($responseBody, $statusCode);

                if (!$this->shouldRetry($statusCode)) {
                    throw new ApiException($errorMessage, $statusCode);
                }

                $lastException = new ApiException($errorMessage, $statusCode);
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                $this->logger->warning('Connection error', [
                    'attempt' => $attempt,
                    'error'   => $e->getMessage(),
                ]);

                $lastException = new ApiException(
                    'Connection error: ' . $e->getMessage(),
                    0,
                    $e
                );
            } catch (ApiException $e) {
                throw $e;
            } catch (\Throwable $e) {
                $this->logger->error('Unexpected error during API request', [
                    'attempt' => $attempt,
                    'error'   => $e->getMessage(),
                ]);

                $lastException = new ApiException(
                    'API request failed: ' . $e->getMessage(),
                    0,
                    $e
                );
            }

            if ($attempt < self::RETRY_ATTEMPTS) {
                usleep(self::RETRY_DELAY_MS * 1000 * $attempt);
            }
        }

        throw $lastException ?? new ApiException('API request failed after retries');
    }

    /**
     * CCPayment success code is 10000.
     */
    private function handleSuccessResponse(?array $responseBody): array
    {
        if ($responseBody === null) {
            throw new ApiException('Empty response from API');
        }

        $code = $responseBody['code'] ?? null;

        // Official success code
        if ((int) $code === 10000) {
            return $responseBody['data'] ?? $responseBody;
        }

        $message = $responseBody['msg'] ?? $responseBody['message'] ?? 'Unknown API error';
        throw new ApiException($message, (int) $code);
    }

    private function extractErrorMessage(?array $responseBody, int $statusCode): string
    {
        if ($responseBody === null) {
            return "HTTP {$statusCode}: Empty response";
        }

        $message = $responseBody['msg']
            ?? $responseBody['message']
            ?? $responseBody['error']
            ?? 'Unknown error';

        return "HTTP {$statusCode}: {$message}";
    }

    private function shouldRetry(int $statusCode): bool
    {
        return in_array($statusCode, [429, 500, 502, 503, 504], true);
    }
}
