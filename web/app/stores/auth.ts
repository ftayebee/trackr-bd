import { defineStore } from 'pinia'
import type { Role, User, Workspace } from '~/utils/types'

export const useAuth = defineStore('auth', {
  state: () => ({
    user: null as User | null,
    workspaces: [] as Workspace[],
    loaded: false,
  }),

  getters: {
    workspace(state): Workspace | null {
      return state.workspaces.find(w => w.id === state.user?.current_workspace_id) ?? state.workspaces[0] ?? null
    },
    role(): Role | null {
      return this.workspace?.role ?? null
    },
    canManageInfra(): boolean {
      return ['owner', 'admin', 'developer'].includes(this.role ?? '')
    },
    canManageBilling(): boolean {
      return ['owner', 'billing'].includes(this.role ?? '')
    },
    canManageMembers(): boolean {
      return ['owner', 'admin'].includes(this.role ?? '')
    },
  },

  actions: {
    async fetchMe() {
      try {
        const me = await api<{ user: User, workspaces: { data?: Workspace[] } | Workspace[] }>('/api/v1/me')
        this.user = me.user
        this.workspaces = Array.isArray(me.workspaces) ? me.workspaces : (me.workspaces.data ?? [])
      } catch (e: any) {
        if (e?.status !== 401) throw e
        this.user = null
        this.workspaces = []
      } finally {
        this.loaded = true
      }
      return this.user
    },

    /** Returns 'two_factor' when the account needs a second factor. */
    async login(email: string, password: string, remember = true): Promise<'ok' | 'two_factor'> {
      await ensureCsrf(true)
      const res = await api<{ two_factor: boolean }>('/auth/login', { method: 'POST', body: { email, password, remember } })
      if (res?.two_factor) return 'two_factor'
      await ensureCsrf(true) // session id rotated on login
      await this.fetchMe()
      return 'ok'
    },

    async twoFactorChallenge(payload: { code?: string, recovery_code?: string }) {
      await api('/auth/two-factor-challenge', { method: 'POST', body: payload })
      await ensureCsrf(true)
      await this.fetchMe()
    },

    async register(body: {
      name: string, email: string, password: string, password_confirmation: string
      plan?: string, interval?: string, currency?: string
      /** Optional mobile number (a code is texted to confirm it) and the two consent boxes. */
      phone?: string | null, marketing_opt_in?: boolean, sms_opt_in?: boolean
    }) {
      await ensureCsrf(true)
      await api('/auth/register', { method: 'POST', body })
      await ensureCsrf(true)
      await this.fetchMe()
    },

    async logout() {
      try { await api('/auth/logout', { method: 'POST' }) } catch {}
      this.user = null
      this.workspaces = []
      await navigateTo('/login')
    },

    async switchWorkspace(id: string) {
      await api(`/api/v1/workspaces/${id}/switch`, { method: 'POST' })
      if (this.user) this.user.current_workspace_id = id
    },
  },
})
