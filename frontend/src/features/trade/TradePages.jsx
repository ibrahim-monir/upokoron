import { useEffect, useMemo, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { api, ApiError } from '../../lib/api'
import { dateTime, money } from '../../lib/format'
import { useTranslation } from '../../lib/i18n'
import { useAuthStore } from '../../stores/authStore'
import { Button, Card, Field, useToast } from '../../components/ui'
import { inputCls, useApi } from './tradeShared'

/*
 * Wholesale + reseller storefront (Phase 1). Landing pages are public;
 * prices only ever render from the approved-channel catalog endpoint, so a
 * pending or retail visitor never sees a trade price in this UI.
 */

export function TradeLandingPage({ type }) {
  const { t } = useTranslation()
  const isWholesale = type === 'wholesale'
  const faqs = isWholesale
    ? [
        [t('trade.faqW1q'), t('trade.faqW1a')],
        [t('trade.faqW2q'), t('trade.faqW2a')],
        [t('trade.faqW3q'), t('trade.faqW3a')],
      ]
    : [
        [t('trade.faqR1q'), t('trade.faqR1a')],
        [t('trade.faqR2q'), t('trade.faqR2a')],
        [t('trade.faqR3q'), t('trade.faqR3a')],
      ]

  return (
    <div className="mx-auto max-w-4xl px-4 py-10">
      <p className="text-sm font-semibold uppercase tracking-wider text-brand-700">
        {isWholesale ? t('trade.wholesale') : t('trade.reseller')}
      </p>
      <h1 className="mt-2 text-3xl font-bold text-ink-900">
        {isWholesale ? t('trade.wholesaleTitle') : t('trade.resellerTitle')}
      </h1>
      <p className="mt-3 text-ink-600">{isWholesale ? t('trade.wholesaleBody') : t('trade.resellerBody')}</p>

      <div className="mt-6 flex flex-wrap gap-3">
        <Link
          to={isWholesale ? '/wholesale/register' : '/reseller/register'}
          className="rounded-lg bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white"
        >
          {t('trade.applyNow')}
        </Link>
        <Link to="/bulk-order" className="rounded-lg border border-ink-200 px-5 py-2.5 text-sm font-semibold text-ink-800">
          {t('trade.bulkOrder')}
        </Link>
      </div>

      <div className="mt-10 space-y-4">
        <h2 className="text-xl font-semibold text-ink-900">{t('trade.faq')}</h2>
        {faqs.map(([q, a]) => (
          <Card key={q} className="p-4">
            <p className="font-medium text-ink-900">{q}</p>
            <p className="mt-1 text-sm text-ink-600">{a}</p>
          </Card>
        ))}
      </div>
    </div>
  )
}

export function BulkOrderPage() {
  const { t } = useTranslation()
  return (
    <div className="mx-auto max-w-4xl px-4 py-10">
      <h1 className="text-3xl font-bold text-ink-900">{t('trade.bulkTitle')}</h1>
      <p className="mt-3 text-ink-600">{t('trade.bulkBody')}</p>
      <div className="mt-6 flex flex-wrap gap-3">
        <Link to="/wholesale/register" className="rounded-lg bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white">
          {t('trade.wholesale')}
        </Link>
        <Link to="/reseller/register" className="rounded-lg border border-ink-200 px-5 py-2.5 text-sm font-semibold text-ink-800">
          {t('trade.reseller')}
        </Link>
        <Link to="/contact" className="rounded-lg border border-ink-200 px-5 py-2.5 text-sm font-semibold text-ink-800">
          {t('header.contact')}
        </Link>
      </div>
    </div>
  )
}

export function TradeRegisterPage({ type }) {
  const { t } = useTranslation()
  const toast = useToast()
  const navigate = useNavigate()
  const user = useAuthStore((s) => s.user)
  const [form, setForm] = useState({
    name: user?.name ?? '', phone: user?.phone ?? '', email: user?.email ?? '', password: '',
    business_name: '', business_type: '', district: '', thana: '', address: '',
    payment_method: 'bkash', payment_account: '', trade_license: '', nid: '', facebook_url: '', invite_code: '',
    terms: false,
  })
  const [busy, setBusy] = useState(false)
  const [invitationOnly, setInvitationOnly] = useState(false)
  useEffect(() => {
    if (type !== 'reseller') return
    api.get('/shop/trade/reseller/registration-status')
      .then((r) => setInvitationOnly(Boolean(r.data?.data?.invitation_only)))
      .catch(() => {})
  }, [type])
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value })

  async function submit(e) {
    e.preventDefault()
    setBusy(true)
    try {
      await api.post(`/shop/trade/${type}/apply`, form)
      toast.success(t('trade.applied'))
      navigate(user ? `/${type === 'wholesale' ? 'wholesale' : 'reseller'}/dashboard` : '/login')
    } catch (err) {
      toast.error(err instanceof ApiError ? err.message : t('trade.failed'))
    } finally {
      setBusy(false)
    }
  }

  const fields = [
    ['name', t('trade.name'), true], ['phone', t('trade.mobile'), true],
    ['email', t('trade.emailOptional'), false],
    ...(user ? [] : [['password', t('trade.password'), true]]),
    ['business_name', t('trade.businessName'), false],
    ['business_type', t('trade.businessType'), false],
    ['district', t('trade.district'), true], ['thana', t('trade.thana'), false],
    ['address', t('trade.address'), true],
    ...(type === 'reseller'
      ? [['payment_account', t('trade.paymentAccount'), false], ['facebook_url', t('trade.facebookUrl'), false]]
      : [['trade_license', t('trade.tradeLicense'), false]]),
    ['nid', t('trade.nidOptional'), false],
  ]

  return (
    <div className="mx-auto max-w-2xl px-4 py-10">
      <h1 className="text-2xl font-bold text-ink-900">
        {type === 'wholesale' ? t('trade.wholesaleRegister') : t('trade.resellerRegister')}
      </h1>
      <p className="mt-2 text-sm text-ink-600">{t('trade.approvalNote')}</p>
      {type === 'reseller' && invitationOnly && (
        <p className="mt-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
          {t('trade.invitationOnly')}
        </p>
      )}
      <form onSubmit={submit} className="mt-6 grid gap-4 sm:grid-cols-2">
        {fields.map(([key, label, required]) => (
          <Field key={key} label={label} required={required}>
            {({ id }) => (
              <input
                id={id}
                className={inputCls} value={form[key]} onChange={set(key)} required={required}
                type={key === 'password' ? 'password' : key === 'email' ? 'email' : 'text'}
              />
            )}
          </Field>
        ))}
        {type === 'reseller' && invitationOnly && (
          <Field label={t('trade.inviteCode')} required>
            {({ id }) => (
              <input id={id} className={inputCls} value={form.invite_code}
                onChange={set('invite_code')} required placeholder="UPK-XXXXXXXX" />
            )}
          </Field>
        )}
        {type === 'reseller' && (
          <Field label={t('trade.paymentMethod')}>
            {({ id }) => (
              <select id={id} className={inputCls} value={form.payment_method} onChange={set('payment_method')}>
                <option value="bkash">bKash</option>
                <option value="nagad">Nagad</option>
                <option value="bank">Bank</option>
              </select>
            )}
          </Field>
        )}
        <label className="flex items-center gap-2 text-sm text-ink-700 sm:col-span-2">
          <input type="checkbox" checked={form.terms} onChange={set('terms')} required />
          {t('trade.termsAgree')}
        </label>
        <div className="sm:col-span-2">
          <Button type="submit" disabled={busy}>{t('trade.submitApplication')}</Button>
        </div>
      </form>
    </div>
  )
}

