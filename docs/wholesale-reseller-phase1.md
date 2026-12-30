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

## Phase 1 completion (30 Dec 2026, master-prompt gap fill)

Owner rules kept: wholesale price = supply price synced (only delivery
differs — Supply free, online wholesale pays zone charge); wholesale
catalog mirrors `supply_visible` products; manual per-variation tier
overrides default bulk tiers (20+ pcs 3% off, 50+ pcs 5% off, editable
in Admin > Wholesale Panel > Tiers). Wholesale and reseller panels are
separate (`/wholesale/dashboard`, `/reseller`; admin `/admin/wholesale`,
`/admin/resellers`, `/admin/trade` overview).

Added:
- Reseller dashboard home (cards, recent orders/earnings, popular
  products, quick actions), sidebar navigation, price calculator,
  private customer list (CRUD/search/history, prefill + link on order),
  earnings/wallet/withdraw/reports/profile/help sections, notifications.
- `reseller_customers`, `trade_notifications` tables; orders gain
  `reseller_customer_id`, `courier_name`, `tracking_id`;
  `product_variations.reseller_available`;
  `trade_applications.internal_notes`
  (migration `2026_12_30_000300_trade_phase2_customers_notifications`).
- In-app notifications (application, order status, earning, withdrawal)
  for reseller + admin; mirrored to existing gated SMS/email when
  configured. No OTP infrastructure exists — mobile OTP not implemented.
- Admin settings (Admin > Reseller Panel > Settings): reseller system
  on/off, stock/dropship model on/off, minimum withdrawal (default
  ৳500), earning release days (default 7) — all enforced server-side.
- Delivery charge bearer on dropship (customer pays, or reseller pays
  from profit; order rejected if profit < delivery).
- Per-product reseller availability toggle + bulk reseller price tool
  (preview dry-run first, then apply; audited).
- Admin reseller detail (orders/earnings/wallet/withdrawals/activity),
  internal notes + request-more-info, suspend/reactivate, manual wallet
  adjustment (reason required, ledger + audit), extended reports
  (pending liabilities, top resellers, cancelled/returned, product-wise).
- Duplicate application guard (same phone/email pending/approved, same
  channel) + existing apply throttle.

## Deployment / rollback

Deploy: single push to `main` (GitHub Actions auto-deploys + migrates),
never parallel pushes; confirm Actions success, then verify
`/reseller`, `/wholesale/dashboard`, `/admin/resellers` and
`GET /api/v1/shop/trade/me` settings payload live.
Rollback: revert the commit and push once; migration is additive
(new tables/nullable columns) so code rollback is safe without dropping
data. Dropping `reseller_customers`/`trade_notifications` loses only
that new data. Settings default to current behaviour if unset.
