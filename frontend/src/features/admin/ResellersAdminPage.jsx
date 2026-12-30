import { useEffect, useState } from 'react'
import { api, ApiError } from '../../lib/api'
import { dateTime, money } from '../../lib/format'
import { Button, Card, CardHeader, useToast } from '../../components/ui'
import {
  ApplicationsCard, MembersCard, PanelHeader, PanelTabs, ReportCard,
  inputCls, useAct, useLoad,
} from './TradeAdminShared'

/*
 * Reseller back office (/admin/resellers): reseller applications and
 * members (with member detail, courier tracking and manual wallet
 * adjustment), wallet withdrawals, reseller settings, the bulk reseller
 * price tool, admin notifications and the reseller report. Wholesale data
 * lives in its own panel (/admin/wholesale).
 */

function WithdrawalsCard() {
  const act = useAct()
  const withdrawals = useLoad('/admin/trade/withdrawals')
  const report = useLoad('/admin/trade/report')

  function review(w, action) {
    const reason = action === 'reject' ? window.prompt('Rejection reason (required)') : null
    if (action === 'reject' && !reason) return
    const transaction_reference = action === 'paid' ? window.prompt('Transaction reference') : null
    act(() => api.post(`/admin/trade/withdrawals/${w.id}/review`, { action, reason, transaction_reference }),
      [withdrawals, report])
  }

  return (
    <Card>
      <CardHeader title="Withdrawal requests" />
      <div className="space-y-3 p-4">
        {(withdrawals.data?.data ?? []).map((w) => (
          <div key={w.id} className="flex flex-wrap items-center justify-between gap-3 border-b border-ink-100 pb-3 text-sm">
            <p className="text-ink-700">
              <span className="font-semibold text-ink-900">{w.user?.name}</span> · {money(w.amount)} · {w.method}
              {' · '}{w.account_number} · {w.status}
              {w.transaction_reference ? ` · ${w.transaction_reference}` : ''}
            </p>
            <div className="flex gap-2">
              {w.status === 'pending' && <Button type="button" onClick={() => review(w, 'approve')}>Approve</Button>}
              {w.status === 'approved' && <Button type="button" onClick={() => review(w, 'paid')}>Mark paid</Button>}
              {['pending', 'approved'].includes(w.status) && (
                <Button type="button" onClick={() => review(w, 'reject')}>Reject</Button>
              )}
            </div>
          </div>
        ))}
        {(withdrawals.data?.data ?? []).length === 0 && <p className="text-sm text-ink-500">No withdrawal requests.</p>}
      </div>
    </Card>
  )
}

