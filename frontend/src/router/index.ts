import { createRouter, createWebHistory, type RouteComponent, type RouteRecordRaw } from 'vue-router'
import { setUnauthenticatedHandler } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import AppLayout from '@/layouts/AppLayout.vue'
import AuthLayout from '@/layouts/AuthLayout.vue'

declare module 'vue-router' {
  interface RouteMeta {
    guest?: boolean
    title?: string
    admin?: boolean
  }
}

/** Guest-only page rendered inside the split-screen auth layout. */
function authRoute(path: string, name: string, component: RouteComponent, title: string): RouteRecordRaw {
  return { path, component: AuthLayout, meta: { guest: true }, children: [{ path: '', name, component, meta: { guest: true, title } }] }
}

const router = createRouter({
  history: createWebHistory(),
  scrollBehavior: (_to, _from, saved) => saved ?? { top: 0 },
  routes: [
    authRoute('/login', 'login', () => import('@/views/auth/LoginView.vue'), 'auth.loginTitle'),
    authRoute('/register', 'register', () => import('@/views/auth/RegisterView.vue'), 'auth.registerTitle'),
    authRoute('/forgot-password', 'forgot-password', () => import('@/views/auth/ForgotPasswordView.vue'), 'auth.forgotTitle'),
    authRoute('/reset-password', 'reset-password', () => import('@/views/auth/ResetPasswordView.vue'), 'auth.resetTitle'),
    {
      path: '/',
      component: AppLayout,
      children: [
        { path: '', name: 'dashboard', component: () => import('@/views/DashboardView.vue'), meta: { title: 'nav.dashboard' } },
        { path: 'tools', name: 'tools', component: () => import('@/views/ToolsView.vue'), meta: { title: 'nav.tools' } },
        { path: 'tools/:slug', name: 'tool', component: () => import('@/views/ToolView.vue'), props: true, meta: { title: 'nav.tools' } },
        { path: 'documents', name: 'documents', component: () => import('@/views/DocumentsView.vue'), props: { mode: 'all' }, meta: { title: 'nav.documents' } },
        { path: 'recent', name: 'recent', component: () => import('@/views/DocumentsView.vue'), props: { mode: 'recent' }, meta: { title: 'nav.recent' } },
        { path: 'favorites', name: 'favorites', component: () => import('@/views/DocumentsView.vue'), props: { mode: 'favorites' }, meta: { title: 'nav.favorites' } },
        { path: 'trash', name: 'trash', component: () => import('@/views/DocumentsView.vue'), props: { mode: 'trash' }, meta: { title: 'nav.trash' } },
        { path: 'documents/:id', name: 'document', component: () => import('@/views/DocumentViewerView.vue'), props: true },
        { path: 'edit/:id', name: 'editor', component: () => import('@/views/EditorView.vue'), props: true, meta: { title: 'editor.title' } },
        { path: 'forms/:id', name: 'forms', component: () => import('@/views/FormsView.vue'), props: true, meta: { title: 'forms.title' } },
        { path: 'shared', name: 'shared', component: () => import('@/views/ComingSoonView.vue'), props: { feature: 'shared' }, meta: { title: 'nav.shared' } },
        { path: 'history', name: 'history', component: () => import('@/views/HistoryView.vue'), meta: { title: 'nav.history' } },
        { path: 'workflows', name: 'workflows', component: () => import('@/views/WorkflowsView.vue'), meta: { title: 'nav.workflows' } },
        { path: 'admin', name: 'admin', component: () => import('@/views/AdminView.vue'), meta: { title: 'nav.admin', admin: true } },
        { path: 'settings', name: 'settings', component: () => import('@/views/SettingsView.vue'), meta: { title: 'nav.settings' } },
        { path: ':pathMatch(.*)*', name: 'not-found', component: () => import('@/views/NotFoundView.vue') },
      ],
    },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()
  if (!auth.checked) await auth.fetchUser()

  const guestOnly = to.matched.some((r) => r.meta.guest)
  if (!guestOnly && !auth.isAuthenticated) {
    return { name: 'login', query: to.fullPath !== '/' ? { redirect: to.fullPath } : {} }
  }
  if (guestOnly && auth.isAuthenticated) {
    return { name: 'dashboard' }
  }
  if (to.matched.some((record) => record.meta.admin) && auth.user?.role !== 'admin') {
    return { name: 'dashboard' }
  }
})

setUnauthenticatedHandler(() => {
  const auth = useAuthStore()
  if (!auth.isAuthenticated) return
  auth.clear()
  const current = router.currentRoute.value
  void router.push({ name: 'login', query: { redirect: current.fullPath } })
})

export default router
