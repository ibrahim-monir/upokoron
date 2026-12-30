import { NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { useEffect, useMemo, useRef, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import {
  BarChart3,
  Bell,
  BookOpen,
  Boxes,
  ChevronDown,
  CreditCard,
  ExternalLink,
  FileText,
  Gift,
  Globe,
  HelpCircle,
  Image as ImageIcon,
  Layers,
  LayoutDashboard,
  LogOut,
  Mail,
  Megaphone,
  Menu,
  MessageCircle,
  MessagesSquare,
  Package,
  ReceiptText,
  ScrollText,
  Settings,
  Shapes,
  ShieldCheck,
  SlidersHorizontal,
  Star,
  Store,
  Tag,
  Truck,
  UserPlus,
  Users,
  Wallet,
  X,
  RotateCcw,
} from 'lucide-react'
import { get, post } from '../lib/api'
import { cx, initials } from '../lib/format'
import { useAuthStore } from '../stores/authStore'
import { useToast } from '../components/ui'


async function openSupplyPanel(event, toast, path='/admin') {
  event.preventDefault()
  const tab = window.open('', '_blank')
  try {
    const data = await post('/admin/supply-sso', { path })
    const url = data?.url || data?.data?.url
    if (tab && url) { tab.location = url; return }
    if (url) { window.open(url, '_blank', 'noopener'); return }
    throw new Error('no url')
  } catch (e) {
    toast?.error?.('Supply auto-login failed. Opening Supply login page.')
    if (tab) tab.location = 'https://supply.upokoron.com/admin/login'
    else window.open('https://supply.upokoron.com/admin/login', '_blank', 'noopener')
  }
}

const QUICK_LINKS = [
  { href: 'https://upokoron.com', icon: Globe, label: 'Visit Website' },
  { href: 'https://supply.upokoron.com/admin', icon: Truck, label: 'Supply Panel', sso: true },
]

const SECTIONS = [
  {
    label: null,
    items: [
      { to: '/admin', end: true, icon: LayoutDashboard, label: 'Dashboard', can: 'dashboard.view' },
      // Top level rather than inside a group: images are picked from
      // products, banners, categories and settings alike, so filing it under
      // any one of those made it a detour from all the others.
      { to: '/admin/media', icon: ImageIcon, label: 'Media library', can: 'media.view' },
      {
        to: '/admin/orders',
        icon: ReceiptText,
        label: 'Orders',
        can: 'orders.view',
        badge: 'pendingOrders',
        badgeNoun: 'orders pending',
        prominent: true,
      },
      {
        to: '/admin/returns',
        icon: RotateCcw,
        label: 'Returns',
        can: 'returns.view',
        badge: 'newReturns',
        badgeNoun: 'new return requests',
      },
    ],
  },
  {
    // Named for the catalogue, because that is what the shop owner comes
    // here to work on. Stock is not a separate section: /admin/inventory is
    // only a redirect to this same list, since what you sell and what is on
    // the shelf are one screen.
    label: 'Product',
    icon: Boxes,
    items: [
      {
        to: '/admin/products',
        icon: Package,
        label: 'All Products',
        can: ['products.view', 'inventory.view'],
      },
      { to: '/admin/categories', icon: Shapes, label: 'Category', can: 'products.view' },
      { to: '/admin/brands', icon: Store, label: 'Brands', can: 'products.view' },
      // Not Shapes: Categories already uses it, and two rows in one group
      // with the same icon give the eye nothing to tell them apart by.
      { to: '/admin/attributes', icon: SlidersHorizontal, label: 'Attributes', can: 'products.view' },
    ],
  },
  {
    label: 'Operations',
    icon: Layers,
    items: [
      { to: '/admin/shipping', icon: Truck, label: 'Delivery', can: 'shipping.manage' },
      { to: '/admin/payment-methods', icon: CreditCard, label: 'Payments', can: 'payments.manage' },
    ],
  },
  {
    label: 'Marketing',
    icon: Megaphone,
    items: [
      { to: '/admin/banners', icon: ImageIcon, label: 'Banners', can: 'banners.manage' },
      { to: '/admin/coupons', icon: Tag, label: 'Coupons', can: 'coupons.manage' },
      { to: '/admin/reviews', icon: Star, label: 'Reviews', can: 'reviews.view' },
      { to: '/admin/questions', icon: MessagesSquare, label: 'Q&A', can: 'questions.view' },
      {
        to: '/admin/contact-messages',
        icon: Mail,
        label: 'Messages',
        can: 'contact.view',
        badge: 'unreadMessages',
        badgeNoun: 'unread',
      },
      {
        to: '/admin/chat',
        icon: MessageCircle,
        label: 'WhatsApp',
        can: 'chat.view',
        badge: 'unreadChats',
        badgeNoun: 'unanswered',
      },
      { to: '/admin/faqs', icon: HelpCircle, label: 'FAQ', can: 'faqs.manage' },
      { to: '/admin/rewards', icon: Gift, label: 'Reward Points', can: 'rewards.view' },
      { to: '/admin/wholesale', icon: Store, label: 'Wholesale Panel', can: 'trade.view' },
      { to: '/admin/resellers', icon: Users, label: 'Reseller Panel', can: 'trade.view' },
    ],
  },
  {
    /*
     * In the order a shop owner reaches for them, not the order an
     * accounting textbook lists them: "am I making money" first, the setup
     * screen that is touched once a year last. Plain names, with the
     * accountant's term kept on each page's subtitle.
     */
    label: 'Finance',
    icon: Wallet,
    items: [
      { to: '/admin/reports/profit-loss', icon: BarChart3, label: 'Profit & loss', can: 'accounting.view' },
      { to: '/admin/journal', icon: ScrollText, label: 'Transactions', can: 'accounting.view' },
      { to: '/admin/reports/trial-balance', icon: FileText, label: 'Account balances', can: 'accounting.view' },
      { to: '/admin/accounts', icon: BookOpen, label: 'Accounts setup', can: 'accounting.view' },
    ],
  },
  {
    label: 'Users',
    icon: Users,
    items: [
      // `end`, or this stays highlighted while Add new user is open --
      // /admin/users is a prefix of /admin/users/new.
      { to: '/admin/users', end: true, icon: Users, label: 'All users', can: 'users.view' },
      { to: '/admin/users/new', icon: UserPlus, label: 'Add new user', can: 'users.manage' },
      { to: '/admin/roles', icon: ShieldCheck, label: 'Role manage', can: 'roles.manage' },
    ],
  },
  {
    /*
     * Last, and deliberately on its own. Settings is where you go once to
     * set the shop up and then rarely again -- sitting near the top it was
     * in the way of the screens that get opened every day.
     *
     * Sitemap used to be its own entry beside it and is a tab inside it
     * now: it is something you check on, not somewhere you work.
     */
    label: null,
    items: [{ to: '/admin/settings', icon: Settings, label: 'Settings', can: 'settings.manage' }],
  },
]

function NavItem({ item, onNavigate, prominent = false, badge = 0, inset = false }) {
  const Icon = item.icon

  return (
    <NavLink
      to={item.to}
      end={item.end}
      onClick={onNavigate}
      className={({ isActive }) =>
        cx(
          'group relative flex items-center gap-3 rounded-lg pr-3 transition-colors',
          prominent ? 'h-11' : 'h-10',
          // Indented under its group header, so a row reads as belonging to
          // the heading above it rather than sitting at the same level.
          inset ? 'pl-7' : 'pl-3',
          isActive
            ? 'bg-brand-600 text-white shadow-sm'
            : 'text-slate-300 hover:bg-white/[0.06] hover:text-white',
        )
      }
    >
      {({ isActive }) => (
        <>
          <span
            className={cx(
              'grid shrink-0 place-items-center rounded-md',
              prominent ? 'h-8 w-8' : 'h-7 w-7',
              isActive ? 'bg-white/20 text-white' : 'text-slate-400 group-hover:text-white',
            )}
          >
            <Icon className={prominent ? 'h-[17px] w-[17px]' : 'h-4 w-4'} />
          </span>

          <span
            className={cx(
              'min-w-0 flex-1 truncate text-sm',
              isActive ? 'font-semibold' : 'font-medium',
            )}
          >
            {item.label}
          </span>

          {/*
             The count is the point of this slot when there is one: a bare
             dot says "something is here" and makes you open the page to
             find out how much. 99+ so a busy day cannot widen the rail.
          */}
          {badge > 0 ? (
            <span
              // Named by the row it sits on: the same slot now counts
              // pending orders on one row and unanswered chats on another,
              // and a tooltip that says "orders pending" over the WhatsApp
              // count would be worse than none.
              title={`${badge} ${item.badgeNoun ?? 'waiting'}`}
              className={cx(
                'ml-auto grid h-5 min-w-[20px] shrink-0 place-items-center rounded-full px-1.5',
                'text-[11px] font-bold tabular-nums leading-none',
                isActive
                  ? 'bg-amber-500 text-slate-950'
                  : 'bg-amber-400/15 text-amber-300 ring-1 ring-inset ring-amber-400/30',
              )}
            >
              {badge > 99 ? '99+' : badge}
            </span>
          ) : (
            prominent && (
              <span
                className={cx(
                  'h-1.5 w-1.5 rounded-full',
                  isActive ? 'bg-white' : 'bg-transparent',
                )}
              />
            )
          )}
        </>
      )}
    </NavLink>
  )
}

/**
 * How many orders are still waiting to be dealt with.
 *
 * Read off the orders list rather than a bespoke endpoint: that response
 * already carries a status breakdown, so `per_page=1` buys the count for
 * one row of payload instead of a second query the backend would have to
 * grow. Skipped entirely for an account that cannot see orders -- polling
 * a 403 every minute helps nobody.
 */
function usePendingVendors() {
  const query = useQuery({ queryKey: ['admin','supply-pending-vendors'], queryFn: () => get('/admin/supply-pending-vendors'), staleTime: 30_000, refetchInterval: 60_000 })
  const data = query.data?.data ?? query.data ?? {}
  return { count: data.count ?? 0, vendors: data.vendors ?? [], approved: data.approved ?? [], pinResetCount: data.pin_reset_count ?? 0, pinResetVendors: data.pin_reset_vendors ?? [], totalCount: data.total_count ?? ((data.count ?? 0) + (data.pin_reset_count ?? 0)), refetch: query.refetch }
}
function VendorApprovalModal({ vendors, approved = [], pinResetVendors = [], onClose, toast }) {
  const queryClient = useQueryClient()
  const [selected, setSelected] = useState(null)
  const [busy, setBusy] = useState(false)
  const [waLink, setWaLink] = useState('')
  const [newPin, setNewPin] = useState('')
  const setPin = async (vendor) => {
    if (newPin.trim().length < 4) { toast?.error?.('PIN must be at least 4 digits.'); return }
    setBusy(true)
    try {
      const res = await post(`/admin/supply-vendors/${vendor.id}/set-pin`, { pin: newPin.trim() })
      const data = res?.data ?? res ?? {}
      toast?.success?.(data.message || 'New PIN set. Share it personally.')
      if (data.wa_link) setWaLink(data.wa_link)
      setNewPin(''); setSelected(null)
      await queryClient.invalidateQueries({ queryKey: ['admin','supply-pending-vendors'] })
    } catch (e) { toast?.error?.('Could not set PIN. Please try again.') } finally { setBusy(false) }
  }
  const act = async (vendor, action) => {
    if (action === 'reject' && !window.confirm('Reject this vendor registration?')) return
    setBusy(true)
    try {
      const res = await post(`/admin/supply-vendors/${vendor.id}/${action}`)
      const data = res?.data ?? res ?? {}
      toast?.success?.(data.message || (action === 'approve' ? 'Vendor approved.' : 'Vendor rejected.'))
      if (data.wa_link) setWaLink(data.wa_link)
      setSelected(null)
      await queryClient.invalidateQueries({ queryKey: ['admin','supply-pending-vendors'] })
    } catch (e) { toast?.error?.('Action failed. Please try again.') } finally { setBusy(false) }
  }
  const rows = selected ? [['Shop',selected.shop_name],['Owner',selected.owner_name],['Mobile',selected.mobile],['WhatsApp',selected.whatsapp],['District',selected.district],['Thana / Upazila',selected.thana],['Shop address',selected.address],['Status',selected.status],['Registered',selected.registered_at],['PIN reset requested',selected.pin_reset_requested_at],['Orders',selected.orders_count],['Delivered sales','\u09F3'+Number(selected.total_sales||0).toFixed(2)],['Total due','\u09F3'+Number(selected.total_due||0).toFixed(2)]] : []
  return (
    <div className="fixed inset-0 z-[70] flex items-end justify-center bg-slate-950/50 p-0 sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-label="Pending vendor approvals">
      <div className="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl">
        <div className="sticky top-0 flex items-center gap-3 border-b border-slate-100 bg-white px-5 py-4">
          <h2 className="text-base font-extrabold text-slate-900">Vendor notifications ({vendors.length + pinResetVendors.length})</h2>
          <button type="button" onClick={onClose} aria-label="Close" className="ml-auto rounded-lg p-1.5 text-slate-500 hover:bg-slate-100"><X className="h-5 w-5" /></button>
        </div>
        <div className="px-5 py-4">
          {waLink && <a href={waLink} target="_blank" rel="noopener noreferrer" className="mb-4 block rounded-xl bg-emerald-600 px-4 py-3 text-center text-sm font-bold text-white">Send WhatsApp message</a>}
          {!selected && pinResetVendors.length > 0 && (<>
            <h3 className="mb-2 text-sm font-extrabold text-red-700">PIN reset requests ({pinResetVendors.length}) — set new PIN manually</h3>
            {pinResetVendors.map((v) => (
              <button key={'pin-'+v.id} type="button" onClick={() => setSelected(v)} className="mb-3 flex w-full items-center gap-3 rounded-xl border-2 border-red-300 bg-red-50 p-3 text-left hover:border-red-400">
                {v.profile_image ? <img src={v.profile_image} alt="" className="h-12 w-12 rounded-xl object-cover" /> : <span className="grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-red-100 font-black text-red-700">{initials(v.shop_name || '')}</span>}
                <span className="min-w-0 flex-1"><span className="block truncate text-sm font-extrabold text-slate-900">{v.shop_name}</span><span className="block truncate text-xs text-slate-500">{v.owner_name} · {v.mobile} · {v.thana}, {v.district}</span><span className="block text-[11px] text-slate-400">PIN reset requested {v.pin_reset_requested_at}</span></span>
                <span className="rounded-full bg-red-600 px-2 py-1 text-[10px] font-bold text-white">Set PIN</span>
              </button>
            ))}
          </>)}
          {!selected && vendors.length > 0 && <h3 className="mb-2 mt-4 text-sm font-extrabold text-slate-900">Pending vendor approvals ({vendors.length})</h3>}
          {!selected && (vendors.length === 0 ? <p className="py-8 text-center text-sm text-slate-500">No pending vendor registrations.</p> : vendors.map((v) => (
            <button key={v.id} type="button" onClick={() => setSelected(v)} className="mb-3 flex w-full items-center gap-3 rounded-xl border border-slate-200 p-3 text-left hover:border-orange-300 hover:bg-orange-50">
              {v.profile_image ? <img src={v.profile_image} alt="" className="h-12 w-12 rounded-xl object-cover" /> : <span className="grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-orange-100 font-black text-orange-700">{initials(v.shop_name || '')}</span>}
              <span className="min-w-0 flex-1"><span className="block truncate text-sm font-extrabold text-slate-900">{v.shop_name}</span><span className="block truncate text-xs text-slate-500">{v.owner_name} · {v.mobile} · {v.thana}, {v.district}</span><span className="block text-[11px] text-slate-400">Registered {v.registered_at}</span></span>
              <span className="rounded-full bg-amber-100 px-2 py-1 text-[10px] font-bold text-amber-800">Pending</span>
            </button>
          )))}
          {!selected && approved.length > 0 && (<>
            <h3 className="mb-2 mt-5 text-sm font-extrabold text-slate-900">Approved vendors — resend approval message</h3>
            {approved.map((v) => (
              <div key={v.id} className="mb-3 flex w-full items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3">
                <button type="button" onClick={() => setSelected(v)} className="min-w-0 flex-1 text-left">
                  <span className="block truncate text-sm font-extrabold text-slate-900">{v.shop_name}</span>
                  <span className="block truncate text-xs text-slate-500">{v.owner_name} · {v.mobile} · {v.thana}, {v.district}</span>
                </button>
                {v.wa_approval_link && <a href={v.wa_approval_link} target="_blank" rel="noopener noreferrer" className="shrink-0 rounded-xl bg-emerald-600 px-3 py-2 text-xs font-bold text-white">Send / Resend WhatsApp</a>}
              </div>
            ))}
          </>)}
          {selected && (<>
            <button type="button" onClick={() => setSelected(null)} className="mb-3 text-xs font-bold text-orange-700">← Back to vendor list</button>
            <div className="flex items-center gap-3">{selected.profile_image && <img src={selected.profile_image} alt="" className="h-16 w-16 rounded-2xl object-cover" />}<h3 className="text-lg font-extrabold text-slate-900">{selected.shop_name}</h3></div>
            <dl className="mt-4 divide-y divide-slate-100 rounded-xl border border-slate-200">
              {rows.map(([k,val]) => <div key={k} className="grid grid-cols-[130px_1fr] gap-3 px-4 py-2.5 text-sm"><dt className="font-bold text-slate-500">{k}</dt><dd className="break-words text-slate-800">{val || '—'}</dd></div>)}
            </dl>
            <div className={`mt-4 rounded-xl border-2 p-4 ${selected.pin_reset_requested_at ? 'border-red-300 bg-red-50' : 'border-slate-200'}`}>
              <h4 className="text-sm font-extrabold text-slate-900">Set new PIN manually</h4>
              <p className="mt-1 text-xs text-slate-500">Set the PIN here, then share it with the vendor personally. The PIN is never sent automatically.</p>
              <div className="mt-3 flex gap-2">
                <input type="password" inputMode="numeric" autoComplete="new-password" value={newPin} onChange={(e)=>setNewPin(e.target.value)} placeholder="New PIN (min 4 digits)" className="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2.5 text-sm" />
                <button type="button" disabled={busy} onClick={() => setPin(selected)} className="shrink-0 rounded-lg bg-red-600 px-4 py-2.5 text-sm font-extrabold text-white disabled:opacity-50">Set PIN</button>
              </div>
            </div>
            {selected.status === 'approved' && selected.wa_approval_link ? (
              <a href={selected.wa_approval_link} target="_blank" rel="noopener noreferrer" className="mt-4 block rounded-xl bg-emerald-600 px-4 py-3 text-center text-sm font-bold text-white">Send / Resend approval message on WhatsApp</a>
            ) : (
            <div className="mt-4 flex gap-3">
              <button type="button" disabled={busy} onClick={() => act(selected,'approve')} className="flex-1 rounded-xl bg-gradient-to-r from-orange-600 to-red-600 px-4 py-3 text-sm font-extrabold text-white disabled:opacity-50">Approve vendor</button>
              <button type="button" disabled={busy} onClick={() => act(selected,'reject')} className="flex-1 rounded-xl bg-slate-900 px-4 py-3 text-sm font-extrabold text-white disabled:opacity-50">Reject</button>
            </div>)}
          </>)}
        </div>
      </div>
    </div>
  )
}
function usePendingOrderCount(enabled) {
  const query = useQuery({
    queryKey: ['admin', 'orders', 'pending-count'],
    queryFn: () => get('/admin/orders', { params: { per_page: 1 } }),
    enabled,
    // The sidebar is on screen all day; a stale badge is worse than a
    // cheap refetch, but a tight poll would be noise.
    staleTime: 30_000,
    refetchInterval: 60_000,
  })

  return query.data?.summary?.by_status?.pending?.orders ?? 0
}

/**
 * How many WhatsApp threads are waiting for an answer.
 *
 * Same shape as the pending-order count above, and the same reasoning: the
 * inbox list already totals it, so `per_page=1` buys the number without the
 * backend growing a second endpoint. Not polled at all for an account that
 * cannot open the inbox.
 */
function useUnreadChatCount(enabled) {
  const query = useQuery({
    queryKey: ['admin', 'chat', 'unread-count'],
    queryFn: () => get('/admin/chat/conversations', { params: { per_page: 1 } }),
    enabled,
    staleTime: 15_000,
    refetchInterval: 30_000,
  })

  return query.data?.unread ?? 0
}

/**
 * How many contact-page messages nobody has read yet.
 *
 * The messages list already totals it, so this is the same one-row trick as
 * above. Keyed under the page's own query key, so marking a message read on
 * that page refreshes the badge at once instead of on the next poll.
 */
function useUnreadMessageCount(enabled) {
  const query = useQuery({
    queryKey: ['admin.contact-messages', 'unread-count'],
    queryFn: () => get('/admin/contact-messages', { params: { per_page: 1 } }),
    enabled,
    staleTime: 30_000,
    refetchInterval: 60_000,
  })

  return query.data?.unread ?? 0
}

/**
 * Say so when the unread count goes UP while the console is open.
 *
 * The first reading is the baseline, not news -- otherwise every page load
 * would announce messages the admin already knows about. A count that drops
 * (someone read one) is silent.
 */
function useAnnounceIncrease(count, message) {
  const toast = useToast()
  const previous = useRef(null)

  useEffect(() => {
    if (previous.current !== null && count > previous.current) {
      toast.info(message(count - previous.current))
    }

    previous.current = count
  }, [count])
}

/** Return requests nobody has looked at yet. */
function useNewReturnCount(enabled) {
  const query = useQuery({
    queryKey: ['admin', 'returns', 'new-count'],
    queryFn: () => get('/admin/returns', { params: { per_page: 1, status: 'requested' } }),
    enabled,
    staleTime: 60_000,
    refetchInterval: 120_000,
  })

  return Number(query.data?.counts?.requested ?? 0)
}

function NavSection({ section, visibleItems, pathname, badges, onNavigate }) {
  const Icon = section.icon
  const hasActiveItem = visibleItems.some((item) =>
    item.end ? pathname === item.to : pathname.startsWith(item.to),
  )
  const [open, setOpen] = useState(hasActiveItem)

  useEffect(() => {
    if (hasActiveItem) setOpen(true)
  }, [hasActiveItem])

  if (!section.label) {
    return (
      <div className="space-y-1">
        {visibleItems.map((item) => (
          <NavItem
            key={item.to}
            item={item}
            prominent={Boolean(item.prominent)}
            badge={item.badge ? badges?.[item.badge] : 0}
            onNavigate={onNavigate}
          />
        ))}
      </div>
    )
  }

  /*
   * No rule between groups. Now that a header is built like a nav row, the
   * whole rail is one list, and the gap does the separating: 12px between
   * groups against 2px inside one is difference enough to read.
   */
  return (
    <div>
      {/*
         Built to the same spec as NavItem -- same height, icon tile, text
         size and hover. A group header is a thing you click to get
         somewhere, so it should not be styled as a caption while the rows
         under it are styled as controls.
      */}
      <button
        type="button"
        onClick={() => setOpen((value) => !value)}
        className={cx(
          'group mb-1 flex h-10 w-full items-center gap-3 rounded-lg px-3 text-left transition-colors',
          hasActiveItem
            ? 'text-white'
            : 'text-slate-300 hover:bg-white/[0.06] hover:text-white',
        )}
        aria-expanded={open}
      >
        <span
          className={cx(
            'grid h-7 w-7 shrink-0 place-items-center rounded-md',
            hasActiveItem ? 'text-white' : 'text-slate-400 group-hover:text-white',
          )}
        >
          {Icon ? <Icon className="h-4 w-4" /> : null}
        </span>

        <span
          className={cx(
            'min-w-0 flex-1 truncate text-sm',
            hasActiveItem ? 'font-semibold' : 'font-medium',
          )}
        >
          {section.label}
        </span>

        <ChevronDown
          className={cx(
            'h-4 w-4 shrink-0 text-slate-500 transition-transform group-hover:text-white',
            !open && '-rotate-90',
          )}
          aria-hidden="true"
        />
      </button>

      <div
        className={cx(
          'overflow-hidden transition-[max-height,opacity] duration-200',
          open ? 'max-h-[500px] opacity-100' : 'max-h-0 opacity-0',
        )}
      >
        <div className="space-y-0.5">
          {visibleItems.map((item) => (
            <NavItem
              key={item.to}
              item={item}
              inset
              badge={item.badge ? badges?.[item.badge] : 0}
              onNavigate={onNavigate}
            />
          ))}
        </div>
      </div>
    </div>
  )
}

function Sidebar({ onNavigate }) {
  const can = useAuthStore((state) => state.can)
  const { pathname } = useLocation()

  const pendingOrders = usePendingOrderCount(can('orders.view'))
  const unreadChats = useUnreadChatCount(can('chat.view'))
  const unreadMessages = useUnreadMessageCount(can('contact.view'))
  const newReturns = useNewReturnCount(can('returns.view'))

  useAnnounceIncrease(pendingOrders, (n) =>
    n === 1 ? 'New order received.' : `${n} new orders received.`,
  )

  useAnnounceIncrease(unreadMessages, (n) =>
    n === 1 ? 'New message from the contact page.' : `${n} new messages from the contact page.`,
  )

  const badges = useMemo(
    () => ({ pendingOrders, unreadChats, unreadMessages, newReturns }),
    [pendingOrders, unreadChats, unreadMessages, newReturns],
  )

  const sections = useMemo(
    () =>
      SECTIONS.map((section) => ({
        ...section,
        visibleItems: section.items.filter((item) =>
          Array.isArray(item.can) ? item.can.some((name) => can(name)) : can(item.can),
        ),
      })).filter((section) => section.visibleItems.length),
    [can],
  )

  return (
    <nav className="space-y-3 px-3 py-4">
      {sections.map((section, index) => (
        <NavSection
          key={section.label ?? `primary-${index}`}
          section={section}
          visibleItems={section.visibleItems}
          pathname={pathname}
          badges={badges}
          onNavigate={onNavigate}
        />
      ))}
    </nav>
  )
}

export function AdminLayout() {
  const user = useAuthStore((state) => state.user)
  const logout = useAuthStore((state) => state.logout)
  const navigate = useNavigate()
  const [mobileOpen, setMobileOpen] = useState(false)
  const [accountOpen, setAccountOpen] = useState(false)
  const toast = useToast()
  const { count: pendingVendors, vendors: pendingVendorList, approved: approvedVendorList, pinResetCount, pinResetVendors, totalCount: vendorNotifications } = usePendingVendors()
  const [vendorModalOpen, setVendorModalOpen] = useState(false)
  const [alertDismissed, setAlertDismissed] = useState(() => sessionStorage.getItem('pendingVendorAlertDismissed') === '1')

  const closeMobile = () => setMobileOpen(false)

  return (
    <div className="min-h-screen bg-ink-50">
      {mobileOpen && (
        <button
          type="button"
          aria-label="Close navigation"
          onClick={closeMobile}
          className="fixed inset-0 z-40 bg-slate-950/45 backdrop-blur-[2px] lg:hidden"
        />
      )}

      <aside
        className={cx(
          'fixed inset-y-0 left-0 z-50 flex w-[258px] flex-col bg-navy-950 text-white',
          'border-r border-navy-800/70 shadow-xl transition-transform duration-200',
          'lg:translate-x-0',
          mobileOpen ? 'translate-x-0' : '-translate-x-full',
        )}
      >
        {/* Brand */}
        <div className="flex h-[68px] shrink-0 items-center border-b border-navy-800/70 px-4">
          <NavLink
            to="/admin"
            onClick={closeMobile}
            className="flex min-w-0 items-center gap-3"
          >
            <div className="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-brand-600 text-white">
              <span className="text-sm font-black tracking-tight">U</span>
            </div>

            <div className="min-w-0">
              <p className="truncate text-base font-extrabold tracking-tight text-white">
                Upokoron
              </p>
              <p className="mt-0.5 text-[10px] font-medium uppercase tracking-[0.12em] text-slate-500">
                Admin Console
              </p>
            </div>
          </NavLink>

          <button
            type="button"
            onClick={closeMobile}
            className="ml-auto rounded-lg p-1.5 text-slate-400 hover:bg-white/[0.06] hover:text-white lg:hidden"
            aria-label="Close navigation"
          >
            <X className="h-5 w-5" />
          </button>
        </div>

        {/* Navigation */}
        <div className="min-h-0 flex-1 overflow-y-auto [scrollbar-color:#334155_transparent] [scrollbar-width:thin]">
          <Sidebar onNavigate={closeMobile} />
        </div>

        {/* User */}
        <div className="shrink-0 border-t border-navy-800/70 p-3">
          <div className="flex items-center gap-2.5 rounded-lg px-2 py-2">
            <div className="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-white/10 text-[10px] font-bold text-white">
              {initials(user?.name ?? '')}
            </div>

            <div className="min-w-0 flex-1">
              <p className="truncate text-xs font-semibold text-white">
                {user?.name || 'Administrator'}
              </p>
              <p className="truncate text-[10px] text-slate-500">
                {user?.email ?? user?.phone ?? ''}
              </p>
            </div>

            <button
              type="button"
              onClick={async () => {
                await logout()
                navigate('/admin/login')
              }}
              title="Sign out"
              className="rounded-lg p-2 text-slate-400 hover:bg-white/[0.08] hover:text-white"
            >
              <LogOut className="h-4 w-4" />
            </button>
          </div>
        </div>
      </aside>

      <div className="min-h-screen lg:pl-[258px]">
        <header className="sticky top-0 z-30 flex h-[64px] items-center border-b border-ink-200 bg-white/95 px-4 backdrop-blur lg:px-6">
          <button
            type="button"
            onClick={() => setMobileOpen(true)}
            className="mr-3 rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden"
            aria-label="Open navigation"
          >
            <Menu className="h-5 w-5" />
          </button>

          <div className="flex items-center gap-1.5 sm:gap-2">
            {QUICK_LINKS.map((link) => {
              const Icon = link.icon
              return (
                <a
                  key={link.href}
                  href={link.href}
                  target="_blank"
                  rel="noopener noreferrer"
                  onClick={link.sso ? (e) => openSupplyPanel(e, toast) : undefined}
                  className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-semibold text-slate-600 transition hover:border-brand-200 hover:text-brand-600 sm:px-3"
                >
                  <Icon className="h-4 w-4 shrink-0" />
                  <span className="whitespace-nowrap">{link.label}</span>{link.sso && vendorNotifications>0 && <span className="rounded-full bg-red-600 px-1.5 text-[10px] font-bold text-white">{vendorNotifications}</span>}
                  <ExternalLink className="hidden h-3.5 w-3.5 shrink-0 sm:block" />
                </a>
              )
            })}
          </div>

          <button type="button" title="Vendor notifications" onClick={()=>setVendorModalOpen(true)} className="relative ml-auto rounded-lg p-2 text-slate-600 hover:bg-orange-50 hover:text-orange-600">
            <Bell className={vendorNotifications>0 ? 'h-5 w-5 animate-[bellshake_1s_ease-in-out_infinite] origin-top text-orange-600' : 'h-5 w-5'} />
            {vendorNotifications>0 && <span className="absolute -right-0.5 -top-0.5 rounded-full bg-red-600 px-1 text-[10px] font-bold text-white">{vendorNotifications}</span>}
            <style>{`@keyframes bellshake{0%,100%{transform:rotate(0)}20%{transform:rotate(14deg)}40%{transform:rotate(-12deg)}60%{transform:rotate(8deg)}80%{transform:rotate(-6deg)}}`}</style>
          </button>
          <div className="relative">
            <button
              type="button"
              onClick={() => setAccountOpen((value) => !value)}
              className="flex items-center gap-2 rounded-lg px-2 py-1.5 hover:bg-slate-50"
              aria-expanded={accountOpen}
              aria-haspopup="menu"
            >
              <div className="grid h-8 w-8 place-items-center rounded-lg bg-slate-100 text-[10px] font-bold text-slate-700">
                {initials(user?.name ?? '')}
              </div>

              <div className="hidden text-left md:block">
                <p className="max-w-[150px] truncate text-xs font-semibold text-slate-800">
                  {user?.name || 'Administrator'}
                </p>
                <p className="text-[10px] text-slate-400">Administrator</p>
              </div>

              <ChevronDown
                className={cx(
                  'h-3.5 w-3.5 text-slate-400 transition-transform',
                  accountOpen && 'rotate-180',
                )}
              />
            </button>

            {accountOpen && (
              <div className="absolute right-0 mt-2 w-56 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-xl">
                <div className="border-b border-slate-100 px-4 py-3">
                  <p className="truncate text-xs font-semibold text-slate-800">
                    {user?.name || 'Administrator'}
                  </p>
                  <p className="mt-0.5 truncate text-[10px] text-slate-400">
                    {user?.email ?? user?.phone ?? ''}
                  </p>
                </div>

                <button
                  type="button"
                  onClick={async () => {
                    await logout()
                    navigate('/admin/login')
                  }}
                  className="flex w-full items-center gap-2 px-4 py-2.5 text-left text-xs font-semibold text-slate-600 hover:bg-rose-50 hover:text-rose-700"
                >
                  <LogOut className="h-4 w-4" />
                  Sign out
                </button>
              </div>
            )}
          </div>
        </header>

        {vendorNotifications>0 && !alertDismissed && (
          <div className="mx-4 mt-4 flex flex-wrap items-center gap-3 rounded-xl border-2 border-red-500 bg-gradient-to-r from-orange-600 to-red-600 px-4 py-3 text-white shadow-lg lg:mx-6">
            <p className="text-sm font-extrabold">🔔 {pendingVendors>0 && `${pendingVendors} vendor registration pending approval`}{pendingVendors>0 && pinResetCount>0 && ' · '}{pinResetCount>0 && `${pinResetCount} PIN reset request`}</p>
            <button type="button" onClick={()=>setVendorModalOpen(true)} className="rounded-lg bg-white px-3 py-1.5 text-xs font-bold text-red-700">Review</button><button type="button" aria-label="Dismiss" onClick={()=>{sessionStorage.setItem('pendingVendorAlertDismissed','1');setAlertDismissed(true)}} className="ml-auto rounded-lg p-1 hover:bg-white/20"><X className="h-4 w-4" /></button>
          </div>
        )}
        {vendorModalOpen && <VendorApprovalModal vendors={pendingVendorList} approved={approvedVendorList} pinResetVendors={pinResetVendors} onClose={()=>setVendorModalOpen(false)} toast={toast} />}
        <main className="min-w-0 p-4 lg:p-6">
          <Outlet />
        </main>
      </div>
    </div>
  )
}