<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\CCPayment\Exceptions;

use Exception;
use Throwable;

class WebhookException extends Exception
{
    private array $webhookData;

    public function __construct(
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
        array $webhookData = []
    ) {
        parent::__construct($message, $code, $previous);
        $this->webhookData = $webhookData;
    }

    /**
     * Get webhook data
     *
     * @return array
     */
    public function getWebhookData(): array
    {
        return $this->webhookData;
    }

    /**
     * Set webhook data
     *
     * @param array $data
     * @return self
     */
    public function setWebhookData(array $data): self
    {
        $this->webhookData = $data;
        return $this;
    }

    /**
     * Check if webhook data exists
     *
     * @return bool
     */
    public function hasWebhookData(): bool
    {
        return !empty($this->webhookData);
    }

    /**
     * Get specific field from webhook data
     *
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public function getWebhookField(string $key, $default = null)
    {
        return $this->webhookData[$key] ?? $default;
    }

    /**
     * Convert to array for logging
     *
     * @return array
     */
    public function toArray(): array
    {
        return [
            'message' => $this->getMessage(),
            'code' => $this->getCode(),
            'webhook_data' => $this->sanitizeWebhookData(),
            'file' => $this->getFile(),
            'line' => $this->getLine(),
        ];
    }

    /**
     * Sanitize webhook data for logging (remove sensitive info)
     *
     * @return array
     */
    private function sanitizeWebhookData(): array
    {
        $sanitized = $this->webhookData;
        
        $sensitiveKeys = ['sign', 'signature', 'token', 'password', 'secret'];
        
        foreach ($sensitiveKeys as $key) {
            if (isset($sanitized[$key])) {
                $sanitized[$key] = '***REDACTED***';
            }
        }

        return $sanitized;
    }
}