function SettingsCard() {
  const act = useAct()
  const settings = useLoad('/admin/trade/settings')
  const [form, setForm] = useState(null)

  useEffect(() => {
    if (settings.data?.data) {
      setForm({
        reseller_enabled: Boolean(settings.data.data.reseller_enabled),
        stock_model_enabled: Boolean(settings.data.data.stock_model_enabled),
        dropship_model_enabled: Boolean(settings.data.data.dropship_model_enabled),
        min_withdrawal: settings.data.data.min_withdrawal ?? '',
        earning_release_days: settings.data.data.earning_release_days ?? '',
        reseller_registration_open: Boolean(settings.data.data.reseller_registration_open),
      })
    }
  }, [settings.data])

  if (!form) return <p className="text-sm text-ink-500">Loading…</p>

  const toggles = [
    ['reseller_enabled', 'Reseller system enabled', 'Off pauses the whole reseller catalog and ordering.'],
    ['stock_model_enabled', 'Stock model enabled', 'Resellers can buy stock at reseller price.'],
    ['dropship_model_enabled', 'Dropship (customer order) model enabled', 'Resellers can order for their customers and earn the difference.'],
    ['reseller_registration_open', 'Public reseller registration open', 'Off = invitation only (invite code required). Phone verification is manual by call/WhatsApp until OTP is integrated.'],
  ]

  return (
    <Card>
      <CardHeader title="Reseller settings"
        description="Owner switches for the reseller system. The panel reads these live — no hardcoded minimum or release days." />
      <form
        className="space-y-4 p-4"
        onSubmit={(e) => {
          e.preventDefault()
          act(() => api.put('/admin/trade/settings', {
            ...form,
            min_withdrawal: Number(form.min_withdrawal),
            earning_release_days: Number(form.earning_release_days),
          }), [settings])
        }}
      >
        {toggles.map(([key, label, hint]) => (
          <label key={key} className="flex cursor-pointer items-start gap-3 rounded-xl border border-ink-200 px-4 py-3">
            <input type="checkbox" className="mt-0.5 h-4 w-4 rounded border-ink-300"
              checked={form[key]} onChange={(e) => setForm({ ...form, [key]: e.target.checked })} />
            <span>
              <span className="block text-sm font-semibold text-ink-900">{label}</span>
              <span className="block text-xs text-ink-500">{hint}</span>
            </span>
          </label>
        ))}
        <div className="grid gap-4 sm:grid-cols-2">
          <label className="text-sm font-medium text-ink-700">Minimum withdrawal (৳)
            <input className={`${inputCls} mt-1 block w-full`} type="number" min="0" step="0.01" required
              value={form.min_withdrawal}
              onChange={(e) => setForm({ ...form, min_withdrawal: e.target.value })} />
          </label>
          <label className="text-sm font-medium text-ink-700">Earning release days (after delivery + payment verification)
            <input className={`${inputCls} mt-1 block w-full`} type="number" min="0" max="365" step="1" required
              value={form.earning_release_days}
              onChange={(e) => setForm({ ...form, earning_release_days: e.target.value })} />
          </label>
        </div>
        <Button type="submit">Save settings</Button>
      </form>
    </Card>
  )
}

function InviteCodesCard() {
  const act = useAct()
  const codes = useLoad('/admin/trade/invite-codes')
  return (
    <Card>
      <CardHeader title="Reseller invite codes"
        description="Single-use codes for the invitation-only pilot. Share one code per invited reseller; phone verification is manual (call/WhatsApp) until OTP is integrated." />
      <div className="space-y-3 p-4">
        <Button type="button" onClick={() => act(() => api.post('/admin/trade/invite-codes', { count: 1 }), [codes])}>
          Generate invite code
        </Button>
        {(codes.data?.data ?? []).map((c) => (
          <div key={c.id} className="flex flex-wrap items-center justify-between gap-3 border-b border-ink-100 pb-2 text-sm">
            <p className="text-ink-700">
              <span className="font-mono font-semibold text-ink-900">{c.code}</span> · {c.status}
              {c.used_by ? ` · used by ${c.used_by.name} (${c.used_by.phone})` : ''}
              {c.expires_at ? ` · expires ${dateTime(c.expires_at)}` : ''}
            </p>
            {c.status === 'active' && (
              <Button type="button" onClick={() => act(() => api.post(`/admin/trade/invite-codes/${c.id}/revoke`), [codes])}>
                Revoke
              </Button>
            )}
          </div>
        ))}
        {(codes.data?.data ?? []).length === 0 && <p className="text-sm text-ink-500">No invite codes yet.</p>}
      </div>
    </Card>
  )
}

