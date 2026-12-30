import { useCallback, useEffect, useState } from 'react'
import { api, ApiError } from '../../lib/api'
import { dateTime, money } from '../../lib/format'
import { Button, Card, CardHeader, useToast } from '../../components/ui'

/*
 * Shared building blocks for the two separate trade back offices:
 * WholesaleAdminPage (/admin/wholesale) and ResellersAdminPage
 * (/admin/resellers). Each page loads only its own channel's data
 * (?type= filters) so the panels never mix.
 */

export const inputCls =
  'rounded-lg border border-ink-200 bg-white px-3 py-2 text-sm text-ink-900 outline-none focus:border-brand-500'

export function useLoad(path) {
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const reload = useCallback(() => {
    api.get(path).then((r) => setData(r.data)).catch(setError)
  }, [path])
  useEffect(reload, [reload])
  return { data, error, reload }
}

export function useAct() {
  const toast = useToast()
  return async function act(fn, reloaders = []) {
    try {
      await fn()
      toast.success('Done')
      reloaders.forEach((r) => r.reload())
    } catch (err) {
      toast.error(err instanceof ApiError ? err.message : 'Failed')
    }
  }
}

export function PanelHeader({ title, subtitle, accent }) {
  return (
    <div className="rounded-2xl p-5 text-white" style={{ background: accent }}>
      <h1 className="text-2xl font-bold">{title}</h1>
      <p className="mt-1 text-sm text-white/85">{subtitle}</p>
    </div>
  )
}

export function PanelTabs({ tabs, tab, setTab }) {
  return (
    <div className="flex flex-wrap gap-2">
      {tabs.map(([value, label]) => (
        <button key={value} type="button" onClick={() => setTab(value)}
          className={`rounded-lg px-4 py-2 text-sm font-semibold ${tab === value ? 'bg-brand-600 text-white' : 'border border-ink-200 text-ink-700'}`}>
          {label}
        </button>
      ))}
    </div>
  )
}

const REVIEW_ACTIONS = [
  ['approve', 'Approve'],
  ['reject', 'Reject'],
  ['suspend', 'Suspend'],
  ['reactivate', 'Reactivate'],
  ['request_info', 'Request info'],
]

export function ApplicationsCard({ type, title }) {
  const act = useAct()
  const applications = useLoad(`/admin/trade/applications?type=${type}`)
  const members = useLoad(`/admin/trade/members?type=${type}`)
  const [openId, setOpenId] = useState(null)
  const [reason, setReason] = useState('')
  const [internalNotes, setInternalNotes] = useState('')

  function openReview(a) {
    setOpenId(openId === a.id ? null : a.id)
    setReason('')
    setInternalNotes(a.internal_notes ?? '')
  }

  function review(a, action) {
    if (['reject', 'suspend', 'request_info'].includes(action) && !reason.trim()) {
      window.alert('A reason is required for this action.')
      return
    }
    act(
      () => api.post(`/admin/trade/applications/${a.id}/review`, {
        action,
        reason: reason.trim() || null,
        internal_notes: internalNotes.trim() || null,
      }),
      [applications, members],
    )
    setOpenId(null)
  }

  return (
    <Card>
      <CardHeader title={title} />
      <div className="space-y-3 p-4">
        {(applications.data?.data ?? []).map((a) => (
          <div key={a.id} className="border-b border-ink-100 pb-3 text-sm">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div>
                <p className="font-semibold text-ink-900">{a.user?.name} · {a.status}</p>
                <p className="text-ink-600">
                  {a.user?.phone} {a.user?.email} · {a.business_name || '-'} · {a.district}
                  {a.thana ? `, ${a.thana}` : ''} · {a.address}
                </p>
                {a.payment_account && <p className="text-ink-600">{a.payment_method}: {a.payment_account}</p>}
                <p className="text-xs text-ink-500">
                  {a.phone_verified_at
                    ? `Phone verified manually ${dateTime(a.phone_verified_at)}`
                    : 'Phone not verified yet — OTP is not integrated; verify by call/WhatsApp.'}
                </p>
                {a.rejection_reason && <p className="text-red-600">{a.rejection_reason}</p>}
                {a.internal_notes && (
                  <p className="mt-1 rounded-lg bg-amber-50 px-2 py-1 text-xs text-amber-800">
                    Internal: {a.internal_notes}
                  </p>
                )}
                {(a.history ?? []).length > 0 && (
                  <p className="mt-1 text-xs text-ink-500">
                    {(a.history ?? []).map((h) => `${h.from_status ?? 'new'} → ${h.to_status} (${dateTime(h.created_at)})${h.reason ? `: ${h.reason}` : ''}`).join(' · ')}
                  </p>
                )}
              </div>
              <Button type="button" onClick={() => openReview(a)}>Review</Button>
            </div>
            {openId === a.id && (
              <div className="mt-3 grid gap-2 rounded-xl bg-ink-50 p-3">
                <input className={inputCls} placeholder="Reason (required for reject / suspend / request info)"
                  value={reason} onChange={(e) => setReason(e.target.value)} />
                <textarea className={inputCls} rows="2" placeholder="Internal notes (admin only, never shown to the applicant)"
                  value={internalNotes} onChange={(e) => setInternalNotes(e.target.value)} />
                <div className="flex flex-wrap gap-2">
                  <Button type="button" onClick={() => act(
                    () => api.put(`/admin/trade/applications/${a.id}/phone-verified`, { verified: !a.phone_verified_at }),
                    [applications],
                  )}>
                    {a.phone_verified_at ? 'Unmark phone verified' : 'Mark phone verified manually'}
                  </Button>
                  {REVIEW_ACTIONS
                    .filter(([action]) => !(action === 'reactivate' && a.status !== 'suspended'))
                    .filter(([action]) => !(action === 'approve' && a.status === 'approved'))
                    .map(([action, label]) => (
                      <Button key={action} type="button" onClick={() => review(a, action)}>{label}</Button>
                    ))}
                </div>
              </div>
            )}
          </div>
        ))}
        {(applications.data?.data ?? []).length === 0 && <p className="text-sm text-ink-500">No applications.</p>}
      </div>
    </Card>
  )
}

