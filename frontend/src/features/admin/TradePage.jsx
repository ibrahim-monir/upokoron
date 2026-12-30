import { useCallback, useEffect, useState } from 'react'
import { api, ApiError } from '../../lib/api'
import { money } from '../../lib/format'
import { Button, Card, CardHeader, useToast } from '../../components/ui'

/*
 * Wholesale / reseller back office: applications, members, withdrawals,
 * channel report and quantity price tiers.
 */

const inputCls =
  'rounded-lg border border-ink-200 bg-white px-3 py-2 text-sm text-ink-900 outline-none focus:border-brand-500'

function useLoad(path) {
  const [data, setData] = useState(null)
  const [error, setError] = useState(null)
  const reload = useCallback(() => {
    api.get(path).then((r) => setData(r.data)).catch(setError)
  }, [path])
  useEffect(reload, [reload])
  return { data, error, reload }
}

export default function TradePage() {
  const toast = useToast()
  const [tab, setTab] = useState('applications')
  const applications = useLoad('/admin/trade/applications')
  const members = useLoad('/admin/trade/members')
  const withdrawals = useLoad('/admin/trade/withdrawals')
  const report = useLoad('/admin/trade/report')
  const tiers = useLoad('/admin/trade/price-tiers')
  const tierSettings = useLoad('/admin/trade/tier-settings')
  const [tierDefaults, setTierDefaults] = useState(null)
  useEffect(() => {
    if (tierSettings.data?.data) setTierDefaults(tierSettings.data.data)
  }, [tierSettings.data])
  const [tierForm, setTierForm] = useState({
    product_variation_id: '', customer_type: 'wholesale', min_qty: 5, max_qty: '', unit_price: '',
  })

  async function act(fn, reloaders = []) {
    try {
      await fn()
      toast.success('Done')
      reloaders.forEach((r) => r.reload())
    } catch (err) {
      toast.error(err instanceof ApiError ? err.message : 'Failed')
    }
  }

  function reviewApplication(a, status) {
    const reason = status === 'approved' ? null : window.prompt('Reason (required)')
    if (status !== 'approved' && !reason) return
    act(() => api.post(`/admin/trade/applications/${a.id}/review`, { status, reason }), [applications, members])
  }

  function reviewWithdrawal(w, action) {
    const reason = action === 'reject' ? window.prompt('Rejection reason (required)') : null
    if (action === 'reject' && !reason) return
    const transaction_reference = action === 'paid' ? window.prompt('Transaction reference') : null
    act(() => api.post(`/admin/trade/withdrawals/${w.id}/review`, { action, reason, transaction_reference }), [withdrawals, report])
  }

  const tabs = ['applications', 'members', 'withdrawals', 'tiers', 'report']

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-2xl font-bold text-ink-900">Wholesale &amp; Resellers</h1>
        <p className="text-sm text-ink-500">Applications, members, payouts, price tiers and channel sales.</p>
      </div>

      <div className="flex flex-wrap gap-2">
        {tabs.map((value) => (
          <button key={value} type="button" onClick={() => setTab(value)}
            className={`rounded-lg px-4 py-2 text-sm font-semibold capitalize ${tab === value ? 'bg-brand-600 text-white' : 'border border-ink-200 text-ink-700'}`}>
            {value}
          </button>
        ))}
      </div>

      {tab === 'applications' && (
        <Card>
          <CardHeader title="Applications" />
          <div className="space-y-3 p-4">
            {(applications.data?.data ?? []).map((a) => (
              <div key={a.id} className="flex flex-wrap items-start justify-between gap-3 border-b border-ink-100 pb-3 text-sm">
                <div>
                  <p className="font-semibold text-ink-900">
                    {a.user?.name} · {a.type} · {a.status}
                  </p>
                  <p className="text-ink-600">
                    {a.user?.phone} {a.user?.email} · {a.business_name || '-'} · {a.district}
                    {a.thana ? `, ${a.thana}` : ''} · {a.address}
                  </p>
                  {a.payment_account && <p className="text-ink-600">{a.payment_method}: {a.payment_account}</p>}
                  {a.rejection_reason && <p className="text-red-600">{a.rejection_reason}</p>}
                </div>
                <div className="flex gap-2">
                  <Button type="button" onClick={() => reviewApplication(a, 'approved')}>Approve</Button>
                  <Button type="button" onClick={() => reviewApplication(a, 'rejected')}>Reject</Button>
                  <Button type="button" onClick={() => reviewApplication(a, 'suspended')}>Suspend</Button>
                </div>
              </div>
            ))}
            {(applications.data?.data ?? []).length === 0 && <p className="text-sm text-ink-500">No applications.</p>}
          </div>
        </Card>
      )}

      {tab === 'members' && (
        <Card>
          <CardHeader title="Members" />
          <div className="space-y-2 p-4 text-sm">
            {(members.data?.data ?? []).map((m) => (
              <p key={m.id} className="text-ink-700">
                <span className="font-semibold text-ink-900">{m.user?.name}</span> · {m.type} · {m.status}
                {' · '}{m.orders_count} orders
                {m.wallet ? ` · wallet ${money(m.wallet.available)} (pending ${money(m.wallet.pending_earning)})` : ''}
              </p>
            ))}
          </div>
        </Card>
      )}

      {tab === 'withdrawals' && (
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
                  {w.status === 'pending' && <Button type="button" onClick={() => reviewWithdrawal(w, 'approve')}>Approve</Button>}
                  {w.status === 'approved' && <Button type="button" onClick={() => reviewWithdrawal(w, 'paid')}>Mark paid</Button>}
                  {['pending', 'approved'].includes(w.status) && (
                    <Button type="button" onClick={() => reviewWithdrawal(w, 'reject')}>Reject</Button>
                  )}
                </div>
              </div>
            ))}
          </div>
        </Card>
      )}

      {tab === 'tiers' && (
        <Card>
          <CardHeader title="Quantity price tiers" description="Default bulk tiers apply to every wholesale product. Per-variation tiers below override them." />
          <div className="p-4">
            {tierDefaults && (
              <form
                className="mb-5 flex flex-wrap items-end gap-2 rounded-xl bg-ink-50 p-3"
                onSubmit={(e) => {
                  e.preventDefault()
                  act(() => api.put('/admin/trade/tier-settings', {
                    tier1_min_qty: Number(tierDefaults.tier1_min_qty),
                    tier1_percent: Number(tierDefaults.tier1_percent),
                    tier2_min_qty: Number(tierDefaults.tier2_min_qty),
                    tier2_percent: Number(tierDefaults.tier2_percent),
                  }), [tierSettings])
                }}
              >
                <label className="text-xs font-medium text-ink-600">Tier 1 from qty
                  <input className={`${inputCls} mt-1 block w-24`} type="number" min="1" required
                    value={tierDefaults.tier1_min_qty}
                    onChange={(e) => setTierDefaults({ ...tierDefaults, tier1_min_qty: e.target.value })} />
                </label>
                <label className="text-xs font-medium text-ink-600">Tier 1 % off
                  <input className={`${inputCls} mt-1 block w-24`} type="number" step="0.1" min="0" max="90" required
                    value={tierDefaults.tier1_percent}
                    onChange={(e) => setTierDefaults({ ...tierDefaults, tier1_percent: e.target.value })} />
                </label>
                <label className="text-xs font-medium text-ink-600">Tier 2 from qty
                  <input className={`${inputCls} mt-1 block w-24`} type="number" min="1" required
                    value={tierDefaults.tier2_min_qty}
                    onChange={(e) => setTierDefaults({ ...tierDefaults, tier2_min_qty: e.target.value })} />
                </label>
                <label className="text-xs font-medium text-ink-600">Tier 2 % off
                  <input className={`${inputCls} mt-1 block w-24`} type="number" step="0.1" min="0" max="90" required
                    value={tierDefaults.tier2_percent}
                    onChange={(e) => setTierDefaults({ ...tierDefaults, tier2_percent: e.target.value })} />
                </label>
                <Button type="submit">Save default tiers</Button>
              </form>
            )}
            <form
              className="flex flex-wrap gap-2"
              onSubmit={(e) => {
                e.preventDefault()
                act(() => api.post('/admin/trade/price-tiers', {
                  ...tierForm,
                  product_variation_id: Number(tierForm.product_variation_id),
                  min_qty: Number(tierForm.min_qty),
                  max_qty: tierForm.max_qty === '' ? null : Number(tierForm.max_qty),
                  unit_price: Number(tierForm.unit_price),
                }), [tiers])
              }}
            >
              <input className={inputCls} placeholder="Variation ID" required value={tierForm.product_variation_id}
                onChange={(e) => setTierForm({ ...tierForm, product_variation_id: e.target.value })} />
              <select className={inputCls} value={tierForm.customer_type}
                onChange={(e) => setTierForm({ ...tierForm, customer_type: e.target.value })}>
                <option value="wholesale">Wholesale</option>
                <option value="reseller">Reseller</option>
              </select>
              <input className={inputCls} type="number" placeholder="Min qty" required value={tierForm.min_qty}
                onChange={(e) => setTierForm({ ...tierForm, min_qty: e.target.value })} />
              <input className={inputCls} type="number" placeholder="Max qty (blank = ∞)" value={tierForm.max_qty}
                onChange={(e) => setTierForm({ ...tierForm, max_qty: e.target.value })} />
              <input className={inputCls} type="number" step="0.01" placeholder="Unit price" required value={tierForm.unit_price}
                onChange={(e) => setTierForm({ ...tierForm, unit_price: e.target.value })} />
              <Button type="submit">Add tier</Button>
            </form>
            <div className="mt-4 space-y-1 text-sm text-ink-700">
              {(tiers.data?.data ?? []).map((tier) => (
                <p key={tier.id}>
                  {tier.sku} · {tier.customer_type} · {tier.min_qty}–{tier.max_qty ?? '∞'} · {money(tier.unit_price)}
                  <button type="button" className="ml-3 text-red-600"
                    onClick={() => act(() => api.delete(`/admin/trade/price-tiers/${tier.id}`), [tiers])}>
                    Delete
                  </button>
                </p>
              ))}
            </div>
          </div>
        </Card>
      )}

      {tab === 'report' && report.data?.data && (
        <Card>
          <CardHeader title="Channel report" />
          <div className="space-y-2 p-4 text-sm text-ink-700">
            {report.data.data.channels.map((c) => (
              <p key={c.order_type}>
                <span className="font-semibold capitalize text-ink-900">{c.order_type}</span>
                {' · '}{c.orders} orders · subtotal {money(c.subtotal)} · total {money(c.total)}
              </p>
            ))}
            <p>Pending applications: {report.data.data.pending_applications}</p>
            <p>Pending earning: {money(report.data.data.pending_earning)}</p>
            <p>Available earning: {money(report.data.data.available_earning)}</p>
            <p>Wallet liability: {money(report.data.data.wallet_liability)}</p>
            <p>Pending withdrawals: {money(report.data.data.pending_withdrawals)}</p>
          </div>
        </Card>
      )}
    </div>
  )
}
