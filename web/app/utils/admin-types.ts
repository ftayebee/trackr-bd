import type { Role } from './types'

export interface AdminUser {
  id: number
  name: string
  email: string
  is_admin: boolean
  two_factor_enabled: boolean
  disabled_at: string | null
  disabled_reason: string | null
  last_login_at: string | null
  created_at: string
  workspaces?: { id: string, name: string, role: Role }[]
}
