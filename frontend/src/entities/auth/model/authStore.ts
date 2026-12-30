import { ref, computed } from 'vue'
import { defineStore } from 'pinia'
import type { User, LoginCredentials, RegisterCredentials } from '../types/auth'
import {
  getCsrfCookie,
  register as apiRegister,
  login as apiLogin,
  logout as apiLogout,
  getCurrentUser,
} from '../api/authApi'

export const useAuthStore = defineStore('auth', () => {
  const user = ref<User | null>(null)
  const isLoading = ref(false)

  const isAuthenticated = computed(() => !!user.value)

  async function register(credentials: RegisterCredentials) {
    isLoading.value = true
    try {
      await getCsrfCookie()
      user.value = await apiRegister(credentials)
    } finally {
      isLoading.value = false
    }
  }

  async function login(credentials: LoginCredentials) {
    isLoading.value = true
    user.value = null
    try {
      await getCsrfCookie()
      user.value = await apiLogin(credentials)
    } finally {
      isLoading.value = false
    }
  }

  async function logout() {
    try {
      await apiLogout()
    } finally {
      user.value = null
    }
  }

  async function checkAuth() {
    isLoading.value = true
    try {
      // 別タブでのログアウトやセッション切れを検出するため、userを保持していても毎回サーバーに確認する
      user.value = await getCurrentUser()
    } catch {
      user.value = null
    } finally {
      isLoading.value = false
    }
  }

  return { user, isAuthenticated, isLoading, register, login, logout, checkAuth }
})
