import { describe, it, expect, vi, beforeEach } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import type { User } from '@/entities/auth/types/auth'

const mockGetCurrentUser = vi.fn()
vi.mock('@/entities/auth/api/authApi', () => ({
  getCsrfCookie: vi.fn(),
  register: vi.fn(),
  login: vi.fn(),
  logout: vi.fn(),
  getCurrentUser: () => mockGetCurrentUser(),
}))

const loggedInUser = { id: 1, name: 'テストユーザー', email: 'test@example.com' } as User

describe('router 認証確認ガード', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    // routerは現在地を保持するため、テストごとに作り直す
    vi.resetModules()
    window.history.replaceState(null, '', '/')
    setActivePinia(createPinia())
  })

  async function navigate(to: string | { name: string }) {
    const { default: router } = await import('../index')
    await router.push(to)
    return router.currentRoute.value.name
  }

  it('未認証で認証必須の画面へ移動すると、1回の確認でログイン画面へリダイレクトすること', async () => {
    mockGetCurrentUser.mockRejectedValue(new Error('Unauthenticated'))

    expect(await navigate('/about')).toBe('auth.login')
    expect(mockGetCurrentUser).toHaveBeenCalledTimes(1)
  })

  it('認証済みでゲスト専用の画面へ移動すると、1回の確認でaboutへリダイレクトすること', async () => {
    mockGetCurrentUser.mockResolvedValue(loggedInUser)

    expect(await navigate({ name: 'auth.login' })).toBe('about')
    expect(mockGetCurrentUser).toHaveBeenCalledTimes(1)
  })

  it('存在しないURLからwelcomeへリダイレクトする場合も、認証を確認すること', async () => {
    mockGetCurrentUser.mockResolvedValue(loggedInUser)

    expect(await navigate('/not-exist')).toBe('welcome')
    expect(mockGetCurrentUser).toHaveBeenCalledTimes(1)
  })
})