export function MembersCard({ type, title, showWallet = false, onSelect = null }) {
  const members = useLoad(`/admin/trade/members?type=${type}`)
  return (
    <Card>
      <CardHeader title={title} />
      <div className="space-y-2 p-4 text-sm">
        {(members.data?.data ?? []).map((m) => (
          <div key={m.id} className="flex flex-wrap items-center justify-between gap-2">
            <p className="text-ink-700">
              <span className="font-semibold text-ink-900">{m.user?.name}</span> · {m.status}
              {' · '}{m.orders_count} orders
              {showWallet && m.wallet ? ` · wallet ${money(m.wallet.available)} (pending ${money(m.wallet.pending_earning)})` : ''}
            </p>
            {onSelect && m.user?.id && (
              <Button type="button" onClick={() => onSelect(m)}>View detail</Button>
            )}
          </div>
        ))}
        {(members.data?.data ?? []).length === 0 && <p className="text-ink-500">No members yet.</p>}
      </div>
    </Card>
  )
}

/** Report slice for one channel only. */
export function ReportCard({ type, title }) {
  const report = useLoad('/admin/trade/report')
  const pending = useLoad(`/admin/trade/applications?type=${type}&status=pending&per_page=1`)
  const data = report.data?.data
  if (!data) return null
  const channels = data.channels.filter((c) =>
    type === 'wholesale' ? c.order_type === 'wholesale' : c.order_type.startsWith('reseller'))
  const liabilities = data.pending_liabilities
  return (
    <div className="space-y-5">
      <Card>
        <CardHeader title={title} />
        <div className="space-y-2 p-4 text-sm text-ink-700">
          {channels.map((c) => (
            <p key={c.order_type}>
              <span className="font-semibold capitalize text-ink-900">{c.order_type}</span>
              {' · '}{c.orders} orders · subtotal {money(c.subtotal)} · total {money(c.total)}
            </p>
          ))}
          {channels.length === 0 && <p>No orders yet.</p>}
          <p>Pending {type} applications: {pending.data?.meta?.total ?? '…'}</p>
          {type === 'reseller' && (
            <>
              <p>Pending earning: {money(data.pending_earning)}</p>
              <p>Available earning: {money(data.available_earning)}</p>
              <p>Wallet liability: {money(data.wallet_liability)}</p>
              <p>Pending withdrawals: {money(data.pending_withdrawals)}</p>
            </>
          )}
        </div>
      </Card>

      {type === 'reseller' && liabilities && (
        <Card>
          <CardHeader title="Pending liabilities" />
          <div className="grid gap-3 p-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
            {[['Pending earning', liabilities.pending_earning],
              ['Wallet balance', liabilities.wallet_balance],
              ['Pending withdrawals', liabilities.pending_withdrawals],
              ['Total to pay out', liabilities.total]].map(([label, value]) => (
              <div key={label} className="rounded-xl bg-ink-50 p-3">
                <p className="text-xs uppercase tracking-wide text-ink-500">{label}</p>
                <p className="mt-1 text-lg font-bold text-ink-900">{money(value ?? 0)}</p>
              </div>
            ))}
          </div>
        </Card>
      )}

      {type === 'reseller' && (
        <Card>
          <CardHeader title="Top resellers" />
          <div className="overflow-x-auto p-4">
            <table className="w-full text-left text-sm text-ink-700">
              <thead>
                <tr className="border-b border-ink-100 text-xs uppercase tracking-wide text-ink-500">
                  <th className="py-2 pr-3">Reseller</th><th className="py-2 pr-3">Orders</th>
                  <th className="py-2 pr-3">Sales</th><th className="py-2 pr-3">Base subtotal</th>
                  <th className="py-2">Earnings available</th>
                </tr>
              </thead>
              <tbody>
                {(data.top_resellers ?? []).map((r) => (
                  <tr key={r.user_id} className="border-b border-ink-50">
                    <td className="py-2 pr-3 font-medium text-ink-900">{r.name}{r.phone ? ` · ${r.phone}` : ''}</td>
                    <td className="py-2 pr-3">{r.orders}</td>
                    <td className="py-2 pr-3">{money(r.sales)}</td>
                    <td className="py-2 pr-3">{money(r.base_subtotal)}</td>
                    <td className="py-2">{money(r.earnings_available)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            {(data.top_resellers ?? []).length === 0 && <p className="text-sm text-ink-500">No reseller sales yet.</p>}
          </div>
        </Card>
      )}

      {type === 'reseller' && (
        <Card>
          <CardHeader title="Cancelled / returned by channel" />
          <div className="space-y-1 p-4 text-sm text-ink-700">
            {(data.cancelled_returned_by_channel ?? []).map((c) => (
              <p key={`${c.order_type}-${c.status}`}>
                <span className="font-semibold capitalize text-ink-900">{c.order_type}</span>
                {' · '}{c.status} · {c.orders} orders · {money(c.total)}
              </p>
            ))}
            {(data.cancelled_returned_by_channel ?? []).length === 0 && <p>No cancelled or returned orders.</p>}
          </div>
        </Card>
      )}

      {type === 'reseller' && (
        <Card>
          <CardHeader title="Product-wise reseller sales" />
          <div className="overflow-x-auto p-4">
            <table className="w-full text-left text-sm text-ink-700">
              <thead>
                <tr className="border-b border-ink-100 text-xs uppercase tracking-wide text-ink-500">
                  <th className="py-2 pr-3">Product</th><th className="py-2 pr-3">SKU</th>
                  <th className="py-2 pr-3">Qty</th><th className="py-2 pr-3">Orders</th>
                  <th className="py-2">Sales</th>
                </tr>
              </thead>
              <tbody>
                {(data.product_wise_reseller_sales ?? []).map((p) => (
                  <tr key={p.product_variation_id} className="border-b border-ink-50">
                    <td className="py-2 pr-3 font-medium text-ink-900">{p.product_name}</td>
                    <td className="py-2 pr-3">{p.sku ?? '—'}</td>
                    <td className="py-2 pr-3">{Number(p.quantity)}</td>
                    <td className="py-2 pr-3">{p.orders}</td>
                    <td className="py-2">{money(p.sales)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            {(data.product_wise_reseller_sales ?? []).length === 0 && (
              <p className="text-sm text-ink-500">No reseller product sales yet.</p>
            )}
          </div>
        </Card>
      )}
    </div>
  )
}
