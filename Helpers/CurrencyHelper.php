<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Gateways\CCPayment\Helpers;

class CurrencyHelper
{
    /**
     * Supported cryptocurrency codes
     */
    private const SUPPORTED_CRYPTOS = [
        'BTC', 'ETH', 'USDT', 'USDC', 'BNB', 'TRX', 'DOGE', 'LTC', 'XRP',
        'ADA', 'DOT', 'SOL', 'MATIC', 'AVAX', 'ATOM', 'XLM', 'EOS', 'XMR',
    ];

    /**
     * Supported fiat currency codes
     */
    private const SUPPORTED_FIATS = [
        'USD', 'EUR', 'GBP', 'CNY', 'JPY', 'KRW', 'INR', 'CAD', 'AUD',
        'CHF', 'HKD', 'SGD', 'NZD', 'SEK', 'NOK', 'MXN', 'BRL', 'ZAR',
    ];

    /**
     * Currency decimal places
     */
    private const DECIMAL_PLACES = [
        'BTC' => 8,
        'ETH' => 8,
        'USDT' => 2,
        'USDC' => 2,
        'USD' => 2,
        'EUR' => 2,
        'GBP' => 2,
        'JPY' => 0,
        'KRW' => 0,
    ];

    /**
     * Format amount for display
     *
     * @param string|float $amount
     * @param string $currency
     * @return string
     */
    public static function formatAmount($amount, string $currency): string
    {
        $currency = strtoupper($currency);
        $decimals = self::DECIMAL_PLACES[$currency] ?? 2;
        
        return number_format((float) $amount, $decimals, '.', '');
    }

    /**
     * Check if currency is supported
     *
     * @param string $currency
     * @return bool
     */
    public static function isSupported(string $currency): bool
    {
        $currency = strtoupper($currency);
        
        return in_array($currency, self::SUPPORTED_FIATS, true)
            || in_array($currency, self::SUPPORTED_CRYPTOS, true);
    }

    /**
     * Check if currency is cryptocurrency
     *
     * @param string $currency
     * @return bool
     */
    public static function isCrypto(string $currency): bool
    {
        return in_array(strtoupper($currency), self::SUPPORTED_CRYPTOS, true);
    }

    /**
     * Check if currency is fiat
     *
     * @param string $currency
     * @return bool
     */
    public static function isFiat(string $currency): bool
    {
        return in_array(strtoupper($currency), self::SUPPORTED_FIATS, true);
    }

    /**
     * Get decimal places for currency
     *
     * @param string $currency
     * @return int
     */
    public static function getDecimalPlaces(string $currency): int
    {
        return self::DECIMAL_PLACES[strtoupper($currency)] ?? 2;
    }

    /**
     * Convert amount to smallest unit (e.g., cents for USD, satoshi for BTC)
     *
     * @param string|float $amount
     * @param string $currency
     * @return int
     */
    public static function toSmallestUnit($amount, string $currency): int
    {
        $decimals = self::getDecimalPlaces($currency);
        return (int) round((float) $amount * pow(10, $decimals));
    }

    /**
     * Convert from smallest unit to standard amount
     *
     * @param int $smallestUnit
     * @param string $currency
     * @return string
     */
    public static function fromSmallestUnit(int $smallestUnit, string $currency): string
    {
        $decimals = self::getDecimalPlaces($currency);
        $amount = $smallestUnit / pow(10, $decimals);
        
        return number_format($amount, $decimals, '.', '');
    }

    /**
     * Get list of supported fiat currencies
     *
     * @return array
     */
    public static function getSupportedFiats(): array
    {
        return self::SUPPORTED_FIATS;
    }

    /**
     * Get list of supported cryptocurrencies
     *
     * @return array
     */
    public static function getSupportedCryptos(): array
    {
        return self::SUPPORTED_CRYPTOS;
    }

    /**
     * Get all supported currencies
     *
     * @return array
     */
    public static function getAllSupported(): array
    {
        return array_merge(self::SUPPORTED_FIATS, self::SUPPORTED_CRYPTOS);
    }

    /**
     * Validate currency code format
     *
     * @param string $currency
     * @return bool
     */
    public static function isValidFormat(string $currency): bool
    {
        return (bool) preg_match('/^[A-Z]{3,4}$/', strtoupper($currency));
    }
}
