import { Link } from 'react-router-dom'
import { Card } from '../../components/ui'
import { useLoad } from './TradeAdminShared'

/*
 * /admin/trade overview: wholesale and resellers now have separate panels;
 * this page only routes to them (old bookmarks keep working).
 */

export default function TradePage() {
  const wholesalePending = useLoad('/admin/trade/applications?type=wholesale&status=pending&per_page=1')
  const resellerPending = useLoad('/admin/trade/applications?type=reseller&status=pending&per_page=1')

  const panels = [
    {
      to: '/admin/wholesale',
      title: 'Wholesale Panel',
      body: 'Shopkeeper applications, members, price tiers and wholesale sales.',
      pending: wholesalePending.data?.meta?.total,
      accent: 'linear-gradient(120deg,#0a1f44,#123a7d)',
    },
    {
      to: '/admin/resellers',
      title: 'Reseller Panel',
      body: 'Reseller applications, members, wallet withdrawals and earnings.',
      pending: resellerPending.data?.meta?.total,
      accent: 'linear-gradient(120deg,#7a1f12,#c2410c)',
    },
  ]

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-2xl font-bold text-ink-900">Wholesale &amp; Resellers</h1>
        <p className="text-sm text-ink-500">Two separate panels — pick one.</p>
      </div>
      <div className="grid gap-4 md:grid-cols-2">
        {panels.map((panel) => (
          <Link key={panel.to} to={panel.to}>
            <Card className="overflow-hidden">
              <div className="p-5 text-white" style={{ background: panel.accent }}>
                <h2 className="text-xl font-bold">{panel.title}</h2>
                <p className="mt-1 text-sm text-white/85">{panel.body}</p>
              </div>
              <p className="p-4 text-sm text-ink-700">
                Pending applications: <span className="font-semibold text-ink-900">{panel.pending ?? '…'}</span>
              </p>
            </Card>
          </Link>
        ))}
      </div>
    </div>
  )
}
