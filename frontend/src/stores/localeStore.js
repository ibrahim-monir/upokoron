import { create } from 'zustand'
import { persist } from 'zustand/middleware'

/*
 * The storefront's display language. English by default, with Bangla
 * one click away in the header. Persisted per device, the same way the wishlist is: there is no
 * account-level preference to hang it on.
 */
export const useLocaleStore = create(
  persist(
    (set, storeGet) => ({
      locale: 'en',

      toggle() {
        set({ locale: storeGet().locale === 'bn' ? 'en' : 'bn' })
      },

      setLocale(locale) {
        set({ locale })
      },
    }),
    { name: 'upokoron.locale' },
  ),
)
