import { useState } from 'react'
import { api } from '../../lib/api'
import { money } from '../../lib/format'
import { Button, Card, CardHeader } from '../../components/ui'
import {
  ApplicationsCard, MembersCard, PanelHeader, PanelTabs, ReportCard, useAct, useLoad,
} from './TradeAdminShared'

/*
 * Reseller back office (/admin/resellers): reseller applications and
 * members, wallet withdrawals, reseller report. Wholesale data lives in
 * its own panel (/admin/wholesale).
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

export default function ResellersAdminPage() {
  const [tab, setTab] = useState('applications')
  return (
    <div className="space-y-5">
      <PanelHeader
        title="Reseller Panel"
        subtitle="Reseller applications, members, wallet withdrawals and reseller earnings."
        accent="linear-gradient(120deg,#7a1f12,#c2410c)"
      />
      <PanelTabs tab={tab} setTab={setTab} tabs={[
        ['applications', 'Applications'],
        ['members', 'Members'],
        ['withdrawals', 'Withdrawals'],
        ['report', 'Report'],
      ]} />
      {tab === 'applications' && <ApplicationsCard type="reseller" title="Reseller applications" />}
      {tab === 'members' && <MembersCard type="reseller" title="Reseller members" showWallet />}
      {tab === 'withdrawals' && <WithdrawalsCard />}
      {tab === 'report' && <ReportCard type="reseller" title="Reseller report" />}
    </div>
  )
}
