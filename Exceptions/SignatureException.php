<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\CCPayment\Exceptions;

use Exception;
use Throwable;

class SignatureException extends Exception
{
    private ?string $receivedSignature;
    private ?string $expectedSignature;

    public function __construct(
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
        ?string $receivedSignature = null,
        ?string $expectedSignature = null
    ) {
        parent::__construct($message, $code, $previous);
        $this->receivedSignature = $receivedSignature;
        $this->expectedSignature = $expectedSignature;
    }

    /**
     * Get received signature
     *
     * @return string|null
     */
    public function getReceivedSignature(): ?string
    {
        return $this->receivedSignature;
    }

    /**
     * Get expected signature
     *
     * @return string|null
     */
    public function getExpectedSignature(): ?string
    {
        return $this->expectedSignature;
    }

    /**
     * Set received signature
     *
     * @param string $signature
     * @return self
     */
    public function setReceivedSignature(string $signature): self
    {
        $this->receivedSignature = $signature;
        return $this;
    }

    /**
     * Set expected signature
     *
     * @param string $signature
     * @return self
     */
    public function setExpectedSignature(string $signature): self
    {
        $this->expectedSignature = $signature;
        return $this;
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
            'received_signature' => $this->receivedSignature ? substr($this->receivedSignature, 0, 10) . '...' : null,
            'expected_signature' => $this->expectedSignature ? substr($this->expectedSignature, 0, 10) . '...' : null,
            'file' => $this->getFile(),
            'line' => $this->getLine(),
        ];
    }
}
