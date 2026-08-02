# Changelog

## [2.0.0] — 2026-08-02

### Added
- CCPayment API v2 integration (HMAC-SHA256 header authentication)
- Hosted Checkout via `createInvoiceUrl`
- Dynamic fiat resolution (`getFiatList`) with INR/USD and other fallbacks
- Webhook signature verification and order confirmation before crediting
- Optional `buyerEmail` for CCPayment payment emails
- Debug mode and structured logging

### Security
- Timing-safe signature comparison
- Timestamp validation on webhooks
- No secrets in log output

### Compatibility
- Paymenter gateway contract: `pay(Invoice $invoice, $total)`, `$this->config()`
- PHP 8.1+
