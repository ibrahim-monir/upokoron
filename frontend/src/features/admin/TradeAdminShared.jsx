import { useCallback, useEffect, useState } from 'react'
import { api, ApiError } from '../../lib/api'
import { money } from '../../lib/format'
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

export function ApplicationsCard({ type, title }) {
  const act = useAct()
  const applications = useLoad(`/admin/trade/applications?type=${type}`)
  const members = useLoad(`/admin/trade/members?type=${type}`)

  function review(a, status) {
    const reason = status === 'approved' ? null : window.prompt('Reason (required)')
    if (status !== 'approved' && !reason) return
    act(() => api.post(`/admin/trade/applications/${a.id}/review`, { status, reason }), [applications, members])
  }

  return (
    <Card>
      <CardHeader title={title} />
      <div className="space-y-3 p-4">
        {(applications.data?.data ?? []).map((a) => (
          <div key={a.id} className="flex flex-wrap items-start justify-between gap-3 border-b border-ink-100 pb-3 text-sm">
            <div>
              <p className="font-semibold text-ink-900">{a.user?.name} · {a.status}</p>
              <p className="text-ink-600">
                {a.user?.phone} {a.user?.email} · {a.business_name || '-'} · {a.district}
                {a.thana ? `, ${a.thana}` : ''} · {a.address}
              </p>
              {a.payment_account && <p className="text-ink-600">{a.payment_method}: {a.payment_account}</p>}
              {a.rejection_reason && <p className="text-red-600">{a.rejection_reason}</p>}
            </div>
            <div className="flex gap-2">
              <Button type="button" onClick={() => review(a, 'approved')}>Approve</Button>
              <Button type="button" onClick={() => review(a, 'rejected')}>Reject</Button>
              <Button type="button" onClick={() => review(a, 'suspended')}>Suspend</Button>
            </div>
          </div>
        ))}
        {(applications.data?.data ?? []).length === 0 && <p className="text-sm text-ink-500">No applications.</p>}
      </div>
    </Card>
  )
}

export function MembersCard({ type, title, showWallet = false }) {
  const members = useLoad(`/admin/trade/members?type=${type}`)
  return (
    <Card>
      <CardHeader title={title} />
      <div className="space-y-2 p-4 text-sm">
        {(members.data?.data ?? []).map((m) => (
          <p key={m.id} className="text-ink-700">
            <span className="font-semibold text-ink-900">{m.user?.name}</span> · {m.status}
            {' · '}{m.orders_count} orders
            {showWallet && m.wallet ? ` · wallet ${money(m.wallet.available)} (pending ${money(m.wallet.pending_earning)})` : ''}
          </p>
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
  return (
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
  )
}
