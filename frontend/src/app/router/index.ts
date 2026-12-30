import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/entities/auth/model/authStore'
import { AuthUserGuard } from './Guard/AuthUserGuard'
import { GuestUserGuard } from './Guard/GuestUserGuard'
import type { RouteRecordRaw } from 'vue-router'

const authUserGuard = new AuthUserGuard()
const guestUserGuard = new GuestUserGuard()

const routes: RouteRecordRaw[] = [
  {
    path: '/',
    name: 'welcome',
    component: () => import('@/pages/welcome/WelcomeView.vue'),
  },
  ...authUserGuard.accessibleList,
  ...guestUserGuard.accessibleList,
  {
    path: '/:pathMatch(.*)*',
    name: 'not-found',
    redirect: { name: 'welcome' },
  },
]

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
})

router.beforeEach(async (to) => {
  // ガードによるリダイレクトの場合は、リダイレクト元への移動時に確認済みなので省く
  const origin = to.redirectedFrom
  if (origin?.meta.requiresAuth || origin?.meta.guestOnly) return

  await useAuthStore().checkAuth()
})

router.beforeEach(authUserGuard.routeGuard)
router.beforeEach(guestUserGuard.routeGuard)

export default router
