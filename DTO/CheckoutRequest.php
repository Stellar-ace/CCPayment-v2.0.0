<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\CCPayment\DTO;

class CheckoutRequest
{
    private string $merchantOrderNo;
    private string $amount;
    private string $currency;
    private string $description;
    private string $returnUrl;
    private string $cancelUrl;
    private string $notifyUrl;

    public function __construct(
        string $merchantOrderNo,
        string $amount,
        string $currency,
        string $description,
        string $returnUrl,
        string $cancelUrl,
        string $notifyUrl
    ) {
        $this->merchantOrderNo = $merchantOrderNo;
        $this->amount = $amount;
        $this->currency = strtoupper($currency);
        $this->description = $description;
        $this->returnUrl = $returnUrl;
        $this->cancelUrl = $cancelUrl;
        $this->notifyUrl = $notifyUrl;
    }

    /**
     * Convert DTO to array for API request
     *
     * @return array
     */
    public function toArray(): array
    {
        return [
            'merchant_order_no' => $this->merchantOrderNo,
            'order_amount' => $this->amount,
            'order_currency' => $this->currency,
            'product_name' => $this->description,
            'return_url' => $this->returnUrl,
            'cancel_url' => $this->cancelUrl,
            'notify_url' => $this->notifyUrl,
        ];
    }

    public function getMerchantOrderNo(): string
    {
        return $this->merchantOrderNo;
    }

    public function getAmount(): string
    {
        return $this->amount;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getReturnUrl(): string
    {
        return $this->returnUrl;
    }

    public function getCancelUrl(): string
    {
        return $this->cancelUrl;
    }

    public function getNotifyUrl(): string
    {
        return $this->notifyUrl;
    }
}
