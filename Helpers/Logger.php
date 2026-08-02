<?php

namespace Paymenter\Extensions\Gateways\CCPayment\Helpers;

use Illuminate\Support\Facades\Log;

class Logger
{
    private bool $debugMode;

    public function __construct(bool $debugMode = false)
    {
        $this->debugMode = $debugMode;
    }

    public function debug(string $message, array $context = []): void
    {
        if (!$this->debugMode) {
            return;
        }
        $this->write('debug', $message, $context);
    }

    public function info(string $message, array $context = []): void
    {
        $this->write('info', $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->write('warning', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->write('error', $message, $context);
    }

    public function critical(string $message, array $context = []): void
    {
        $this->write('critical', $message, $context);
    }

    private function write(string $level, string $message, array $context): void
    {
        try {
            Log::$level('[CCPayment] ' . $message, $context);
        } catch (\Throwable $e) {
            // never break the app because of logging
        }
    }
}
