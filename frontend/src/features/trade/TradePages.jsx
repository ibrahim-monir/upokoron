import { useCallback, useEffect, useMemo, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { api, ApiError } from '../../lib/api'
import { money } from '../../lib/format'
import { useTranslation } from '../../lib/i18n'
import { useAuthStore } from '../../stores/authStore'
import { Button, Card, Field, useToast } from '../../components/ui'

/*
 * Wholesale + reseller storefront (Phase 1). Landing pages are public;
 * prices only ever render from the approved-channel catalog endpoint, so a
 * pending or retail visitor never sees a trade price in this UI.
 */

const inputCls =
  'w-full rounded-lg border border-ink-200 bg-white px-3 py-2 text-sm text-ink-900 outline-none focus:border-brand-500'

function useApi(path, deps = []) {
  const [state, setState] = useState({ loading: true, data: null, error: null })
  const load = useCallback(() => {
    let alive = true
    setState((s) => ({ ...s, loading: true }))
    api
      .get(path)
      .then((r) => alive && setState({ loading: false, data: r.data, error: null }))
      .catch((e) => alive && setState({ loading: false, data: null, error: e }))
    return () => {
      alive = false
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps)
  useEffect(load, [load])
  return { ...state, reload: load }
}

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
    payment_method: 'bkash', payment_account: '', trade_license: '', nid: '', facebook_url: '',
    terms: false,
  })
  const [busy, setBusy] = useState(false)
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

function CatalogOrder({ type }) {
  const { t } = useTranslation()
  const toast = useToast()
  const [search, setSearch] = useState('')
  const { data, loading, error } = useApi(`/shop/trade/${type}/catalog?search=${encodeURIComponent(search)}`, [search])
  const [cart, setCart] = useState({}) // variationId -> {qty, selling, variation, product}
  const [ship, setShip] = useState({ ship_name: '', ship_phone: '', ship_address: '', ship_city: '', ship_district: '' })
  const [mode, setMode] = useState(type === 'reseller' ? 'reseller_dropship' : 'wholesale')
  const [paymentMode, setPaymentMode] = useState('cod')
  const [busy, setBusy] = useState(false)

  const lines = Object.values(cart)
  const subtotal = useMemo(
    () => lines.reduce((sum, l) => sum + Number(l.variation.trade_price) * l.qty, 0),
    [lines],
  )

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

  async function placeOrder() {
    setBusy(true)
    try {
      const r = await api.post('/shop/trade/orders', {
        order_type: mode,
        payment_mode: paymentMode,
        idempotency_key: `web-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
        items: lines.map((l) => ({
          product_variation_id: l.variation.id,
          quantity: Number(l.qty),
          ...(mode === 'reseller_dropship' ? { selling_price: Number(l.selling) } : {}),
        })),
        ...ship,
      })
      toast.success(`${t('trade.orderPlaced')} ${r.data.data.number}`)
      setCart({})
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
        </div>
      </div>

      <Card className="h-fit p-4">
        <h2 className="font-semibold text-ink-900">{t('trade.yourOrder')}</h2>
        {type === 'reseller' && (
          <div className="mt-3 flex gap-2 text-sm">
            {[['reseller_dropship', t('trade.dropship')], ['reseller_stock', t('trade.stockPurchase')]].map(([value, label]) => (
              <button key={value} type="button" onClick={() => setMode(value)}
                className={`rounded-lg px-3 py-1.5 font-medium ${mode === value ? 'bg-brand-600 text-white' : 'border border-ink-200 text-ink-700'}`}>
                {label}
              </button>
            ))}
          </div>
        )}
        <div className="mt-3 space-y-3">
          {lines.map((l) => (
            <div key={l.variation.id} className="text-sm">
              <p className="font-medium text-ink-900">{l.product.name}</p>
              <div className="mt-1 flex items-center gap-2">
                <input type="number" min="1" className={`${inputCls} w-20`} value={l.qty}
                  onChange={(e) => setCart({ ...cart, [l.variation.id]: { ...l, qty: e.target.value } })} />
                <span className="text-ink-600">× {money(l.variation.trade_price)}</span>
                {mode === 'reseller_dropship' && (
                  <input type="number" className={`${inputCls} w-28`} value={l.selling}
                    title={`${money(l.variation.min_selling_price)} – ${money(l.variation.max_selling_price)}`}
                    onChange={(e) => setCart({ ...cart, [l.variation.id]: { ...l, selling: e.target.value } })} />
                )}
                <button type="button" className="text-red-600"
                  onClick={() => { const c = { ...cart }; delete c[l.variation.id]; setCart(c) }}>×</button>
              </div>
              {mode === 'reseller_dropship' && (
                <p className="mt-1 text-xs text-ink-500">
                  {t('trade.profit')}: {money((Number(l.selling) - Number(l.variation.trade_price)) * Number(l.qty || 0))}
                </p>
              )}
            </div>
          ))}
          {lines.length === 0 && <p className="text-sm text-ink-500">{t('trade.emptyCart')}</p>}
        </div>
        <p className="mt-3 text-sm font-semibold text-ink-900">{t('trade.subtotal')}: {money(subtotal)}</p>
        {type === 'wholesale' && <p className="text-xs text-ink-500">{t('trade.wholesaleMin')}</p>}

        <div className="mt-4 grid gap-2">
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
          <Button type="button" disabled={busy || lines.length === 0} onClick={placeOrder}>
            {t('trade.placeOrder')}
          </Button>
        </div>
      </Card>
    </div>
  )
}

function MyOrders({ types }) {
  const { t } = useTranslation()
  const toast = useToast()
  const { data, reload } = useApi('/shop/trade/orders')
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
            <span className="font-semibold text-ink-900">#{o.number} · {o.order_type}</span>
            <span>{o.status} · {money(o.total)}</span>
          </div>
          <p className="mt-1 text-ink-600">{o.ship_name} · {o.ship_phone} · {o.ship_district}</p>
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
        </Card>
      ))}
      {orders.length === 0 && <p className="text-ink-500">{t('trade.noOrders')}</p>}
    </div>
  )
}

function Wallet() {
  const { t } = useTranslation()
  const toast = useToast()
  const earnings = useApi('/shop/trade/earnings')
  const withdrawals = useApi('/shop/trade/withdrawals')
  const [form, setForm] = useState({ amount: '', method: 'bkash', account_number: '', account_name: '', bank_name: '' })
  const wallet = earnings.data?.wallet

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
      <div className="grid gap-3 sm:grid-cols-3">
        {[[t('trade.availableBalance'), wallet?.available], [t('trade.pendingEarning'), wallet?.pending_earning],
          [t('trade.reserved'), wallet?.reserved]].map(([label, value]) => (
          <Card key={label} className="p-4">
            <p className="text-xs uppercase tracking-wide text-ink-500">{label}</p>
            <p className="mt-1 text-xl font-bold text-ink-900">{money(value ?? 0)}</p>
          </Card>
        ))}
      </div>

      <Card className="p-4">
        <h3 className="font-semibold text-ink-900">{t('trade.withdraw')}</h3>
        <p className="text-xs text-ink-500">{t('trade.minWithdrawal')}</p>
        <form onSubmit={withdraw} className="mt-3 grid gap-2 sm:grid-cols-4">
          <input className={inputCls} type="number" min="500" placeholder="৳" required value={form.amount}
            onChange={(e) => setForm({ ...form, amount: e.target.value })} />
          <select className={inputCls} value={form.method} onChange={(e) => setForm({ ...form, method: e.target.value })}>
            <option value="bkash">bKash</option><option value="nagad">Nagad</option><option value="bank">Bank</option>
          </select>
          <input className={inputCls} placeholder={t('trade.accountNumber')} required value={form.account_number}
            onChange={(e) => setForm({ ...form, account_number: e.target.value })} />
          <Button type="submit">{t('trade.requestWithdrawal')}</Button>
        </form>
        <div className="mt-3 space-y-1 text-sm text-ink-600">
          {(withdrawals.data?.data ?? []).map((w) => (
            <p key={w.id}>{money(w.amount)} · {w.method} · {w.account_number} · {w.status}
              {w.transaction_reference ? ` · ${w.transaction_reference}` : ''}</p>
          ))}
        </div>
      </Card>

      <Card className="p-4">
        <h3 className="font-semibold text-ink-900">{t('trade.earnings')}</h3>
        <div className="mt-2 space-y-1 text-sm text-ink-600">
          {(earnings.data?.data ?? []).map((e) => (
            <p key={e.id}>#{e.order_number} · {money(e.amount)} · {e.status}</p>
          ))}
          {(earnings.data?.data ?? []).length === 0 && <p>{t('trade.noEarnings')}</p>}
        </div>
      </Card>
    </div>
  )
}


function TradeProfile({ type }) {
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

function PanelGate({ type, children }) {
  const { t } = useTranslation()
  const me = useApi('/shop/trade/me')
  if (me.loading && !me.data) return <p className="py-8 text-ink-600">{t('trade.loading')}</p>

  const role = type === 'wholesale' ? 'wholesale_customer' : 'reseller'
  const approved = (me.data?.data?.roles ?? []).includes(role)
  if (approved) return children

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

export function ResellerPanelPage() {
  const { t } = useTranslation()
  const [tab, setTab] = useState('catalog')
  return (
    <div className="mx-auto max-w-6xl px-4 py-8">
      <div className="rounded-2xl p-6 text-white" style={{ background: 'linear-gradient(120deg,#7a1f12,#c2410c)' }}>
        <p className="text-xs font-semibold uppercase tracking-widest text-white/70">{t('trade.reseller')}</p>
        <h1 className="mt-1 text-2xl font-bold">{t('trade.resellerPanel')}</h1>
        <p className="mt-1 text-sm text-white/85">{t('trade.resellerPanelSub')}</p>
        <p className="mt-3 inline-block rounded-lg bg-white/10 px-3 py-1.5 text-xs font-medium">{t('trade.profitInfo')}</p>
      </div>
      <PanelGate type="reseller">
        <PanelTabs accent="#c2410c" tab={tab} setTab={setTab} tabs={[
          ['catalog', t('trade.resellerCatalog')],
          ['orders', t('trade.myResellerOrders')],
          ['wallet', t('trade.wallet')],
          ['profile', t('trade.profile')],
        ]} />
        <div className="mt-6">
          {tab === 'catalog' && <CatalogOrder type="reseller" />}
          {tab === 'orders' && <MyOrders types={['reseller_stock', 'reseller_dropship']} />}
          {tab === 'wallet' && <Wallet />}
          {tab === 'profile' && <TradeProfile type="reseller" />}
        </div>
      </PanelGate>
    </div>
  )
}
