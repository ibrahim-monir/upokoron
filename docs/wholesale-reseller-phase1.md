# Wholesale + Reseller — Phase 1 MVP

Main-site trade channels beside retail and the separate Supply vendor system.
Shared catalogue, shared stock (same reservation service), orders in the
existing `orders` table with `order_type`:
`retail | wholesale | reseller_stock | reseller_dropship`.

## Defaults (owner can change)

- MOQ 5 per wholesale line (per-variation `moq`), wholesale minimum
  subtotal ৳3,000, delivery charge always separate.
- Tier bands when defined: 5–19 / 20–49 / 50+ (admin CRUD in
  Admin > Wholesale & Resellers > Tiers); flat
  `wholesale_price` / `reseller_price` is the fallback.
- Reseller selling price bounds default min = reseller price,
  max = 2× reseller price (`min_selling_price` / `max_selling_price`
  override per variation).
- Earning = (selling − reseller base) × qty; pending on delivery,
  available 7 days after delivery once payment is verified
  (Admin verifies via `POST /admin/trade/orders/{id}/verify-payment`;
  `trade:promote-earnings` runs hourly and on wallet read).
- Withdrawal minimum ৳500, bKash/Nagad/bank; request reserves balance,
  rejection refunds, paid needs a transaction reference.

## Surfaces

- Public: `/wholesale`, `/become-a-reseller`, `/bulk-order`,
  `/wholesale/register`, `/reseller/register`
- Approved: `/wholesale/dashboard`, `/reseller` (catalog, orders, wallet)
- Admin: `/admin/trade` (applications, members, withdrawals, tiers, report)
- API: `/api/v1/shop/trade/*`, `/api/v1/admin/trade/*`
  (permissions `trade.view` / `trade.manage` / `trade.payout`)

Trade prices are never in public/retail payloads; pending applicants are
plain customers until approval assigns `wholesale_customer` / `reseller`.

## Not in Phase 1

Credit/due for wholesalers, courier API, referral commission, SMS/email
notifications for approval, accounting journal for wallet liability
(ledger tables are the source of truth for now).
