import { useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  Bell, Calculator, ClipboardList, FileChartColumn, LayoutDashboard,
  PackagePlus, Store, TrendingUp, Users, UserRound, Wallet as WalletIcon,
  HandCoins, LifeBuoy,
} from 'lucide-react'
import { api, ApiError } from '../../lib/api'
import { dateTime, money } from '../../lib/format'
import { useTranslation } from '../../lib/i18n'
import { Button, Card, Field, useToast } from '../../components/ui'
import {
  CatalogOrder, MyOrders, PanelGate, TradeProfile, Wallet,
} from './TradePages'
import { inputCls, useApi } from './tradeShared'

/*
 * Reseller panel (/reseller, /reseller/dashboard): an online seller's
 * earning desk with sidebar navigation (horizontal scroll bar on mobile).
 * Wholesale keeps its own separate panel in TradePages.jsx; the two never
 * share catalog, orders or tools. Settings flags come from trade/me (and
 * are refreshed by trade/dashboard) so model switches, minimum withdrawal
 * and earning release days are never hardcoded here.
 */

function DashboardHome({ go, onUnread }) {
  const { t } = useTranslation()
  const { data, loading, error } = useApi('/shop/trade/dashboard')
  const dash = data?.data

  useEffect(() => {
    if (dash?.unread_notifications !== undefined) onUnread(dash.unread_notifications)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [dash?.unread_notifications])

  if (loading && !dash) return <p className="py-8 text-ink-600">{t('trade.loading')}</p>
  if (error || !dash) return <p className="py-8 text-red-600">{t('trade.failed')}</p>

  const cards = [
    [t('trade.totalOrders'), dash.cards.total_orders, false],
    [t('trade.pendingOrders'), dash.cards.pending_orders, false],
    [t('trade.processingOrders'), dash.cards.processing_orders, false],
    [t('trade.deliveredOrders'), dash.cards.delivered_orders, false],
    [t('trade.totalSales'), dash.cards.total_sales, true],
    [t('trade.totalEarnings'), dash.cards.total_earnings, true],
    [t('trade.pendingEarning'), dash.cards.pending_earnings, true],
    [t('trade.availableBalance'), dash.cards.available_balance, true],
    [t('trade.paidWithdrawals'), dash.cards.paid_withdrawals, true],
  ]

  return (
    <div className="space-y-5">
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-3">
        {cards.map(([label, value, isMoney]) => (
          <Card key={label} className="p-4">
            <p className="text-xs uppercase tracking-wide text-ink-500">{label}</p>
            <p className="mt-1 text-xl font-bold text-ink-900">{isMoney ? money(value ?? 0) : value ?? 0}</p>
          </Card>
        ))}
      </div>

      <Card className="p-4">
        <h2 className="font-semibold text-ink-900">{t('trade.quickActions')}</h2>
        <div className="mt-3 flex flex-wrap gap-2">
          <Button type="button" onClick={() => go('add-order')}>{t('trade.addOrder')}</Button>
          <Button type="button" onClick={() => go('calculator')}>{t('trade.priceCalculator')}</Button>
          <Button type="button" onClick={() => go('withdraw')}>{t('trade.withdraw')}</Button>
          <Button type="button" onClick={() => go('customers')}>{t('trade.myCustomers')}</Button>
        </div>
      </Card>

      <div className="grid gap-5 lg:grid-cols-2">
        <Card className="p-4">
          <div className="flex items-center justify-between">
            <h2 className="font-semibold text-ink-900">{t('trade.recentOrders')}</h2>
            <button type="button" className="text-sm font-semibold text-brand-700" onClick={() => go('orders')}>
              {t('trade.viewAll')}
            </button>
          </div>
          <div className="mt-2 space-y-2 text-sm text-ink-600">
            {(dash.recent_orders ?? []).map((o) => (
              <p key={o.id} className="flex flex-wrap justify-between gap-2">
                <span><span className="font-medium text-ink-900">#{o.number}</span> · {o.ship_name} · {o.status}</span>
                <span>{money(o.total)}</span>
              </p>
            ))}
            {(dash.recent_orders ?? []).length === 0 && <p>{t('trade.noOrders')}</p>}
          </div>
        </Card>

        <Card className="p-4">
          <div className="flex items-center justify-between">
            <h2 className="font-semibold text-ink-900">{t('trade.recentEarnings')}</h2>
            <button type="button" className="text-sm font-semibold text-brand-700" onClick={() => go('earnings')}>
              {t('trade.viewAll')}
            </button>
          </div>
          <div className="mt-2 space-y-2 text-sm text-ink-600">
            {(dash.recent_earnings ?? []).map((e) => (
              <p key={e.id} className="flex flex-wrap justify-between gap-2">
                <span>#{e.order_number} · {e.status}</span>
                <span className="font-medium text-ink-900">{money(e.amount)}</span>
              </p>
            ))}
            {(dash.recent_earnings ?? []).length === 0 && <p>{t('trade.noEarnings')}</p>}
          </div>
        </Card>
      </div>

      <Card className="p-4">
        <h2 className="font-semibold text-ink-900">{t('trade.popularProducts')}</h2>
        <div className="mt-2 space-y-2 text-sm text-ink-600">
          {(dash.popular_products ?? []).map((p) => (
            <p key={p.product_variation_id} className="flex flex-wrap justify-between gap-2">
              <span>
                <span className="font-medium text-ink-900">{p.product_name}</span>
                {p.sku ? ` · ${p.sku}` : ''}
                {' · '}{t('trade.soldQty', { qty: Number(p.quantity), orders: p.orders })}
              </span>
              <span>{money(p.sales)}</span>
            </p>
          ))}
          {(dash.popular_products ?? []).length === 0 && <p>{t('trade.noData')}</p>}
        </div>
      </Card>
    </div>
  )
}

function PriceCalculator() {
  const { t } = useTranslation()
  const [search, setSearch] = useState('')
  const { data } = useApi(
    `/shop/trade/reseller/catalog?search=${encodeURIComponent(search)}&per_page=60`,
    [search],
  )
  const options = useMemo(
    () => (data?.data ?? []).flatMap((product) => product.variations.map((v) => ({ product, variation: v }))),
    [data],
  )
  const [variationId, setVariationId] = useState('')
  const selected = options.find((o) => String(o.variation.id) === String(variationId)) ?? options[0]
  const [qty, setQty] = useState(1)
  const [selling, setSelling] = useState('')
  const [deliveryCharge, setDeliveryCharge] = useState('')
  const [bearer, setBearer] = useState('customer')

  // Default the selling price to the allowed minimum whenever the picked
  // product changes, so the estimate never starts out of bounds.
  const selectedId = selected?.variation.id
  useEffect(() => {
    if (selected) setSelling(String(selected.variation.min_selling_price ?? selected.variation.trade_price))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [selectedId])

  const v = selected?.variation
  const quantity = Math.max(0, Number(qty) || 0)
  const sellingPrice = Number(selling)
  const delivery = Number(deliveryCharge || 0)
  const baseCost = v ? Number(v.trade_price) * quantity : 0
  const sellingTotal = (Number.isNaN(sellingPrice) ? 0 : sellingPrice) * quantity
  const grossProfit = sellingTotal - baseCost
  // Same formula as the backend earning: (selling - base) x qty, minus the
  // delivery charge only when the reseller bears it; the customer payable
  // (COD total) includes delivery only when the customer bears it.
  const profit = grossProfit - (bearer === 'reseller' ? delivery : 0)
  const customerPayable = sellingTotal + (bearer === 'customer' ? delivery : 0)
  const outOfRange = v && (Number.isNaN(sellingPrice)
    || sellingPrice < Number(v.min_selling_price)
    || sellingPrice > Number(v.max_selling_price))

  return (
    <Card className="p-5">
      <h2 className="text-lg font-semibold text-ink-900">{t('trade.priceCalculator')}</h2>
      <div className="mt-4 grid gap-4 sm:grid-cols-2">
        <Field label={t('trade.searchProduct')}>
          {({ id }) => (
            <input id={id} className={inputCls} value={search} placeholder={t('trade.searchProduct')}
              onChange={(e) => setSearch(e.target.value)} />
          )}
        </Field>
        <Field label={t('trade.selectProduct')}>
          {({ id }) => (
            <select id={id} className={inputCls} value={selected?.variation.id ?? ''}
              onChange={(e) => setVariationId(e.target.value)}>
              {options.map(({ product, variation }) => (
                <option key={variation.id} value={variation.id}>
                  {product.name}{variation.name ? ` — ${variation.name}` : ''} · {money(variation.trade_price)}
                </option>
              ))}
            </select>
          )}
        </Field>
        <Field label={t('trade.quantity')}>
          {({ id }) => (
            <input id={id} className={inputCls} type="number" min="1" value={qty}
              onChange={(e) => setQty(e.target.value)} />
          )}
        </Field>
        <Field label={t('trade.sellingPrice')}>
          {({ id }) => (
            <input id={id} className={`${inputCls} ${outOfRange ? 'border-red-500' : ''}`} type="number" min="0"
              value={selling} onChange={(e) => setSelling(e.target.value)} />
          )}
        </Field>
        <Field label={t('trade.deliveryCharge')}>
          {({ id }) => (
            <input id={id} className={inputCls} type="number" min="0" value={deliveryCharge} placeholder="0"
              onChange={(e) => setDeliveryCharge(e.target.value)} />
          )}
        </Field>
        <div>
          <p className="text-sm font-medium text-ink-700">{t('trade.deliveryBearer')}</p>
          <div className="mt-2 grid gap-2 text-sm">
            {[['customer', t('trade.bearerCustomer')], ['reseller', t('trade.bearerReseller')]].map(([value, label]) => (
              <label key={value} className="flex items-center gap-2 text-ink-700">
                <input type="radio" name="calc-bearer" checked={bearer === value}
                  onChange={() => setBearer(value)} />
                {label}
              </label>
            ))}
          </div>
        </div>
      </div>

      {!v && <p className="mt-4 text-sm text-ink-500">{t('trade.noData')}</p>}
      {v && (
        <div className="mt-5 space-y-2 rounded-xl bg-ink-50 p-4 text-sm text-ink-700">
          <p className="flex justify-between">
            <span>{t('trade.resellerPrice')}</span><span>{money(v.trade_price)}</span>
          </p>
          <p className="flex justify-between">
            <span>{t('trade.retailPrice')}</span><span>{money(v.retail_price)}</span>
          </p>
          <p className={outOfRange ? 'text-red-600' : 'text-ink-500'}>
            {outOfRange
              ? t('trade.sellingOutOfRange', { min: money(v.min_selling_price), max: money(v.max_selling_price) })
              : t('trade.allowedRange', { min: money(v.min_selling_price), max: money(v.max_selling_price) })}
          </p>
          <p className="flex justify-between border-t border-ink-100 pt-2">
            <span>{t('trade.baseCost')}</span><span className="font-medium text-ink-900">{money(baseCost)}</span>
          </p>
          <p className="flex justify-between">
            <span>{t('trade.customerPayable')}</span>
            <span className="font-semibold text-ink-900">{money(customerPayable)}</span>
          </p>
          <p className="flex justify-between">
            <span>{t('trade.profit')}</span>
            <span className={`font-semibold ${profit < 0 ? 'text-red-600' : 'text-emerald-700'}`}>{money(profit)}</span>
          </p>
          {bearer === 'reseller' && grossProfit < delivery && (
            <p className="text-xs text-red-600">{t('trade.profitBelowDelivery')}</p>
          )}
          <p className="text-xs text-ink-500">{t('trade.estimateNote')}</p>
        </div>
      )}
    </Card>
  )
}

const emptyCustomer = { name: '', phone: '', district: '', thana: '', address: '', notes: '' }

function MyCustomers() {
  const { t } = useTranslation()
  const toast = useToast()
  const [search, setSearch] = useState('')
  const customers = useApi(`/shop/trade/customers?search=${encodeURIComponent(search)}&per_page=100`, [search])
  const [form, setForm] = useState(emptyCustomer)
  const [editingId, setEditingId] = useState(null)
  const [historyId, setHistoryId] = useState(null)
  const [busy, setBusy] = useState(false)

  async function save(e) {
    e.preventDefault()
    setBusy(true)
    try {
      if (editingId) await api.put(`/shop/trade/customers/${editingId}`, form)
      else await api.post('/shop/trade/customers', form)
      toast.success(t('trade.customerSaved'))
      setForm(emptyCustomer)
      setEditingId(null)
      customers.reload()
    } catch (err) {
      toast.error(err instanceof ApiError ? err.message : t('trade.failed'))
    } finally {
      setBusy(false)
    }
  }

  async function remove(customer) {
    if (!window.confirm(t('trade.deleteCustomerConfirm'))) return
    try {
      await api.delete(`/shop/trade/customers/${customer.id}`)
      toast.success(t('trade.customerDeleted'))
      customers.reload()
    } catch (err) {
      toast.error(err instanceof ApiError ? err.message : t('trade.failed'))
    }
  }

  const fields = [
    ['name', t('trade.customerName'), true], ['phone', t('trade.mobile'), true],
    ['district', t('trade.district'), false], ['thana', t('trade.thana'), false],
    ['address', t('trade.address'), false], ['notes', t('trade.notes'), false],
  ]

  return (
    <div className="space-y-5">
      <Card className="p-5">
        <h2 className="font-semibold text-ink-900">
          {editingId ? t('trade.editCustomer') : t('trade.addCustomer')}
        </h2>
        <form onSubmit={save} className="mt-4 grid gap-4 sm:grid-cols-2">
          {fields.map(([key, label, required]) => (
            <Field key={key} label={label} required={required}>
              {({ id }) => (
                <input id={id} className={inputCls} value={form[key]} required={required}
                  onChange={(e) => setForm({ ...form, [key]: e.target.value })} />
              )}
            </Field>
          ))}
          <div className="flex gap-2 sm:col-span-2">
            <Button type="submit" disabled={busy}>{t('trade.saveCustomer')}</Button>
            {editingId && (
              <Button type="button" onClick={() => { setEditingId(null); setForm(emptyCustomer) }}>
                {t('trade.cancel')}
              </Button>
            )}
          </div>
        </form>
      </Card>

      <input className={inputCls} placeholder={t('trade.searchCustomers')} value={search}
        onChange={(e) => setSearch(e.target.value)} />
      <div className="space-y-3">
        {(customers.data?.data ?? []).map((c) => (
          <Card key={c.id} className="p-4 text-sm">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div>
                <p className="font-semibold text-ink-900">{c.name} · {c.phone}</p>
                <p className="text-ink-600">
                  {[c.address, c.thana, c.district].filter(Boolean).join(', ') || '—'}
                  {' · '}{t('trade.ordersCount', { count: c.orders_count ?? 0 })}
                </p>
                {c.notes && <p className="text-ink-500">{c.notes}</p>}
              </div>
              <div className="flex flex-wrap gap-3 font-medium">
                <button type="button" className="text-brand-700"
                  onClick={() => setHistoryId(historyId === c.id ? null : c.id)}>
                  {t('trade.orderHistory')}
                </button>
                <button type="button" className="text-brand-700" onClick={() => {
                  setEditingId(c.id)
                  setForm({
                    name: c.name ?? '', phone: c.phone ?? '', district: c.district ?? '',
                    thana: c.thana ?? '', address: c.address ?? '', notes: c.notes ?? '',
                  })
                }}>
                  {t('trade.edit')}
                </button>
                <button type="button" className="text-red-600" onClick={() => remove(c)}>
                  {t('trade.delete')}
                </button>
              </div>
            </div>
            {historyId === c.id && <CustomerOrders customerId={c.id} />}
          </Card>
        ))}
        {(customers.data?.data ?? []).length === 0 && <p className="text-ink-500">{t('trade.noCustomers')}</p>}
      </div>
    </div>
  )
}

function CustomerOrders({ customerId }) {
  const { t } = useTranslation()
  const { data, loading } = useApi(`/shop/trade/customers/${customerId}/orders`, [customerId])
  if (loading && !data) return <p className="mt-3 text-ink-500">{t('trade.loading')}</p>
  return (
    <div className="mt-3 space-y-1 border-t border-ink-100 pt-3 text-ink-600">
      {(data?.data ?? []).map((o) => (
        <p key={o.id}>#{o.number} · {o.status} · {money(o.total)} · {dateTime(o.placed_at)}</p>
      ))}
      {(data?.data ?? []).length === 0 && <p>{t('trade.noOrders')}</p>}
    </div>
  )
}

function Reports() {
  const { t } = useTranslation()
  const [period, setPeriod] = useState('30d')
  const { data, loading, error } = useApi(`/shop/trade/report?period=${period}`, [period])
  const report = data?.data
  const rows = report ? [
    [t('trade.totalOrders'), report.orders.total, false],
    [t('trade.deliveredOrders'), report.orders.delivered, false],
    [t('trade.cancelledOrders'), report.orders.cancelled, false],
    [t('trade.returnedOrders'), report.orders.returned, false],
    [t('trade.grossSales'), report.sales.gross_total, true],
    [t('trade.baseSubtotal'), report.sales.base_subtotal, true],
    [t('trade.deliveryCharges'), report.sales.delivery_charges, true],
    [t('trade.earningsPending'), report.earnings.pending, true],
    [t('trade.earningsAvailable'), report.earnings.available, true],
    [t('trade.earningsReversed'), report.earnings.reversed, true],
    [t('trade.withdrawalsPaid'), report.withdrawals_paid, true],
    [t('trade.availableBalance'), report.wallet?.available, true],
    [t('trade.pendingEarning'), report.wallet?.pending_earning, true],
    [t('trade.reserved'), report.wallet?.reserved, true],
  ] : []

  return (
    <Card className="p-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="font-semibold text-ink-900">{t('trade.reports')}</h2>
        <div className="flex gap-2 text-sm">
          {[['7d', t('trade.period7d')], ['30d', t('trade.period30d')], ['all', t('trade.periodAll')]]
            .map(([value, label]) => (
              <button key={value} type="button" onClick={() => setPeriod(value)}
                className={`rounded-lg px-3 py-1.5 font-medium ${period === value ? 'bg-brand-600 text-white' : 'border border-ink-200 text-ink-700'}`}>
                {label}
              </button>
            ))}
        </div>
      </div>
      {loading && !report && <p className="mt-4 text-ink-600">{t('trade.loading')}</p>}
      {error && <p className="mt-4 text-red-600">{t('trade.failed')}</p>}
      {report && (
        <>
          <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            {rows.map(([label, value, isMoney]) => (
              <div key={label} className="rounded-xl bg-ink-50 p-3">
                <p className="text-xs uppercase tracking-wide text-ink-500">{label}</p>
                <p className="mt-1 text-lg font-bold text-ink-900">{isMoney ? money(value ?? 0) : value ?? 0}</p>
              </div>
            ))}
          </div>
          <p className="mt-4 text-sm text-ink-600">
            {t('trade.byOrderType')}:{' '}
            {Object.entries(report.orders.by_type ?? {})
              .map(([type, count]) => `${type.replaceAll('_', ' ')} ${count}`).join(' · ') || '—'}
          </p>
        </>
      )}
    </Card>
  )
}

function Notifications({ onUnread }) {
  const { t } = useTranslation()
  const toast = useToast()
  const [unreadOnly, setUnreadOnly] = useState(false)
  const list = useApi(
    `/shop/trade/notifications?per_page=50${unreadOnly ? '&unread_only=1' : ''}`,
    [unreadOnly],
  )
  const unread = list.data?.meta?.unread

  useEffect(() => {
    if (unread !== undefined) onUnread(unread)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [unread])

  async function markRead(id) {
    try {
      await api.post(`/shop/trade/notifications/${id}/read`)
      list.reload()
    } catch (err) {
      toast.error(err instanceof ApiError ? err.message : t('trade.failed'))
    }
  }

  async function markAllRead() {
    try {
      await api.post('/shop/trade/notifications/read-all')
      onUnread(0)
      list.reload()
    } catch (err) {
      toast.error(err instanceof ApiError ? err.message : t('trade.failed'))
    }
  }

  return (
    <Card className="p-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="font-semibold text-ink-900">
          {t('trade.notifications')}
          {unread ? <span className="ml-2 text-sm text-ink-500">{t('trade.unreadCount', { count: unread })}</span> : null}
        </h2>
        <div className="flex items-center gap-3 text-sm">
          <label className="flex items-center gap-2 text-ink-700">
            <input type="checkbox" checked={unreadOnly} onChange={(e) => setUnreadOnly(e.target.checked)} />
            {t('trade.unreadOnly')}
          </label>
          <Button type="button" onClick={markAllRead}>{t('trade.markAllRead')}</Button>
        </div>
      </div>
      <div className="mt-4 space-y-3">
        {(list.data?.data ?? []).map((n) => (
          <div key={n.id}
            className={`rounded-xl border p-3 text-sm ${n.read_at ? 'border-ink-100' : 'border-brand-200 bg-brand-50/50'}`}>
            <div className="flex flex-wrap items-start justify-between gap-2">
              <p className="font-medium text-ink-900">{n.title}</p>
              <span className="text-xs text-ink-500">{dateTime(n.created_at)}</span>
            </div>
            {n.body && <p className="mt-1 text-ink-600">{n.body}</p>}
            {!n.read_at && (
              <button type="button" className="mt-2 font-medium text-brand-700" onClick={() => markRead(n.id)}>
                {t('trade.markRead')}
              </button>
            )}
          </div>
        ))}
        {(list.data?.data ?? []).length === 0 && <p className="text-sm text-ink-500">{t('trade.noNotifications')}</p>}
      </div>
    </Card>
  )
}

function HelpSupport({ settings }) {
  const { t } = useTranslation()
  const faqs = [
    [t('trade.faqR1q'), t('trade.faqR1a')],
    [t('trade.faqR5q'), t('trade.faqR5a')],
    [t('trade.faqR4q'), t('trade.faqR4a')],
    [t('trade.faqR6q'), t('trade.faqR6a')],
    [t('trade.faqR2q'),
      t('trade.minWithdrawalDyn', {
        min: money(settings?.min_withdrawal ?? 500),
        days: settings?.earning_release_days ?? 7,
      })],
    [t('trade.faqR3q'), t('trade.faqR3a')],
  ]
  return (
    <div className="space-y-4">
      <h2 className="text-lg font-semibold text-ink-900">{t('trade.helpSupport')}</h2>
      {faqs.map(([q, a]) => (
        <Card key={q} className="p-4">
          <p className="font-medium text-ink-900">{q}</p>
          <p className="mt-1 text-sm text-ink-600">{a}</p>
        </Card>
      ))}
      <Card className="p-4">
        <p className="text-sm text-ink-600">{t('trade.helpContact')}</p>
        <div className="mt-3 flex flex-wrap gap-3">
          <Link to="/contact"
            className="rounded-lg bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white">
            {t('header.contact')}
          </Link>
          <Link to="/become-a-reseller"
            className="rounded-lg border border-ink-200 px-5 py-2.5 text-sm font-semibold text-ink-800">
            {t('trade.reseller')}
          </Link>
        </div>
      </Card>
    </div>
  )
}

export function ResellerPanelPage() {
  const { t } = useTranslation()
  const [tab, setTab] = useState('dashboard')
  const [unread, setUnread] = useState(null)

  const nav = [
    ['dashboard', t('trade.dashboard'), LayoutDashboard],
    ['catalog', t('trade.resellerCatalog'), Store],
    ['calculator', t('trade.priceCalculator'), Calculator],
    ['add-order', t('trade.addOrder'), PackagePlus],
    ['orders', t('trade.myResellerOrders'), ClipboardList],
    ['customers', t('trade.myCustomers'), Users],
    ['earnings', t('trade.earnings'), TrendingUp],
    ['wallet', t('trade.wallet'), WalletIcon],
    ['withdraw', t('trade.withdraw'), HandCoins],
    ['reports', t('trade.reports'), FileChartColumn],
    ['profile', t('trade.profile'), UserRound],
    ['help', t('trade.helpSupport'), LifeBuoy],
    ['notifications', t('trade.notifications'), Bell],
  ]

  return (
    <div className="mx-auto max-w-7xl px-4 py-8">
      <PanelGate type="reseller">
        {(me) => {
          const settings = me?.settings ?? null
          const unreadCount = unread ?? me?.unread_notifications ?? 0
          return (
            <>
              <div className="rounded-2xl p-6 text-white" style={{ background: 'linear-gradient(120deg,#7a1f12,#c2410c)' }}>
                <div className="flex flex-wrap items-start justify-between gap-3">
                  <div>
                    <p className="text-xs font-semibold uppercase tracking-widest text-white/70">{t('trade.reseller')}</p>
                    <h1 className="mt-1 text-2xl font-bold">{t('trade.resellerPanel')}</h1>
                    <p className="mt-1 text-sm text-white/85">{t('trade.resellerPanelSub')}</p>
                    <p className="mt-3 inline-block rounded-lg bg-white/10 px-3 py-1.5 text-xs font-medium">
                      {t('trade.profitInfoDyn', {
                        days: settings?.earning_release_days ?? 7,
                        min: money(settings?.min_withdrawal ?? 500),
                      })}
                    </p>
                  </div>
                  <button type="button" onClick={() => setTab('notifications')}
                    aria-label={t('trade.notifications')}
                    className="relative rounded-full bg-white/10 p-2.5 text-white hover:bg-white/20">
                    <Bell className="h-5 w-5" />
                    {unreadCount > 0 && (
                      <span className="absolute -right-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-white px-1 text-xs font-bold text-orange-700">
                        {unreadCount}
                      </span>
                    )}
                  </button>
                </div>
              </div>

              {settings?.reseller_enabled === false && (
                <p className="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                  {t('trade.resellerDisabled')}
                </p>
              )}

              <div className="mt-6 grid gap-6 lg:grid-cols-[240px_1fr]">
                <nav aria-label={t('trade.resellerPanel')}
                  className="-mx-4 overflow-x-auto px-4 lg:mx-0 lg:overflow-visible lg:px-0">
                  <div className="flex gap-2 lg:sticky lg:top-4 lg:flex-col">
                    {nav.map(([value, label, Icon]) => (
                      <button key={value} type="button" onClick={() => setTab(value)}
                        className={`flex shrink-0 items-center gap-2 whitespace-nowrap rounded-lg px-4 py-2.5 text-left text-sm font-semibold ${
                          tab === value ? 'text-white' : 'border border-ink-200 bg-white text-ink-700'
                        }`}
                        style={tab === value ? { backgroundColor: '#c2410c' } : undefined}>
                        <Icon className="h-4 w-4 shrink-0" />
                        {label}
                        {value === 'notifications' && unreadCount > 0 && (
                          <span className={`ml-auto rounded-full px-2 py-0.5 text-xs font-bold ${
                            tab === value ? 'bg-white text-orange-700' : 'bg-orange-100 text-orange-700'
                          }`}>
                            {unreadCount}
                          </span>
                        )}
                      </button>
                    ))}
                  </div>
                </nav>

                <div className="min-w-0">
                  {tab === 'dashboard' && <DashboardHome go={setTab} onUnread={setUnread} />}
                  {tab === 'catalog' && <CatalogOrder key="catalog" type="reseller" settings={settings} />}
                  {tab === 'calculator' && <PriceCalculator />}
                  {tab === 'add-order' && (
                    <CatalogOrder key="add-order" type="reseller" settings={settings}
                      initialMode={settings?.dropship_model_enabled === false ? 'reseller_stock' : 'reseller_dropship'}
                      onPlaced={() => setTab('orders')} />
                  )}
                  {tab === 'orders' && <MyOrders types={['reseller_stock', 'reseller_dropship']} detail />}
                  {tab === 'customers' && <MyCustomers />}
                  {tab === 'earnings' && <Wallet settings={settings} view="earnings" />}
                  {tab === 'wallet' && <Wallet settings={settings} view="wallet" />}
                  {tab === 'withdraw' && <Wallet settings={settings} view="withdraw" />}
                  {tab === 'reports' && <Reports />}
                  {tab === 'profile' && <TradeProfile type="reseller" />}
                  {tab === 'help' && <HelpSupport settings={settings} />}
                  {tab === 'notifications' && <Notifications onUnread={setUnread} />}
                </div>
              </div>
            </>
          )
        }}
      </PanelGate>
    </div>
  )
}
