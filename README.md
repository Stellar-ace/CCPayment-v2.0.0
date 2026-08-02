# CCPayment Gateway for Paymenter

Accept cryptocurrency payments in Paymenter via [CCPayment](https://ccpayment.com) Hosted Checkout (API v2).

Customers pay in the crypto of their choice; you receive the equivalent of your invoice amount in the invoice currency (USD, INR, EUR, and more).

---

## Features

- **Hosted Checkout** — redirect customers to CCPayment’s secure payment page
- **Multi-currency** — correct `priceFiatId` per invoice (USD, INR, EUR, …) via `getFiatList`
- **900+ cryptocurrencies** — customer selects coin/network on checkout
- **Webhooks** — automatic invoice marking as paid (HMAC-SHA256 verified)
- **Buyer email** — optional payment confirmation to the customer
- **Debug logging** — optional detailed logs for troubleshooting
- **Paymenter-native** — matches official gateway patterns (`pay(Invoice, $total)`, `$this->config()`)

---

## Requirements

| Requirement | Version / note |
|-------------|----------------|
| Paymenter | 1.x |
| PHP | 8.1+ (8.3 recommended) |
| Extensions | `curl`, `openssl`, `json`, `mbstring` |
| HTTPS | Required for webhooks |
| CCPayment account | [console.ccpayment.com](https://console.ccpayment.com) with App ID & App Secret |

---

## Installation

### 1. Upload the extension

Copy the entire `CCPayment` folder into your Paymenter extensions directory:

```text
/path/to/paymenter/extensions/Gateways/CCPayment/
```

Structure should look like:

```text
extensions/Gateways/CCPayment/
├── CCPayment.php
├── routes.php
├── logo.svg
├── LICENSE
├── README.md
├── Services/
├── DTO/
├── Helpers/
└── Exceptions/
```

### 2. Permissions

```bash
cd /path/to/paymenter
chmod -R 755 extensions/Gateways/CCPayment
# Optional, match your web user:
# chown -R www-data:www-data extensions/Gateways/CCPayment
```

### 3. Clear caches

```bash
php artisan cache:clear
php artisan config:clear
php artisan route:clear
php artisan view:clear
```

### 4. Enable & configure

1. Log in to **Paymenter Admin**
2. Open **Gateways** (or **Extensions → Gateways**)
3. Enable **CCPayment**
4. Fill in:

| Field | Description |
|-------|-------------|
| **App ID** | From CCPayment → Developer |
| **App Secret** | From CCPayment → Developer (keep private) |
| **Currency** | Fallback fiat if invoice has no currency (e.g. `USD` or `INR`) |
| **Debug Mode** | Enable while testing; disable in production |

5. Save

### 5. Configure webhook in CCPayment

1. Open [CCPayment Console](https://console.ccpayment.com) → **Developer → Webhook URL**
2. Set:

```text
https://YOUR-DOMAIN.com/extensions/gateways/ccpayment/webhook
```

3. Save  

Do **not** rely on per-request `notifyUrl` unless you also add your domain under **notifyUrl Domain Whitelist**.

### 6. Test

1. Create a small invoice
2. Pay with **CCPayment**
3. Complete payment on the CCPayment page
4. Confirm the invoice becomes **Paid** after the webhook

---

## How it works

1. Customer clicks **Pay with CCPayment** on an invoice  
2. Extension calls `POST /createInvoiceUrl` with amount, `priceFiatId`, product name, return URLs, and optional `buyerEmail`  
3. Customer is redirected to the Hosted Checkout page and pays in any supported crypto  
4. CCPayment sends a signed webhook to your server  
5. Extension verifies the signature, confirms the order via `getInvoiceOrderInfo`, then records the payment  

**Important:** Webhooks are notifications only. Status is always confirmed with the Get Order Information API before marking an invoice paid. Risky deposits are not auto-credited.

---

## Configuration notes

### Currencies

The invoice currency (`currency_code`) is preferred. The extension resolves `priceFiatId` by:

1. Calling **getFiatList** (live)
2. Falling back to a built-in map (e.g. **USD = 1033**, **INR = 1014**)

If the currency is unsupported, checkout fails with a clear error instead of defaulting to USD.

### Webhook response

The endpoint responds with plain text `Success` (HTTP 200) as required by CCPayment.

### Security

- Request signing: **HMAC-SHA256** (`Appid + Timestamp + body`)
- Webhook verification: same algorithm on headers + raw body
- Timing-safe signature comparison
- Timestamp window checks
- Secrets are not written to logs

---

## Troubleshooting

| Problem | What to check |
|---------|----------------|
| 500 on Pay | `storage/logs/laravel.log` — look for `[CCPayment]` |
| `notifyurl not in whitelist` | Use global Webhook URL only, or whitelist your domain |
| Wrong amount for INR/EUR | Ensure invoice currency is set; enable Debug Mode and check `priceFiatId` in logs |
| Invoice stays unpaid | Global webhook URL, HTTPS, firewall; confirm webhook hits `/extensions/gateways/ccpayment/webhook` |
| Gateway missing | Clear caches; confirm folder path `extensions/Gateways/CCPayment/` |

Enable **Debug Mode**, reproduce the issue, then inspect:

```bash
grep CCPayment storage/logs/laravel.log | tail -50
```

---

## Support

- **CCPayment API / credentials:** [CCPayment Support](https://ccpayment.com/en/support-center)
- **This extension:** open an issue on the repository where you obtained it

---

## Changelog

### 2.0.0

- Official CCPayment **API v2** (HMAC-SHA256 header auth)
- Hosted Checkout via `createInvoiceUrl`
- Multi-fiat `priceFiatId` (including INR)
- Webhook verification + order confirmation
- Buyer email support
- Paymenter-compatible `pay(Invoice, $total)` API

---

## License

MIT License — see [LICENSE](LICENSE).

---

## Credits

- Payment processor: [CCPayment](https://ccpayment.com)
- Billing platform: [Paymenter](https://paymenter.org)

Not affiliated with CCPayment or Paymenter. Use at your own risk; test thoroughly before production.
