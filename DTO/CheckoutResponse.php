<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\CCPayment\DTO;

use InvalidArgumentException;

class CheckoutResponse
{
    private string $orderId;
    private string $checkoutUrl;
    private ?string $merchantOrderNo;

    public function __construct(
        string $orderId,
        string $checkoutUrl,
        ?string $merchantOrderNo = null
    ) {
        $this->orderId = $orderId;
        $this->checkoutUrl = $checkoutUrl;
        $this->merchantOrderNo = $merchantOrderNo;
    }

    /**
     * Create CheckoutResponse from API response array
     *
     * @param array $data
     * @return self
     * @throws InvalidArgumentException
     */
    public static function fromArray(array $data): self
    {
        $orderId = $data['order_id'] ?? $data['orderId'] ?? null;
        $checkoutUrl = $data['checkout_url'] ?? $data['checkoutUrl'] ?? $data['payment_url'] ?? null;
        $merchantOrderNo = $data['merchant_order_no'] ?? $data['merchantOrderNo'] ?? null;

        if (empty($orderId)) {
            throw new InvalidArgumentException('Missing order_id in response');
        }

        if (empty($checkoutUrl)) {
            throw new InvalidArgumentException('Missing checkout_url in response');
        }

        return new self($orderId, $checkoutUrl, $merchantOrderNo);
    }

    public function getOrderId(): string
    {
        return $this->orderId;
    }

    public function getCheckoutUrl(): string
    {
        return $this->checkoutUrl;
    }

    public function getMerchantOrderNo(): ?string
    {
        return $this->merchantOrderNo;
    }

    /**
     * Convert to array
     *
     * @return array
     */
    public function toArray(): array
    {
        return [
            'order_id' => $this->orderId,
            'checkout_url' => $this->checkoutUrl,
            'merchant_order_no' => $this->merchantOrderNo,
        ];
    }
}
