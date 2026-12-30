import { useEffect, useState } from 'react'
import { api } from '../../lib/api'
import { money } from '../../lib/format'
import { Button, Card, CardHeader } from '../../components/ui'
import {
  ApplicationsCard, MembersCard, PanelHeader, PanelTabs, ReportCard, inputCls, useAct, useLoad,
} from './TradeAdminShared'

/*
 * Wholesale back office (/admin/wholesale): shopkeeper applications and
 * members, quantity price tiers + editable default tiers, wholesale report.
 * Reseller data lives in its own panel (/admin/resellers).
 */

function TiersCard() {
  const act = useAct()
  const tiers = useLoad('/admin/trade/price-tiers')
  const tierSettings = useLoad('/admin/trade/tier-settings')
  const [tierDefaults, setTierDefaults] = useState(null)
  useEffect(() => {
    if (tierSettings.data?.data) setTierDefaults(tierSettings.data.data)
  }, [tierSettings.data])
  const [tierForm, setTierForm] = useState({
    product_variation_id: '', min_qty: 5, max_qty: '', unit_price: '',
  })
  const wholesaleTiers = (tiers.data?.data ?? []).filter((tier) => tier.customer_type === 'wholesale')

  return (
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
              customer_type: 'wholesale',
              product_variation_id: Number(tierForm.product_variation_id),
              min_qty: Number(tierForm.min_qty),
              max_qty: tierForm.max_qty === '' ? null : Number(tierForm.max_qty),
              unit_price: Number(tierForm.unit_price),
            }), [tiers])
          }}
        >
          <input className={inputCls} placeholder="Variation ID" required value={tierForm.product_variation_id}
            onChange={(e) => setTierForm({ ...tierForm, product_variation_id: e.target.value })} />
          <input className={inputCls} type="number" placeholder="Min qty" required value={tierForm.min_qty}
            onChange={(e) => setTierForm({ ...tierForm, min_qty: e.target.value })} />
          <input className={inputCls} type="number" placeholder="Max qty (blank = ∞)" value={tierForm.max_qty}
            onChange={(e) => setTierForm({ ...tierForm, max_qty: e.target.value })} />
          <input className={inputCls} type="number" step="0.01" placeholder="Unit price" required value={tierForm.unit_price}
            onChange={(e) => setTierForm({ ...tierForm, unit_price: e.target.value })} />
          <Button type="submit">Add tier</Button>
        </form>
        <div className="mt-4 space-y-1 text-sm text-ink-700">
          {wholesaleTiers.map((tier) => (
            <p key={tier.id}>
              {tier.sku} · {tier.min_qty}–{tier.max_qty ?? '∞'} · {money(tier.unit_price)}
              <button type="button" className="ml-3 text-red-600"
                onClick={() => act(() => api.delete(`/admin/trade/price-tiers/${tier.id}`), [tiers])}>
                Delete
              </button>
            </p>
          ))}
        </div>
      </div>
    </Card>
  )
}

export default function WholesaleAdminPage() {
  const [tab, setTab] = useState('applications')
  return (
    <div className="space-y-5">
      <PanelHeader
        title="Wholesale Panel"
        subtitle="Shopkeeper applications, members, price tiers and wholesale sales. Online wholesale price = Supply price; delivery charge separate."
        accent="linear-gradient(120deg,#0a1f44,#123a7d)"
      />
      <PanelTabs tab={tab} setTab={setTab} tabs={[
        ['applications', 'Applications'],
        ['members', 'Members'],
        ['tiers', 'Price tiers'],
        ['report', 'Report'],
      ]} />
      {tab === 'applications' && <ApplicationsCard type="wholesale" title="Wholesale applications" />}
      {tab === 'members' && <MembersCard type="wholesale" title="Wholesale members" />}
      {tab === 'tiers' && <TiersCard />}
      {tab === 'report' && <ReportCard type="wholesale" title="Wholesale report" />}
    </div>
  )
}