export function CatalogOrder({ type, settings = null, initialMode = null, onPlaced = null }) {
  const { t } = useTranslation()
  const toast = useToast()
  const [search, setSearch] = useState('')
  const { data, loading, error } = useApi(`/shop/trade/${type}/catalog?search=${encodeURIComponent(search)}`, [search])
  const [cart, setCart] = useState({}) // variationId -> {qty, selling, variation, product}
  const [ship, setShip] = useState({ ship_name: '', ship_phone: '', ship_address: '', ship_city: '', ship_district: '' })
  const dropshipEnabled = settings?.dropship_model_enabled !== false
  const stockEnabled = settings?.stock_model_enabled !== false
  const [mode, setMode] = useState(() => {
    if (type !== 'reseller') return 'wholesale'
    if (initialMode) return initialMode
    return dropshipEnabled ? 'reseller_dropship' : 'reseller_stock'
  })
  const [paymentMode, setPaymentMode] = useState('cod')
  const [bearer, setBearer] = useState('customer')
  const [estDelivery, setEstDelivery] = useState('')
  const [customerId, setCustomerId] = useState('')
  const customers = useApi(type === 'reseller' ? '/shop/trade/customers?per_page=100' : '/shop/trade/me')
  const [busy, setBusy] = useState(false)

  // If the owner switches a model off while the panel is open, fall back
  // to the model that is still on instead of submitting a refused order.
  useEffect(() => {
    if (type !== 'reseller') return
    if (mode === 'reseller_dropship' && !dropshipEnabled && stockEnabled) setMode('reseller_stock')
    if (mode === 'reseller_stock' && !stockEnabled && dropshipEnabled) setMode('reseller_dropship')
  }, [type, mode, dropshipEnabled, stockEnabled])

  const lines = Object.values(cart)
  const subtotal = useMemo(
    () => lines.reduce((sum, l) => sum + Number(l.variation.trade_price) * Number(l.qty || 0), 0),
    [lines],
  )
  const sellingSubtotal = useMemo(
    () => lines.reduce((sum, l) => sum + Number(l.selling || 0) * Number(l.qty || 0), 0),
    [lines],
  )
  const delivery = Number(estDelivery || 0)
  const grossProfit = sellingSubtotal - subtotal
  const isDropship = mode === 'reseller_dropship'
  // Mirrors TradeOrderService + WalletService: bearer 'customer' adds the
  // delivery charge to the COD total and leaves profit untouched; bearer
  // 'reseller' keeps the COD total at the selling prices and deducts the
  // delivery charge from the earning (refused when profit < delivery).
  const codTotal = type === 'reseller'
    ? (isDropship ? sellingSubtotal + (bearer === 'customer' ? delivery : 0) : subtotal + delivery)
    : subtotal
  const estimatedEarning = grossProfit - (isDropship && bearer === 'reseller' ? delivery : 0)
  const outOfBounds = isDropship && lines.some((l) => {
    const selling = Number(l.selling)
    return Number.isNaN(selling)
      || selling < Number(l.variation.min_selling_price)
      || selling > Number(l.variation.max_selling_price)
  })
  const profitBelowDelivery = isDropship && bearer === 'reseller' && lines.length > 0 && grossProfit < delivery
  const modelOff = type === 'reseller' && !dropshipEnabled && !stockEnabled

  if (loading && !data) return <p className="py-8 text-ink-600">{t('trade.loading')}</p>
  if (error) {
    return (
      <Card className="p-5">
        <p className="font-medium text-ink-900">{t('trade.notApproved')}</p>
        <Link className="mt-3 inline-block text-sm font-semibold text-brand-700" to={`/${type === 'wholesale' ? 'wholesale' : 'reseller'}/register`}>
          {t('trade.applyNow')}
        </Link>
      </Card>
    )
  }

  function add(product, variation) {
    setCart((c) => ({
      ...c,
      [variation.id]: c[variation.id] ?? {
        product, variation,
        qty: type === 'wholesale' ? variation.moq : 1,
        selling: variation.min_selling_price ?? variation.trade_price,
      },
    }))
  }

  function pickCustomer(id) {
    setCustomerId(id)
    const customer = (customers.data?.data ?? []).find((c) => String(c.id) === String(id))
    if (!customer) return
    setShip({
      ship_name: customer.name ?? '',
      ship_phone: customer.phone ?? '',
      ship_address: customer.address ?? '',
      ship_city: customer.thana ?? '',
      ship_district: customer.district ?? '',
    })
  }

  async function placeOrder() {
    setBusy(true)
    try {
      const r = await api.post('/shop/trade/orders', {
        order_type: mode,
        payment_mode: paymentMode,
        idempotency_key: `web-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
        ...(isDropship ? { delivery_charge_bearer: bearer } : {}),
        ...(isDropship && customerId ? { reseller_customer_id: Number(customerId) } : {}),
        items: lines.map((l) => ({
          product_variation_id: l.variation.id,
          quantity: Number(l.qty),
          ...(isDropship ? { selling_price: Number(l.selling) } : {}),
        })),
        ...ship,
      })
      toast.success(`${t('trade.orderPlaced')} ${r.data.data.number}`)
      setCart({})
      onPlaced?.(r.data.data)
    } catch (err) {
      toast.error(err instanceof ApiError ? err.message : t('trade.failed'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="grid gap-6 lg:grid-cols-[1fr_360px]">
      <div>
        <input className={inputCls} placeholder={t('header.searchPlaceholder')} value={search}
          onChange={(e) => setSearch(e.target.value)} />
        <div className="mt-4 space-y-3">
          {(data?.data ?? []).map((product) => (
            <Card key={product.id} className="p-4">
              <p className="font-medium text-ink-900">{product.name}</p>
              {product.variations.map((v) => (
                <div key={v.id} className="mt-2 flex flex-wrap items-center gap-3 text-sm">
                  <span className="text-ink-600">{v.name || v.sku}</span>
                  <span className="font-semibold text-ink-900">{money(v.trade_price)}</span>
                  <span className="text-ink-500 line-through">{money(v.retail_price)}</span>
                  {type === 'wholesale' && <span className="text-ink-500">MOQ {v.moq}</span>}
                  {type === 'reseller' && (
                    <span className="text-xs text-ink-500">
                      {t('trade.allowedRange', { min: money(v.min_selling_price), max: money(v.max_selling_price) })}
                    </span>
                  )}
                  {v.tiers?.length > 0 && (
                    <span className="text-ink-500">
                      {v.tiers.map((tier) => `${tier.min_qty}${tier.max_qty ? `–${tier.max_qty}` : '+'}: ${money(tier.unit_price)}`).join(' · ')}
                    </span>
                  )}
                  <Button type="button" onClick={() => add(product, v)}>{t('trade.add')}</Button>
                </div>
              ))}
            </Card>
          ))}
          {(data?.data ?? []).length === 0 && <p className="text-sm text-ink-500">{t('trade.noData')}</p>}
        </div>
      </div>

      <Card className="h-fit p-4">
        <h2 className="font-semibold text-ink-900">{t('trade.yourOrder')}</h2>
        {type === 'reseller' && (
          <div className="mt-3 flex flex-wrap gap-2 text-sm">
            {[['reseller_dropship', t('trade.dropship'), dropshipEnabled],
              ['reseller_stock', t('trade.stockPurchase'), stockEnabled]]
              .filter(([, , enabled]) => enabled)
              .map(([value, label]) => (
                <button key={value} type="button" onClick={() => setMode(value)}
                  className={`rounded-lg px-3 py-1.5 font-medium ${mode === value ? 'bg-brand-600 text-white' : 'border border-ink-200 text-ink-700'}`}>
                  {label}
                </button>
              ))}
          </div>
        )}
        {type === 'reseller' && !dropshipEnabled && (
          <p className="mt-2 text-xs text-amber-700">{t('trade.dropshipModelDisabled')}</p>
        )}
        {type === 'reseller' && !stockEnabled && (
          <p className="mt-2 text-xs text-amber-700">{t('trade.stockModelDisabled')}</p>
        )}
        <div className="mt-3 space-y-3">
          {lines.map((l) => {
            const selling = Number(l.selling)
            const lineOut = isDropship && (Number.isNaN(selling)
              || selling < Number(l.variation.min_selling_price)
              || selling > Number(l.variation.max_selling_price))
            return (
              <div key={l.variation.id} className="text-sm">
                <p className="font-medium text-ink-900">{l.product.name}</p>
                <div className="mt-1 flex items-center gap-2">
                  <input type="number" min="1" className={`${inputCls} w-20`} value={l.qty}
                    aria-label={t('trade.quantity')}
                    onChange={(e) => setCart({ ...cart, [l.variation.id]: { ...l, qty: e.target.value } })} />
                  <span className="text-ink-600">× {money(l.variation.trade_price)}</span>
                  {isDropship && (
                    <input type="number" className={`${inputCls} w-28 ${lineOut ? 'border-red-500' : ''}`} value={l.selling}
                      aria-label={t('trade.sellingPrice')}
                      title={`${money(l.variation.min_selling_price)} – ${money(l.variation.max_selling_price)}`}
                      onChange={(e) => setCart({ ...cart, [l.variation.id]: { ...l, selling: e.target.value } })} />
                  )}
                  <button type="button" className="text-red-600"
                    onClick={() => { const c = { ...cart }; delete c[l.variation.id]; setCart(c) }}>×</button>
                </div>
                {isDropship && (
                  <p className={`mt-1 text-xs ${lineOut ? 'text-red-600' : 'text-ink-500'}`}>
                    {lineOut
                      ? t('trade.sellingOutOfRange', {
                        min: money(l.variation.min_selling_price),
                        max: money(l.variation.max_selling_price),
                      })
                      : `${t('trade.profit')}: ${money((Number(l.selling) - Number(l.variation.trade_price)) * Number(l.qty || 0))}`}
                  </p>
                )}
              </div>
            )
          })}
          {lines.length === 0 && <p className="text-sm text-ink-500">{t('trade.emptyCart')}</p>}
        </div>
        <p className="mt-3 text-sm font-semibold text-ink-900">{t('trade.subtotal')}: {money(subtotal)}</p>
        {type === 'wholesale' && <p className="text-xs text-ink-500">{t('trade.wholesaleMin')}</p>}

        {type === 'reseller' && (
          <div className="mt-4 space-y-3 rounded-xl bg-ink-50 p-3 text-sm">
            {isDropship && (
              <div>
                <p className="font-medium text-ink-900">{t('trade.deliveryBearer')}</p>
                <div className="mt-2 grid gap-2">
                  {[['customer', t('trade.bearerCustomer')], ['reseller', t('trade.bearerReseller')]].map(([value, label]) => (
                    <label key={value} className="flex items-center gap-2 text-ink-700">
                      <input type="radio" name="delivery-bearer" checked={bearer === value}
                        onChange={() => setBearer(value)} />
                      {label}
                    </label>
                  ))}
                </div>
              </div>
            )}
            <label className="block text-ink-700">
              {t('trade.estDeliveryCharge')}
              <input type="number" min="0" className={`${inputCls} mt-1`} value={estDelivery}
                placeholder="0" onChange={(e) => setEstDelivery(e.target.value)} />
            </label>
            <div className="space-y-1 text-ink-700">
              <p className="flex justify-between"><span>{t('trade.baseCost')}</span><span>{money(subtotal)}</span></p>
              {isDropship && (
                <p className="flex justify-between">
                  <span>{t('trade.sellingPrice')}</span><span>{money(sellingSubtotal)}</span>
                </p>
              )}
              <p className="flex justify-between font-semibold text-ink-900">
                <span>{t('trade.codTotal')}</span><span>{money(codTotal)}</span>
              </p>
              {isDropship && (
                <p className="flex justify-between font-semibold text-emerald-700">
                  <span>{t('trade.estimatedEarning')}</span><span>{money(estimatedEarning)}</span>
                </p>
              )}
            </div>
            {profitBelowDelivery && <p className="text-xs text-red-600">{t('trade.profitBelowDelivery')}</p>}
            <p className="text-xs text-ink-500">{t('trade.estimateNote')}</p>
          </div>
        )}

        <div className="mt-4 grid gap-2">
          {type === 'reseller' && isDropship && (
            <select className={inputCls} value={customerId} aria-label={t('trade.selectCustomer')}
              onChange={(e) => pickCustomer(e.target.value)}>
              <option value="">{t('trade.selectCustomer')} — {t('trade.newCustomerManual')}</option>
              {(customers.data?.data ?? []).map((c) => (
                <option key={c.id} value={c.id}>{c.name} · {c.phone}</option>
              ))}
            </select>
          )}
          {[['ship_name', t('trade.customerName')], ['ship_phone', t('trade.mobile')],
            ['ship_address', t('trade.address')], ['ship_city', t('trade.city')],
            ['ship_district', t('trade.district')]].map(([key, label]) => (
            <input key={key} className={inputCls} placeholder={label} value={ship[key]}
              onChange={(e) => setShip({ ...ship, [key]: e.target.value })} />
          ))}
          <select className={inputCls} value={paymentMode} onChange={(e) => setPaymentMode(e.target.value)}>
            <option value="cod">{t('footer.cashOnDelivery')}</option>
            <option value="prepaid">{t('trade.prepaid')}</option>
          </select>
          <Button type="button"
            disabled={busy || lines.length === 0 || outOfBounds || profitBelowDelivery || modelOff}
            onClick={placeOrder}>
            {t('trade.placeOrder')}
          </Button>
        </div>
      </Card>
    </div>
  )
}

export function OrderDetail({ orderId }) {
  const { t } = useTranslation()
  const { data, loading, error } = useApi(`/shop/trade/orders/${orderId}`, [orderId])
  const order = data?.data
  if (loading && !order) return <p className="mt-3 text-sm text-ink-500">{t('trade.loading')}</p>
  if (error || !order) return <p className="mt-3 text-sm text-red-600">{t('trade.failed')}</p>
  return (
    <div className="mt-3 space-y-3 border-t border-ink-100 pt-3">
      <div className="grid gap-1 text-sm text-ink-600 sm:grid-cols-2">
        <p>{t('trade.subtotal')}: <span className="font-medium text-ink-900">{money(order.subtotal)}</span></p>
        <p>{t('trade.shippingCharge')}: <span className="font-medium text-ink-900">{money(order.shipping_charge)}</span>
          {' '}({order.delivery_charge_bearer === 'reseller' ? t('trade.bearerReseller') : t('trade.bearerCustomer')})</p>
        <p>{t('trade.total')}: <span className="font-medium text-ink-900">{money(order.total)}</span></p>
        <p>{t('trade.courier')}: <span className="font-medium text-ink-900">{order.courier_name || '—'}</span></p>
        <p>{t('trade.trackingId')}: <span className="font-medium text-ink-900">{order.tracking_id || '—'}</span></p>
        <p>{t('trade.address')}: <span className="font-medium text-ink-900">
          {[order.ship_address, order.ship_area, order.ship_city, order.ship_district].filter(Boolean).join(', ')}
        </span></p>
      </div>
      <div>
        <p className="font-medium text-ink-900">{t('trade.earningStatus')}</p>
        {order.earning ? (
          <p className="text-sm text-ink-600">
            {money(order.earning.amount)} · {order.earning.status}
            {order.earning.eligible_at ? ` · ${t('trade.eligibleAt', { date: dateTime(order.earning.eligible_at) })}` : ''}
          </p>
        ) : (
          <p className="text-sm text-ink-500">{t('trade.noEarningYet')}</p>
        )}
      </div>
      <div>
        <p className="font-medium text-ink-900">{t('trade.statusHistory')}</p>
        <ol className="mt-2 space-y-2 border-l-2 border-ink-100 pl-4">
          {(order.status_history ?? []).map((h, i) => (
            <li key={`${h.to_status}-${h.created_at}-${i}`} className="relative text-sm">
              <span className="absolute -left-[21px] top-1.5 h-2.5 w-2.5 rounded-full bg-brand-500" />
              <span className="font-medium capitalize text-ink-900">{String(h.to_status).replaceAll('_', ' ')}</span>
              <span className="text-ink-500"> · {dateTime(h.created_at)}</span>
              {h.note && <p className="text-ink-600">{h.note}</p>}
            </li>
          ))}
          {(order.status_history ?? []).length === 0 && <p className="text-sm text-ink-500">{t('trade.noData')}</p>}
        </ol>
      </div>
    </div>
  )
}

export function MyOrders({ types, detail = false }) {
  const { t } = useTranslation()
  const toast = useToast()
  const { data, reload } = useApi('/shop/trade/orders')
  const [openId, setOpenId] = useState(null)
  async function cancel(id) {
    try {
      await api.post(`/shop/trade/orders/${id}/cancel`)
      toast.success(t('trade.cancelled'))
      reload()
    } catch (err) {
      toast.error(err instanceof ApiError ? err.message : t('trade.failed'))
    }
  }
  const orders = (data?.data ?? []).filter((o) => !types || types.includes(o.order_type))
  return (
    <div className="space-y-3">
      {orders.map((o) => (
        <Card key={o.id} className="p-4 text-sm">
          <div className="flex flex-wrap justify-between gap-2">
            {detail ? (
              <button type="button" className="font-semibold text-brand-700 underline-offset-2 hover:underline"
                onClick={() => setOpenId(openId === o.id ? null : o.id)}>
                #{o.number} · {o.order_type}
              </button>
            ) : (
              <span className="font-semibold text-ink-900">#{o.number} · {o.order_type}</span>
            )}
            <span>{o.status} · {money(o.total)}</span>
          </div>
          <p className="mt-1 text-ink-600">{o.ship_name} · {o.ship_phone} · {o.ship_district}</p>
          {(o.courier_name || o.tracking_id) && (
            <p className="text-ink-600">
              {t('trade.courier')}: {o.courier_name || '—'}
              {o.tracking_id ? ` · ${t('trade.trackingId')}: ${o.tracking_id}` : ''}
            </p>
          )}
          {o.items.map((i) => (
            <p key={i.product_variation_id} className="text-ink-600">
              {i.product_name} × {i.quantity} @ {money(i.unit_price)}
            </p>
          ))}
          {['pending', 'on_hold', 'confirmed'].includes(o.status) && (
            <button type="button" className="mt-2 font-medium text-red-600" onClick={() => cancel(o.id)}>
              {t('trade.cancelOrder')}
            </button>
          )}
          {detail && openId === o.id && <OrderDetail orderId={o.id} />}
        </Card>
      ))}
      {orders.length === 0 && <p className="text-ink-500">{t('trade.noOrders')}</p>}
    </div>
  )
}

export function Wallet({ settings = null, view = 'all' }) {
  const { t } = useTranslation()
  const toast = useToast()
  const earnings = useApi('/shop/trade/earnings')
  const withdrawals = useApi('/shop/trade/withdrawals')
  const [form, setForm] = useState({ amount: '', method: 'bkash', account_number: '', account_name: '', bank_name: '' })
  const wallet = earnings.data?.wallet
  const minWithdrawal = Number(settings?.min_withdrawal ?? 500)
  const releaseDays = settings?.earning_release_days ?? 7
  const showBalances = view !== 'earnings'
  const showWithdraw = view === 'all' || view === 'wallet' || view === 'withdraw'
  const showEarnings = view === 'all' || view === 'earnings'
  const showTransactions = view === 'all' || view === 'wallet'

  async function withdraw(e) {
    e.preventDefault()
    try {
      await api.post('/shop/trade/withdrawals', { ...form, amount: Number(form.amount) })
      toast.success(t('trade.withdrawalRequested'))
      earnings.reload(); withdrawals.reload()
    } catch (err) {
      toast.error(err instanceof ApiError ? err.message : t('trade.failed'))
    }
  }

  return (
    <div className="space-y-5">
      {showBalances && (
        <div className="grid gap-3 sm:grid-cols-3">
          {[[t('trade.availableBalance'), wallet?.available], [t('trade.pendingEarning'), wallet?.pending_earning],
            [t('trade.reserved'), wallet?.reserved]].map(([label, value]) => (
            <Card key={label} className="p-4">
              <p className="text-xs uppercase tracking-wide text-ink-500">{label}</p>
              <p className="mt-1 text-xl font-bold text-ink-900">{money(value ?? 0)}</p>
            </Card>
          ))}
        </div>
      )}

      {showWithdraw && (
        <Card className="p-4">
          <h3 className="font-semibold text-ink-900">{t('trade.withdraw')}</h3>
          <p className="text-xs text-ink-500">
            {t('trade.minWithdrawalDyn', { min: money(minWithdrawal), days: releaseDays })}
          </p>
          <form onSubmit={withdraw} className="mt-3 grid gap-2 sm:grid-cols-4">
            <input className={inputCls} type="number" min={minWithdrawal} placeholder={t('trade.amount')} required
              aria-label={t('trade.amount')} value={form.amount}
              onChange={(e) => setForm({ ...form, amount: e.target.value })} />
            <select className={inputCls} value={form.method} aria-label={t('trade.paymentMethod')}
              onChange={(e) => setForm({ ...form, method: e.target.value })}>
              <option value="bkash">bKash</option><option value="nagad">Nagad</option><option value="bank">Bank</option>
            </select>
            <input className={inputCls} placeholder={t('trade.accountNumber')} required value={form.account_number}
              onChange={(e) => setForm({ ...form, account_number: e.target.value })} />
            <Button type="submit">{t('trade.requestWithdrawal')}</Button>
            <input className={inputCls} placeholder={t('trade.accountName')} value={form.account_name}
              onChange={(e) => setForm({ ...form, account_name: e.target.value })} />
            {form.method === 'bank' && (
              <input className={inputCls} placeholder={t('trade.bankName')} value={form.bank_name}
                onChange={(e) => setForm({ ...form, bank_name: e.target.value })} />
            )}
          </form>
          <h4 className="mt-4 text-sm font-semibold text-ink-900">{t('trade.withdrawalHistory')}</h4>
          <div className="mt-2 space-y-1 text-sm text-ink-600">
            {(withdrawals.data?.data ?? []).map((w) => (
              <p key={w.id}>{money(w.amount)} · {w.method} · {w.account_number} · {w.status}
                {w.transaction_reference ? ` · ${w.transaction_reference}` : ''}
                {w.rejection_reason ? ` · ${w.rejection_reason}` : ''}</p>
            ))}
            {(withdrawals.data?.data ?? []).length === 0 && <p>{t('trade.noData')}</p>}
          </div>
        </Card>
      )}

      {showTransactions && (
        <Card className="p-4">
          <h3 className="font-semibold text-ink-900">{t('trade.transactions')}</h3>
          <div className="mt-2 space-y-1 text-sm text-ink-600">
            {(earnings.data?.transactions ?? []).map((tx) => (
              <p key={tx.id}>
                {dateTime(tx.created_at)} · {String(tx.type).replaceAll('_', ' ')} · {money(tx.amount)}
                {tx.note ? ` · ${tx.note}` : ''}
              </p>
            ))}
            {(earnings.data?.transactions ?? []).length === 0 && <p>{t('trade.noTransactions')}</p>}
          </div>
        </Card>
      )}

      {showEarnings && (
        <Card className="p-4">
          <h3 className="font-semibold text-ink-900">{t('trade.earnings')}</h3>
          <p className="text-xs text-ink-500">
            {t('trade.minWithdrawalDyn', { min: money(minWithdrawal), days: releaseDays })}
          </p>
          <div className="mt-2 space-y-1 text-sm text-ink-600">
            {(earnings.data?.data ?? []).map((e) => (
              <p key={e.id}>#{e.order_number} · {money(e.amount)} · {e.status}
                {e.status === 'pending' && e.eligible_at
                  ? ` · ${t('trade.eligibleAt', { date: dateTime(e.eligible_at) })}` : ''}</p>
            ))}
            {(earnings.data?.data ?? []).length === 0 && <p>{t('trade.noEarnings')}</p>}
          </div>
        </Card>
      )}
    </div>
  )
}


export function TradeProfile({ type }) {
  const { t } = useTranslation()
  const toast = useToast()
  const profile = useApi(`/shop/trade/${type}/profile`)
  const [form, setForm] = useState(null)
  const [busy, setBusy] = useState(false)
  const data = profile.data?.data

  useEffect(() => {
    if (data && form === null) {
      setForm({
        name: data.name ?? '', phone: data.phone ?? '',
        business_name: data.business_name ?? '', business_type: data.business_type ?? '',
        district: data.district ?? '', thana: data.thana ?? '', address: data.address ?? '',
        facebook_url: data.facebook_url ?? '', nid: data.nid ?? '',
        trade_license: data.trade_license ?? '',
        payment_method: data.payment_method ?? 'bkash', payment_account: data.payment_account ?? '',
      })
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [data])

  if (profile.loading && !data) return <p className="py-8 text-ink-600">{t('trade.loading')}</p>
  if (!data || !form) return <p className="py-8 text-ink-600">{t('trade.notApproved')}</p>

  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })
  const date = (v) => (v ? new Date(v).toLocaleDateString() : '—')

  async function save(e) {
    e.preventDefault()
    setBusy(true)
    try {
      await api.put(`/shop/trade/${type}/profile`, form)
      toast.success(t('trade.profileSaved'))
      profile.reload()
    } catch (err) {
      toast.error(err instanceof ApiError ? err.message : t('trade.failed'))
    } finally {
      setBusy(false)
    }
  }

  const fields = [
    ['name', t('trade.name'), true], ['phone', t('trade.mobile'), true],
    ['business_name', t('trade.businessName'), false],
    ['business_type', t('trade.businessType'), false],
    ['district', t('trade.district'), true], ['thana', t('trade.thana'), false],
    ['address', t('trade.address'), true],
    ['facebook_url', t('trade.facebookUrl'), false],
    ...(type === 'reseller'
      ? [['nid', t('trade.nidOptional'), false], ['payment_account', t('trade.paymentAccount'), false]]
      : [['trade_license', t('trade.tradeLicense'), false]]),
  ]

  return (
    <div className="space-y-5">
      <Card className="p-5">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h2 className="text-lg font-bold text-ink-900">{data.name}</h2>
            <p className="text-sm text-ink-600">{data.phone}{data.email ? ` · ${data.email}` : ''}</p>
            {data.business_name && <p className="text-sm text-ink-600">{data.business_name}</p>}
            <p className="text-sm text-ink-600">
              {[data.address, data.thana, data.district].filter(Boolean).join(', ')}
            </p>
          </div>
          <span className="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800">
            {data.status === 'approved' ? t('trade.statusApproved') : data.status}
          </span>
        </div>
        <div className="mt-4 grid gap-2 text-sm text-ink-600 sm:grid-cols-3">
          <p>{t('trade.memberSince')}: <span className="font-medium text-ink-900">{date(data.member_since)}</span></p>
          <p>{t('trade.approvedOn')}: <span className="font-medium text-ink-900">{date(data.approved_at)}</span></p>
          {type === 'reseller' && (
            <p>{t('trade.payoutAccount')}: <span className="font-medium text-ink-900">
              {data.payment_method ?? '—'}{data.payment_account ? ` · ${data.payment_account}` : ''}
            </span></p>
          )}
        </div>
        {type === 'reseller' && data.wallet && (
          <div className="mt-4 grid gap-3 sm:grid-cols-3">
            {[[t('trade.availableBalance'), data.wallet.available],
              [t('trade.pendingEarning'), data.wallet.pending_earning],
              [t('trade.reserved'), data.wallet.reserved]].map(([label, value]) => (
              <div key={label} className="rounded-xl bg-ink-50 p-3">
                <p className="text-xs uppercase tracking-wide text-ink-500">{label}</p>
                <p className="mt-1 text-lg font-bold text-ink-900">{money(value ?? 0)}</p>
              </div>
            ))}
          </div>
        )}
      </Card>

      <Card className="p-5">
        <h3 className="font-semibold text-ink-900">{t('trade.editProfile')}</h3>
        <form onSubmit={save} className="mt-4 grid gap-4 sm:grid-cols-2">
          <Field label={t('trade.emailReadonly')}>
            {({ id }) => <input id={id} className={`${inputCls} bg-ink-50`} value={data.email ?? ''} disabled />}
          </Field>
          {fields.map(([key, label, required]) => (
            <Field key={key} label={label} required={required}>
              {({ id }) => (
                <input id={id} className={inputCls} value={form[key]} onChange={set(key)} required={required} />
              )}
            </Field>
          ))}
          {type === 'reseller' && (
            <Field label={t('trade.paymentMethod')}>
              {({ id }) => (
                <select id={id} className={inputCls} value={form.payment_method} onChange={set('payment_method')}>
                  <option value="bkash">bKash</option>
                  <option value="nagad">Nagad</option>
                  <option value="bank">Bank</option>
                </select>
              )}
            </Field>
          )}
          <div className="sm:col-span-2">
            <Button type="submit" disabled={busy}>{t('trade.saveProfile')}</Button>
          </div>
        </form>
      </Card>
    </div>
  )
}

/*
 * Two separate panels, not one dashboard with a type switch: the wholesale
 * panel is a shopkeeper's bulk-buying desk, the reseller panel is an online
 * seller's earning desk. Each checks only its own channel approval and
 * shows only its own catalog, orders and tools.
 */

export function PanelGate({ type, children }) {
  const { t } = useTranslation()
  const me = useApi('/shop/trade/me')
  if (me.loading && !me.data) return <p className="py-8 text-ink-600">{t('trade.loading')}</p>

  const role = type === 'wholesale' ? 'wholesale_customer' : 'reseller'
  const approved = (me.data?.data?.roles ?? []).includes(role)
  if (approved) return typeof children === 'function' ? children(me.data?.data) : children

  const application = (me.data?.data?.applications ?? []).find((a) => a.type === type)
  const registerPath = type === 'wholesale' ? '/wholesale/register' : '/reseller/register'
  let message = t(type === 'wholesale' ? 'trade.wholesaleNotApplied' : 'trade.resellerNotApplied')
  if (application?.status === 'pending') {
    message = t(type === 'wholesale' ? 'trade.wholesalePending' : 'trade.resellerPending')
  } else if (application?.status === 'rejected') {
    message = `${t('trade.applicationRejected')}${application.rejection_reason ? ` ${application.rejection_reason}` : ''}`
  } else if (application?.status === 'suspended') {
    message = t('trade.accountSuspended')
  }

  return (
    <Card className="p-6">
      <p className="font-medium text-ink-900">{message}</p>
      {application?.status !== 'pending' && application?.status !== 'suspended' && (
        <Link to={registerPath}
          className="mt-4 inline-block rounded-lg bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white">
          {t('trade.applyNow')}
        </Link>
      )}
    </Card>
  )
}

function PanelTabs({ tabs, tab, setTab, accent }) {
  return (
    <div className="mt-5 flex flex-wrap gap-2">
      {tabs.map(([value, label]) => (
        <button key={value} type="button" onClick={() => setTab(value)}
          style={tab === value ? { backgroundColor: accent } : undefined}
          className={`rounded-lg px-4 py-2 text-sm font-semibold ${tab === value ? 'text-white' : 'border border-ink-200 text-ink-700'}`}>
          {label}
        </button>
      ))}
    </div>
  )
}

export function WholesalePanelPage() {
  const { t } = useTranslation()
  const [tab, setTab] = useState('catalog')
  return (
    <div className="mx-auto max-w-6xl px-4 py-8">
      <div className="rounded-2xl p-6 text-white" style={{ background: 'linear-gradient(120deg,#0a1f44,#123a7d)' }}>
        <p className="text-xs font-semibold uppercase tracking-widest text-white/70">{t('trade.wholesale')}</p>
        <h1 className="mt-1 text-2xl font-bold">{t('trade.wholesalePanel')}</h1>
        <p className="mt-1 text-sm text-white/85">{t('trade.wholesalePanelSub')}</p>
        <p className="mt-3 inline-block rounded-lg bg-white/10 px-3 py-1.5 text-xs font-medium">{t('trade.tierInfo')}</p>
      </div>
      <PanelGate type="wholesale">
        <PanelTabs accent="#0a1f44" tab={tab} setTab={setTab} tabs={[
          ['catalog', t('trade.wholesaleCatalog')],
          ['orders', t('trade.myWholesaleOrders')],
          ['profile', t('trade.profile')],
        ]} />
        <div className="mt-6">
          {tab === 'catalog' && <CatalogOrder type="wholesale" />}
          {tab === 'orders' && <MyOrders types={['wholesale']} />}
          {tab === 'profile' && <TradeProfile type="wholesale" />}
        </div>
      </PanelGate>
    </div>
  )
}
