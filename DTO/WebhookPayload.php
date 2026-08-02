<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\CCPayment\DTO;

use InvalidArgumentException;

/**
 * Represents a CCPayment V2 webhook notification.
 *
 * Typical ApiDeposit shape:
 * {
 *   "type": "ApiDeposit",
 *   "msg": {
 *     "recordId": "...",
 *     "orderId": "...",
 *     "status": "Success",
 *     "isFlaggedAsRisky": false,
 *     ...
 *   }
 * }
 *
 * Also tolerates flatter legacy shapes for resilience.
 */
class WebhookPayload
{
    private string $type;
    private string $orderId;
    private string $recordId;
    private string $status;
    private bool $isFlaggedAsRisky;
    private ?string $amount;
    private ?string $coinSymbol;
    private array $rawData;

    private const SUCCESS_STATUSES = ['success', 'paid', 'completed'];

    public function __construct(
        string $type,
        string $orderId,
        string $recordId,
        string $status,
        bool $isFlaggedAsRisky = false,
        ?string $amount = null,
        ?string $coinSymbol = null,
        array $rawData = []
    ) {
        $this->type = $type;
        $this->orderId = $orderId;
        $this->recordId = $recordId;
        $this->status = strtolower($status);
        $this->isFlaggedAsRisky = $isFlaggedAsRisky;
        $this->amount = $amount;
        $this->coinSymbol = $coinSymbol;
        $this->rawData = $rawData;
    }

    public static function fromArray(array $data): self
    {
        // Nested "msg" style (official V2)
        $msg = $data['msg'] ?? null;
        if (is_array($msg)) {
            $orderId = (string) ($msg['orderId'] ?? $msg['order_id'] ?? '');
            $recordId = (string) ($msg['recordId'] ?? $msg['record_id'] ?? '');
            $status = (string) ($msg['status'] ?? '');
            $isRisky = (bool) ($msg['isFlaggedAsRisky'] ?? $msg['is_flagged_as_risky'] ?? false);
            $amount = isset($msg['amount']) ? (string) $msg['amount'] : (isset($msg['paidAmount']) ? (string) $msg['paidAmount'] : null);
            $coinSymbol = isset($msg['coinSymbol']) ? (string) $msg['coinSymbol'] : null;
            $type = (string) ($data['type'] ?? 'ApiDeposit');
        } else {
            // Flat fallback
            $orderId = (string) ($data['orderId'] ?? $data['order_id'] ?? $data['merchant_order_no'] ?? '');
            $recordId = (string) ($data['recordId'] ?? $data['record_id'] ?? $data['order_id'] ?? '');
            $status = (string) ($data['status'] ?? $data['order_status'] ?? '');
            $isRisky = (bool) ($data['isFlaggedAsRisky'] ?? false);
            $amount = isset($data['amount']) ? (string) $data['amount'] : (isset($data['order_amount']) ? (string) $data['order_amount'] : null);
            $coinSymbol = isset($data['coinSymbol']) ? (string) $data['coinSymbol'] : null;
            $type = (string) ($data['type'] ?? 'ApiDeposit');
        }

        if ($orderId === '') {
            throw new InvalidArgumentException('Missing orderId in webhook payload');
        }
        if ($status === '') {
            throw new InvalidArgumentException('Missing status in webhook payload');
        }

        return new self(
            $type,
            $orderId,
            $recordId,
            $status,
            $isRisky,
            $amount,
            $coinSymbol,
            $data
        );
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getOrderId(): string
    {
        return $this->orderId;
    }

    public function getRecordId(): string
    {
        return $this->recordId;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function isFlaggedAsRisky(): bool
    {
        return $this->isFlaggedAsRisky;
    }

    public function getAmount(): ?string
    {
        return $this->amount;
    }

    public function getCoinSymbol(): ?string
    {
        return $this->coinSymbol;
    }

    public function getRawData(): array
    {
        return $this->rawData;
    }

    public function isSuccessful(): bool
    {
        return in_array($this->status, self::SUCCESS_STATUSES, true);
    }

    public function isPending(): bool
    {
        return $this->status === 'processing' || $this->status === 'pending';
    }

    public function isFailed(): bool
    {
        return in_array($this->status, ['failed', 'expired', 'cancelled', 'rejected'], true);
    }

    public function toArray(): array
    {
        return [
            'type'              => $this->type,
            'orderId'           => $this->orderId,
            'recordId'          => $this->recordId,
            'status'            => $this->status,
            'isFlaggedAsRisky'  => $this->isFlaggedAsRisky,
            'amount'            => $this->amount,
            'coinSymbol'        => $this->coinSymbol,
        ];
    }
}
