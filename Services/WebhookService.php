<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\CCPayment\Services;

use Illuminate\Http\Request;
use Paymenter\Extensions\Gateways\CCPayment\DTO\WebhookPayload;
use Paymenter\Extensions\Gateways\CCPayment\Exceptions\WebhookException;
use Paymenter\Extensions\Gateways\CCPayment\Exceptions\SignatureException;
use Paymenter\Extensions\Gateways\CCPayment\Helpers\Logger;

/**
 * Webhook handling for CCPayment V2.
 *
 * Signature lives in headers (Appid, Timestamp, Sign).
 * Body is the raw JSON string that was signed.
 * Response must be plain text "Success".
 */
class WebhookService
{
    private SignatureService $signatureService;
    private string $appId;
    private Logger $logger;

    public function __construct(string $appId, string $appSecret, Logger $logger)
    {
        $this->appId = $appId;
        $this->signatureService = new SignatureService($appSecret);
        $this->logger = $logger;
    }

    /**
     * Verify headers + body and parse into WebhookPayload.
     *
     * @param Request $request
     * @return WebhookPayload
     * @throws WebhookException
     */
    public function verifyAndParse(Request $request): WebhookPayload
    {
        $rawBody = $request->getContent();

        if ($rawBody === '' || $rawBody === false) {
            $this->logger->error('Empty webhook body received');
            throw new WebhookException('Empty webhook payload');
        }

        $headerAppId    = (string) $request->header('Appid', '');
        $headerTimestamp = (string) $request->header('Timestamp', '');
        $headerSign     = (string) $request->header('Sign', '');

        $this->logger->debug('Webhook headers', [
            'Appid'     => $headerAppId,
            'Timestamp' => $headerTimestamp,
            'Sign'      => $headerSign ? substr($headerSign, 0, 10) . '...' : '',
        ]);

        // Prefer header Appid; fall back to configured appId
        $appIdForVerify = $headerAppId !== '' ? $headerAppId : $this->appId;

        try {
            if ($headerTimestamp !== '') {
                $this->signatureService->verifyTimestamp((int) $headerTimestamp);
            }

            $this->signatureService->verifySignature(
                $appIdForVerify,
                $headerTimestamp,
                $rawBody,
                $headerSign
            );

            $this->logger->debug('Webhook signature verified successfully');
        } catch (SignatureException $e) {
            $this->logger->error('Webhook signature verification failed', [
                'error' => $e->getMessage(),
            ]);
            throw new WebhookException('Signature verification failed: ' . $e->getMessage(), 0, $e);
        }

        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            throw new WebhookException('Invalid JSON webhook body');
        }

        try {
            $payload = WebhookPayload::fromArray($data);

            $this->logger->info('Webhook payload parsed', [
                'type'    => $payload->getType(),
                'orderId' => $payload->getOrderId(),
                'status'  => $payload->getStatus(),
            ]);

            return $payload;
        } catch (\InvalidArgumentException $e) {
            $this->logger->error('Failed to parse webhook payload', [
                'error' => $e->getMessage(),
            ]);
            throw new WebhookException('Invalid webhook payload: ' . $e->getMessage(), 0, $e);
        }
    }
}
