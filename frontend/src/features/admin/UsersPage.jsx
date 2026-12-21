import { useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { Eye, Plus, Users, X } from 'lucide-react'
import { useQuery } from '@tanstack/react-query'
import { get } from '../../lib/api'
import { useList, useWrite } from './useResource'
import { dateTime, initials } from '../../lib/format'
import { useAuthStore } from '../../stores/authStore'
import {
  Badge,
  Button,
  Card,
  CardHeader,
  EmptyState,
  ErrorState,
  Field,
  Pagination,
  Spinner,
  TableWrap,
  Td,
  Th,
} from '../../components/ui'

export default function UsersPage() {
  const can = useAuthStore((state) => state.can)
  const currentUser = useAuthStore((state) => state.user)
  const [page, setPage] = useState(1)
  const [roleFilter, setRoleFilter] = useState('')
  const [viewUser, setViewUser] = useState(null)

  /*
   * Whether the create form is open lives in the URL, not in state, so
   * "Add new user" in the menu is an ordinary link -- and the back button
   * closes the form instead of leaving the screen.
   */
  const { pathname } = useLocation()
  const navigate = useNavigate()

  const creating = pathname.endsWith('/new')
  const setCreating = (open) => navigate(open ? '/admin/users/new' : '/admin/users')

  const query = useList('admin.users', '/admin/users', { page, role: roleFilter || undefined })
  const write = useWrite('admin.users', { onSuccess: () => navigate('/admin/users') })

  const roles = useQuery({
    queryKey: ['admin', 'roles', 'options'],
    queryFn: () => get('/admin/roles'),
  })

  const users = query.data?.data ?? []

  const submit = (event) => {
    event.preventDefault()
    const data = new FormData(event.currentTarget)

    write.mutate({
      url: '/admin/users',
      body: {
        name: data.get('name'),
        email: data.get('email') || null,
        phone: data.get('phone') || null,
        password: data.get('password'),
        password_confirmation: data.get('password_confirmation'),
        roles: data.getAll('roles'),
      },
    })
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-semibold text-ink-900">Users</h1>
          <p className="mt-0.5 text-sm text-ink-500">
            You can only grant roles whose permissions you already hold yourself.
          </p>
        </div>

        {can('users.manage') && !creating && (
          <Button onClick={() => setCreating(true)}>
            <Plus className="h-4 w-4" aria-hidden="true" />
            New user
          </Button>
        )}
      </div>

      <div className="flex flex-wrap gap-2">
        {[['', 'All'], ['admin', 'Admin'], ['customer', 'Customer'], ['vendor', 'Vendor']].map(([value, label]) => (
          <button key={label} type="button" onClick={() => { setRoleFilter(value); setPage(1) }}
            className={`rounded-full px-4 py-1.5 text-sm font-medium ${roleFilter === value ? 'bg-brand-600 text-white' : 'bg-white text-ink-600 border border-ink-200'}`}>
            {label}
          </button>
        ))}
      </div>

      {creating && (
        <Card>
          <CardHeader title="New user" />
          <form onSubmit={submit} className="grid gap-4 p-4 sm:grid-cols-2">
            <Field label="Full name" name="name" required />
            <Field label="Email" name="email" type="email" />
            <Field label="Mobile number" name="phone" placeholder="01712345678" />
            <div />
            <Field label="Password" name="password" type="password" required />
            <Field label="Confirm password" name="password_confirmation" type="password" required />

            <fieldset className="sm:col-span-2">
              <legend className="mb-2 text-sm font-medium text-ink-800">Roles</legend>
              <div className="flex flex-wrap gap-3">
                {(roles.data?.data ?? []).map((role) => (
                  <label key={role.id} className="flex items-center gap-2 text-sm text-ink-700">
                    <input type="checkbox" name="roles" value={role.name} className="h-4 w-4 rounded border-ink-300" />
                    {role.name}
                  </label>
                ))}
              </div>
            </fieldset>

            <div className="flex gap-2 sm:col-span-2">
              <Button type="submit" loading={write.isPending}>
                Create user
              </Button>
              <Button variant="secondary" onClick={() => setCreating(false)}>
                Cancel
              </Button>
            </div>
          </form>
        </Card>
      )}

      {query.isError && <ErrorState error={query.error} onRetry={query.refetch} />}

      {query.isLoading ? (
        <div className="grid place-items-center py-16">
          <Spinner />
        </div>
      ) : query.isError ? null : users.length === 0 ? (
        <EmptyState icon={Users} title="No users" />
      ) : (
        <>
          <TableWrap fit>
            <thead>
              <tr>
                <Th>Name</Th>
                <Th>Contact</Th>
                <Th>Roles</Th>
                <Th>Last seen</Th>
                <Th>Status</Th>
                <Th className="text-right">Actions</Th>
              </tr>
            </thead>
            <tbody>
              {users.map((user) => (
                <tr key={user.id} className="hover:bg-ink-50">
                  <Td>
                    <div className="flex items-center gap-2.5">
                      {(user.avatar || user.supply_vendor?.profile_image) ? <img src={user.avatar || user.supply_vendor.profile_image} alt="" className="h-10 w-10 shrink-0 rounded-full object-cover" /> : <span className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-brand-100 text-xs font-semibold text-brand-800">{initials(user.name)}</span>}
                      <button type="button" onClick={() => setViewUser(user)} className="text-left font-medium text-ink-900 hover:text-brand-700 hover:underline">{user.name}</button>
                      {user.id === currentUser?.id && <Badge tone="brand">You</Badge>}
                      {user.supply_vendor && <span className="block text-xs text-ink-400">{user.supply_vendor.shop_name}{user.supply_vendor.district ? ` · ${user.supply_vendor.district}` : ''}</span>}
                    </div>
                  </Td>
                  <Td className="text-ink-600">
                    {user.email ?? '—'}
                    {user.phone && <span className="block text-xs text-ink-400">{user.phone}</span>}
                  </Td>
                  <Td>
                    <div className="flex flex-wrap gap-1">
                      {(user.roles ?? []).map((role) => (
                        <Badge key={role} tone={role === 'owner' ? 'accent' : 'neutral'}>
                          {role}
                        </Badge>
                      ))}
                    </div>
                  </Td>
                  <Td className="text-xs text-ink-500">{dateTime(user.last_login_at)}</Td>
                  <Td>
                    <Badge tone={user.is_active ? 'success' : 'danger'}>
                      {user.is_active ? 'Active' : 'Disabled'}
                    </Badge>
                  </Td>
                  <Td className="whitespace-nowrap text-right">
                    <div className="inline-flex items-center justify-end gap-2">
                      <button type="button" onClick={() => setViewUser(user)} className="inline-flex items-center gap-1.5 rounded-lg border border-ink-200 bg-white px-3 py-1.5 text-sm font-medium text-ink-700 transition hover:border-brand-300 hover:text-brand-700"><Eye className="h-4 w-4" />View</button>
                      {can('users.manage') && user.id !== currentUser?.id && (
                        <button
                          type="button"
                          onClick={() => {
                            if (window.confirm(`Remove ${user.name}? Their sign-in is revoked immediately.`)) {
                              write.mutate({ method: 'delete', url: `/admin/users/${user.id}` })
                            }
                          }}
                          className="inline-flex items-center rounded-lg px-3 py-1.5 text-sm font-medium text-danger-700 transition hover:bg-danger-50"
                        >
                          Remove
                        </button>
                      )}
                    </div>
                  </Td>
                </tr>
              ))}
            </tbody>
          </TableWrap>

          <Pagination meta={query.data?.meta} onPage={setPage} />
        </>
      )}
      {viewUser && (
        <div className="fixed inset-0 z-[70] flex items-end justify-center bg-slate-950/50 sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-label="User profile">
          <div className="max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl">
            <div className="sticky top-0 flex items-center gap-3 border-b border-slate-100 bg-white px-5 py-4">
              <h2 className="text-base font-extrabold text-slate-900">Profile details</h2>
              <button type="button" onClick={() => setViewUser(null)} aria-label="Close" className="ml-auto rounded-lg p-1.5 text-slate-500 hover:bg-slate-100"><X className="h-5 w-5" /></button>
            </div>
            <div className="px-5 py-4">
              <div className="flex items-center gap-3">
                {(viewUser.avatar || viewUser.supply_vendor?.profile_image) ? <img src={viewUser.avatar || viewUser.supply_vendor.profile_image} alt="" className="h-20 w-20 rounded-2xl object-cover" /> : <span className="grid h-20 w-20 place-items-center rounded-2xl bg-brand-100 text-xl font-bold text-brand-800">{initials(viewUser.name)}</span>}
                <div><h3 className="text-lg font-extrabold text-slate-900">{viewUser.name}</h3><p className="text-sm text-slate-500">{(viewUser.roles ?? []).join(', ')}</p></div>
              </div>
              <dl className="mt-4 divide-y divide-slate-100 rounded-xl border border-slate-200">
                {[['Email',viewUser.email],['Phone',viewUser.phone],['Status',viewUser.is_active?'Active':'Disabled'],['Last seen',dateTime(viewUser.last_login_at)],['Joined',dateTime(viewUser.created_at)], ...(viewUser.supply_vendor ? [['Shop',viewUser.supply_vendor.shop_name],['Owner',viewUser.supply_vendor.owner_name],['Mobile',viewUser.supply_vendor.mobile],['WhatsApp',viewUser.supply_vendor.whatsapp],['District',viewUser.supply_vendor.district],['Thana / Upazila',viewUser.supply_vendor.thana],['Shop address',viewUser.supply_vendor.address],['Vendor status',viewUser.supply_vendor.status],['Registered',viewUser.supply_vendor.registered_at]] : [])].map(([k,val]) => <div key={k} className="grid grid-cols-[130px_1fr] gap-3 px-4 py-2.5 text-sm"><dt className="font-bold text-slate-500">{k}</dt><dd className="break-words text-slate-800">{val || '—'}</dd></div>)}
              </dl>
              {viewUser.supply_vendor?.wa_approval_link && <a href={viewUser.supply_vendor.wa_approval_link} target="_blank" rel="noopener noreferrer" className="mt-4 block rounded-xl bg-emerald-600 px-4 py-3 text-center text-sm font-bold text-white">Send / Resend approval message on WhatsApp</a>}
            </div>
          </div>
        </div>
      )}

    </div>
  )
}