function BulkPriceCard() {
  const toast = useToast()
  const [form, setForm] = useState({ mode: 'percent_below_supply', value: '', only_missing: false, category_id: '' })
  const [preview, setPreview] = useState(null)
  const [applied, setApplied] = useState(null)
  const [busy, setBusy] = useState(false)

  function change(next) {
    setForm(next)
    setPreview(null)
    setApplied(null)
  }

  async function run(dryRun) {
    setBusy(true)
    try {
      const r = await api.post('/admin/trade/bulk-reseller-price', {
        mode: form.mode,
        value: Number(form.value),
        only_missing: form.only_missing,
        category_id: form.category_id ? Number(form.category_id) : null,
        preview_limit: 500,
        dry_run: dryRun,
      })
      if (dryRun) {
        setPreview(r.data.data)
        setApplied(null)
      } else {
        setApplied(r.data.data)
        setPreview(null)
        toast.success(`Updated ${r.data.data.updated} reseller prices.`)
      }
    } catch (err) {
      toast.error(err instanceof ApiError ? err.message : 'Failed')
    } finally {
      setBusy(false)
    }
  }

  function apply() {
    if (!preview) return
    if (!window.confirm(
      `Apply to ${preview.matched} variations? This overwrites their reseller price. Skipped: ${preview.skipped}.`,
    )) return
    run(false)
  }

  const result = applied ?? preview

  return (
    <Card>
      <CardHeader title="Bulk reseller price"
        description="Compute reseller prices from supply or retail price. Always preview first — applying overwrites existing reseller prices (unless 'only missing' is on). Later supply price changes do not move reseller prices until this is re-run." />
      <div className="space-y-4 p-4">
        <div className="flex flex-wrap items-end gap-3">
          <label className="text-sm font-medium text-ink-700">Mode
            <select className={`${inputCls} mt-1 block`} value={form.mode}
              onChange={(e) => change({ ...form, mode: e.target.value })}>
              <option value="percent_below_supply">Percent below supply price</option>
              <option value="fixed_below_supply">Fixed ৳ below supply price</option>
              <option value="percent_below_retail">Percent below retail price</option>
              <option value="fixed_below_retail">Fixed ৳ below retail price</option>
            </select>
          </label>
          <label className="text-sm font-medium text-ink-700">
            {form.mode.startsWith('fixed') ? 'Value (৳)' : 'Value (%)'}
            <input className={`${inputCls} mt-1 block w-32`} type="number" min="0" step="0.01" required
              value={form.value} onChange={(e) => change({ ...form, value: e.target.value })} />
          </label>
          <label className="text-sm font-medium text-ink-700">Category ID (optional)
            <input className={`${inputCls} mt-1 block w-32`} type="number" min="1"
              placeholder="All categories" value={form.category_id}
              onChange={(e) => change({ ...form, category_id: e.target.value })} />
          </label>
          <label className="flex items-center gap-2 pb-2 text-sm text-ink-700">
            <input type="checkbox" checked={form.only_missing}
              onChange={(e) => change({ ...form, only_missing: e.target.checked })} />
            Only variations with no reseller price yet
          </label>
          <Button type="button" disabled={busy || !form.value} onClick={() => run(true)}>Preview</Button>
          <Button type="button" disabled={busy || !preview} onClick={apply}>Apply</Button>
        </div>

        {result && (
          <div className="text-sm text-ink-700">
            <p>
              {applied
                ? <>Updated <span className="font-semibold text-ink-900">{result.updated}</span> variations.</>
                : <>Preview: <span className="font-semibold text-ink-900">{result.matched}</span> matched.</>}
              {' '}Skipped {result.skipped} (no source price, result not positive, or at/above retail).
            </p>
            {(result.sample ?? []).length > 0 && (
              <div className="mt-3 overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead>
                    <tr className="border-b border-ink-100 text-xs uppercase tracking-wide text-ink-500">
                      <th className="py-2 pr-3">Variation</th><th className="py-2 pr-3">SKU</th>
                      <th className="py-2 pr-3">Source price</th><th className="py-2 pr-3">Current reseller price</th>
                      <th className="py-2">New reseller price</th>
                    </tr>
                  </thead>
                  <tbody>
                    {result.sample.map((row) => (
                      <tr key={row.product_variation_id} className="border-b border-ink-50">
                        <td className="py-2 pr-3">#{row.product_variation_id}</td>
                        <td className="py-2 pr-3">{row.sku ?? '—'}</td>
                        <td className="py-2 pr-3">{money(row.source_price)}</td>
                        <td className="py-2 pr-3">{row.current_reseller_price ? money(row.current_reseller_price) : '—'}</td>
                        <td className="py-2 font-medium text-ink-900">{money(row.new_reseller_price)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
                <p className="mt-1 text-xs text-ink-500">Showing {result.sample.length} of {result.matched} matched variations.</p>
              </div>
            )}
          </div>
        )}
      </div>
    </Card>
  )
}

function NotificationsCard() {
  const act = useAct()
  const [unreadOnly, setUnreadOnly] = useState(false)
  const list = useLoad(`/admin/trade/notifications?per_page=50${unreadOnly ? '&unread_only=1' : ''}`)
  const unread = list.data?.meta?.unread

  return (
    <Card>
      <CardHeader title={`Admin notifications${unread ? ` (${unread} unread)` : ''}`} />
      <div className="space-y-3 p-4">
        <div className="flex flex-wrap items-center gap-3 text-sm">
          <label className="flex items-center gap-2 text-ink-700">
            <input type="checkbox" checked={unreadOnly} onChange={(e) => setUnreadOnly(e.target.checked)} />
            Unread only
          </label>
          <Button type="button" onClick={() => act(() => api.post('/admin/trade/notifications/read-all'), [list])}>
            Mark all read
          </Button>
        </div>
        {(list.data?.data ?? []).map((n) => (
          <div key={n.id}
            className={`rounded-xl border p-3 text-sm ${n.read_at ? 'border-ink-100' : 'border-brand-200 bg-brand-50/50'}`}>
            <div className="flex flex-wrap items-start justify-between gap-2">
              <p className="font-medium text-ink-900">{n.title}</p>
              <span className="text-xs text-ink-500">{dateTime(n.created_at)}</span>
            </div>
            {n.body && <p className="mt-1 text-ink-600">{n.body}</p>}
            {!n.read_at && (
              <button type="button" className="mt-2 font-medium text-brand-700"
                onClick={() => act(() => api.post(`/admin/trade/notifications/${n.id}/read`), [list])}>
                Mark read
              </button>
            )}
          </div>
        ))}
        {(list.data?.data ?? []).length === 0 && <p className="text-sm text-ink-500">No notifications.</p>}
      </div>
    </Card>
  )
}

function TrackingEditor({ order, reload }) {
  const act = useAct()
  const [courier, setCourier] = useState(order.courier_name ?? '')
  const [tracking, setTracking] = useState(order.tracking_id ?? '')
  return (
    <span className="flex flex-wrap items-center gap-2">
      <input className={`${inputCls} w-36`} placeholder="Courier name" value={courier}
        onChange={(e) => setCourier(e.target.value)} />
      <input className={`${inputCls} w-36`} placeholder="Tracking ID" value={tracking}
        onChange={(e) => setTracking(e.target.value)} />
      <Button type="button"
        onClick={() => act(
          () => api.put(`/admin/trade/orders/${order.id}/tracking`, {
            courier_name: courier || null,
            tracking_id: tracking || null,
          }),
          [reload],
        )}>
        Save tracking
      </Button>
    </span>
  )
}

function MemberDetail({ userId, onBack }) {
  const act = useAct()
  const detail = useLoad(`/admin/trade/members/${userId}`)
  const [adjustment, setAdjustment] = useState({ amount: '', reason: '' })
  const d = detail.data?.data

  if (!d) {
    return (
      <div className="space-y-4">
        <Button type="button" onClick={onBack}>← Back to members</Button>
        <p className="text-sm text-ink-500">{detail.error ? 'Could not load member.' : 'Loading…'}</p>
      </div>
    )
  }

  return (
    <div className="space-y-5">
      <Button type="button" onClick={onBack}>← Back to members</Button>

      <Card>
        <CardHeader title={d.user.name}
          description={`${d.user.phone ?? ''}${d.user.email ? ` · ${d.user.email}` : ''} · member since ${dateTime(d.user.member_since)} · ${d.customers_count} saved customers`} />
        <div className="space-y-2 p-4 text-sm text-ink-700">
          <p>Roles: {(d.user.roles ?? []).join(', ') || '—'}</p>
          {(d.applications ?? []).map((a) => (
            <p key={a.id}>
              <span className="font-semibold capitalize text-ink-900">{a.type}</span> · {a.status}
              {a.business_name ? ` · ${a.business_name}` : ''}
              {a.district ? ` · ${a.district}` : ''}
              {a.payment_account ? ` · ${a.payment_method}: ${a.payment_account}` : ''}
              {a.internal_notes ? ` · internal: ${a.internal_notes}` : ''}
            </p>
          ))}
          <p>
            Orders: {d.orders_summary.total} · gross {money(d.orders_summary.gross_total)}
            {' · '}{Object.entries(d.orders_summary.by_status ?? {}).map(([s, c]) => `${s} ${c}`).join(' · ') || '—'}
            {' · '}{Object.entries(d.orders_summary.by_type ?? {}).map(([s, c]) => `${s} ${c}`).join(' · ') || '—'}
          </p>
          <p>
            Wallet: available {money(d.wallet?.available ?? 0)} · pending earning {money(d.wallet?.pending_earning ?? 0)}
            {' · '}reserved {money(d.wallet?.reserved ?? 0)}
          </p>
          <p>
            Earnings: pending {money(d.earnings.pending)} · available {money(d.earnings.available)}
            {' · '}reversed {money(d.earnings.reversed)}
          </p>
        </div>
      </Card>

      <Card>
        <CardHeader title="Manual wallet adjustment"
          description="Positive amount credits the wallet, negative debits it. A reason is required and recorded." />
        <form
          className="flex flex-wrap items-end gap-3 p-4"
          onSubmit={(e) => {
            e.preventDefault()
            act(() => api.post(`/admin/trade/members/${userId}/wallet-adjustment`, {
              amount: Number(adjustment.amount),
              reason: adjustment.reason,
            }), [detail])
            setAdjustment({ amount: '', reason: '' })
          }}
        >
          <label className="text-sm font-medium text-ink-700">Amount (৳, +/-)
            <input className={`${inputCls} mt-1 block w-36`} type="number" step="0.01" required
              value={adjustment.amount}
              onChange={(e) => setAdjustment({ ...adjustment, amount: e.target.value })} />
          </label>
          <label className="min-w-64 flex-1 text-sm font-medium text-ink-700">Reason
            <input className={`${inputCls} mt-1 block w-full`} required value={adjustment.reason}
              onChange={(e) => setAdjustment({ ...adjustment, reason: e.target.value })} />
          </label>
          <Button type="submit">Apply adjustment</Button>
        </form>
      </Card>

      <Card>
        <CardHeader title="Recent orders" description="Set courier and tracking ID here; the reseller sees them on the order detail." />
        <div className="space-y-3 p-4 text-sm text-ink-700">
          {(d.recent_orders ?? []).map((o) => (
            <div key={o.id} className="flex flex-wrap items-center justify-between gap-3 border-b border-ink-100 pb-3">
              <p>
                <span className="font-semibold text-ink-900">#{o.number}</span> · {o.order_type} · {o.status}
                {' · '}{money(o.total)} · delivery {money(o.shipping_charge)} ({o.delivery_charge_bearer})
                {' · '}{dateTime(o.placed_at)}
              </p>
              <TrackingEditor order={o} reload={detail} />
            </div>
          ))}
          {(d.recent_orders ?? []).length === 0 && <p>No orders yet.</p>}
        </div>
      </Card>

      <div className="grid gap-5 lg:grid-cols-2">
        <Card>
          <CardHeader title="Recent earnings" />
          <div className="space-y-1 p-4 text-sm text-ink-700">
            {(d.earnings.recent ?? []).map((e) => (
              <p key={e.id}>#{e.order_number} · {money(e.amount)} · {e.status}
                {e.eligible_at ? ` · unlocks ${dateTime(e.eligible_at)}` : ''}</p>
            ))}
            {(d.earnings.recent ?? []).length === 0 && <p>No earnings yet.</p>}
          </div>
        </Card>
        <Card>
          <CardHeader title="Withdrawals" />
          <div className="space-y-1 p-4 text-sm text-ink-700">
            {(d.withdrawals ?? []).map((w) => (
              <p key={w.id}>{money(w.amount)} · {w.method} · {w.account_number} · {w.status}
                {w.transaction_reference ? ` · ${w.transaction_reference}` : ''}
                {w.rejection_reason ? ` · ${w.rejection_reason}` : ''}</p>
            ))}
            {(d.withdrawals ?? []).length === 0 && <p>No withdrawals yet.</p>}
          </div>
        </Card>
        <Card>
          <CardHeader title="Wallet transactions" />
          <div className="space-y-1 p-4 text-sm text-ink-700">
            {(d.wallet_transactions ?? []).map((tx) => (
              <p key={tx.id}>{dateTime(tx.created_at)} · {String(tx.type).replaceAll('_', ' ')} · {money(tx.amount)}
                {tx.note ? ` · ${tx.note}` : ''}</p>
            ))}
            {(d.wallet_transactions ?? []).length === 0 && <p>No wallet transactions yet.</p>}
          </div>
        </Card>
        <Card>
          <CardHeader title="Activity" />
          <div className="space-y-1 p-4 text-sm text-ink-700">
            {(d.activity ?? []).map((log) => (
              <p key={log.id}>{dateTime(log.created_at)} · {log.event}
                {log.auditable_type ? ` · ${String(log.auditable_type).split('\\').pop()} #${log.auditable_id}` : ''}
                {(log.tags ?? []).length ? ` · ${(log.tags ?? []).join(', ')}` : ''}</p>
            ))}
            {(d.activity ?? []).length === 0 && <p>No recorded activity.</p>}
          </div>
        </Card>
      </div>
    </div>
  )
}

export default function ResellersAdminPage() {
  const [tab, setTab] = useState('applications')
  const [memberId, setMemberId] = useState(null)
  return (
    <div className="space-y-5">
      <PanelHeader
        title="Reseller Panel"
        subtitle="Reseller applications, members, wallet withdrawals and reseller earnings."
        accent="linear-gradient(120deg,#7a1f12,#c2410c)"
      />
      <PanelTabs tab={tab} setTab={(next) => { setTab(next); setMemberId(null) }} tabs={[
        ['applications', 'Applications'],
        ['members', 'Members'],
        ['withdrawals', 'Withdrawals'],
        ['settings', 'Settings'],
        ['bulk-price', 'Bulk price'],
        ['notifications', 'Notifications'],
        ['report', 'Report'],
      ]} />
      {tab === 'applications' && <ApplicationsCard type="reseller" title="Reseller applications" />}
      {tab === 'members' && (memberId
        ? <MemberDetail userId={memberId} onBack={() => setMemberId(null)} />
        : (
          <MembersCard type="reseller" title="Reseller members" showWallet
            onSelect={(m) => setMemberId(m.user.id)} />
        ))}
      {tab === 'withdrawals' && <WithdrawalsCard />}
      {tab === 'settings' && (<div className="space-y-5"><SettingsCard /><InviteCodesCard /></div>)}
      {tab === 'bulk-price' && <BulkPriceCard />}
      {tab === 'notifications' && <NotificationsCard />}
      {tab === 'report' && <ReportCard type="reseller" title="Reseller report" />}
    </div>
  )
}
