import { useCallback, useEffect, useState } from 'react'
import { api } from '../../lib/api'

/* Shared by the wholesale panel (TradePages.jsx) and the reseller panel
 * (ResellerPanel.jsx) so the two separate panels never fork their data
 * loading or input styling. */

export const inputCls =
  'w-full rounded-lg border border-ink-200 bg-white px-3 py-2 text-sm text-ink-900 outline-none focus:border-brand-500'

export function useApi(path, deps = []) {
  const [state, setState] = useState({ loading: true, data: null, error: null })
  const load = useCallback(() => {
    let alive = true
    setState((s) => ({ ...s, loading: true }))
    api
      .get(path)
      .then((r) => alive && setState({ loading: false, data: r.data, error: null }))
      .catch((e) => alive && setState({ loading: false, data: null, error: e }))
    return () => {
      alive = false
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps)
  useEffect(load, [load])
  return { ...state, reload: load }
}
