import { describe, it, expect, vi, beforeEach } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import type { User } from '../types/auth'

const mockGetCurrentUser = vi.fn()
vi.mock('../api/authApi', () => ({
  getCsrfCookie: vi.fn(),
  register: vi.fn(),
  login: vi.fn(),
  logout: vi.fn(),
  getCurrentUser: () => mockGetCurrentUser(),
}))

import { useAuthStore } from '../model/authStore'

const loggedInUser = { id: 1, name: 'テストユーザー', email: 'test@example.com' } as User

describe('authStore checkAuth', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    setActivePinia(createPinia())
  })

  it('userを保持していてもサーバーに確認し、取得したユーザーで更新すること', async () => {
    const authStore = useAuthStore()
    authStore.user = loggedInUser
    mockGetCurrentUser.mockResolvedValue({ ...loggedInUser, name: '変更後の名前' })

    await authStore.checkAuth()

    expect(mockGetCurrentUser).toHaveBeenCalledTimes(1)
    expect(authStore.user?.name).toBe('変更後の名前')
    expect(authStore.isAuthenticated).toBe(true)
  })

  it('userを保持していても、サーバーで確認できなければ未認証になること', async () => {
    const authStore = useAuthStore()
    authStore.user = loggedInUser
    mockGetCurrentUser.mockRejectedValue(new Error('Unauthenticated'))

    await authStore.checkAuth()

    expect(authStore.user).toBeNull()
    expect(authStore.isAuthenticated).toBe(false)
    expect(authStore.isLoading).toBe(false)
  })
})
