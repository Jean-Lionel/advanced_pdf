import { createRouter, createWebHistory, type RouteComponent, type RouteRecordRaw } from 'vue-router'
import { setUnauthenticatedHandler } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { i18n } from '@/i18n'
import AuthLayout from '@/layouts/AuthLayout.vue'
import PublicLayout from '@/layouts/PublicLayout.vue'
import WorkspaceLayout from '@/layouts/WorkspaceLayout.vue'
import { useUiStore } from '@/stores/ui'

declare module 'vue-router' {
  interface RouteMeta {
    guest?: boolean
    /** Who may open the page besides members: anyone, or visitors who already brought a file. */
    access?: 'public' | 'session'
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
      component: PublicLayout,
      children: [{ path: '', name: 'home', component: () => import('@/views/HomeView.vue'), meta: { access: 'public' } }],
    },
    {
      path: '/',
      component: WorkspaceLayout,
      children: [
        { path: 'dashboard', name: 'dashboard', component: () => import('@/views/DashboardView.vue'), meta: { title: 'nav.dashboard' } },
        { path: 'tools', name: 'tools', component: () => import('@/views/ToolsView.vue'), meta: { title: 'nav.tools', access: 'public' } },
        { path: 'tools/:slug', name: 'tool', component: () => import('@/views/ToolView.vue'), props: true, meta: { title: 'nav.tools', access: 'public' } },
        { path: 'documents', name: 'documents', component: () => import('@/views/DocumentsView.vue'), props: { mode: 'all' }, meta: { title: 'nav.documents' } },
        { path: 'recent', name: 'recent', component: () => import('@/views/DocumentsView.vue'), props: { mode: 'recent' }, meta: { title: 'nav.recent' } },
        { path: 'favorites', name: 'favorites', component: () => import('@/views/DocumentsView.vue'), props: { mode: 'favorites' }, meta: { title: 'nav.favorites' } },
        { path: 'trash', name: 'trash', component: () => import('@/views/DocumentsView.vue'), props: { mode: 'trash' }, meta: { title: 'nav.trash' } },
        { path: 'documents/:id', name: 'document', component: () => import('@/views/DocumentViewerView.vue'), props: true, meta: { access: 'session' } },
        { path: 'edit/:id', name: 'editor', component: () => import('@/views/EditorView.vue'), props: true, meta: { title: 'editor.title', access: 'session' } },
        { path: 'forms/:id', name: 'forms', component: () => import('@/views/FormsView.vue'), props: true, meta: { title: 'forms.title', access: 'session' } },
        { path: 'shared', name: 'shared', component: () => import('@/views/ComingSoonView.vue'), props: { feature: 'shared' }, meta: { title: 'nav.shared' } },
        { path: 'history', name: 'history', component: () => import('@/views/HistoryView.vue'), meta: { title: 'nav.history' } },
        { path: 'workflows', name: 'workflows', component: () => import('@/views/WorkflowsView.vue'), meta: { title: 'nav.workflows' } },
        { path: 'admin', name: 'admin', component: () => import('@/views/AdminView.vue'), meta: { title: 'nav.admin', admin: true } },
        { path: 'settings', name: 'settings', component: () => import('@/views/SettingsView.vue'), meta: { title: 'nav.settings' } },
        { path: ':pathMatch(.*)*', name: 'not-found', component: () => import('@/views/NotFoundView.vue'), meta: { access: 'public' } },
      ],
    },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()
  if (!auth.checked) await auth.fetchUser()

  const guestOnly = to.matched.some((r) => r.meta.guest)
  if ((guestOnly || to.name === 'home') && auth.isMember) {
    return { name: 'dashboard' }
  }
  if (!guestOnly && !auth.isMember) {
    const access = to.meta.access
    if (access === 'public' || (access === 'session' && auth.isGuest)) return
    // Visitors have no document library: "back to my documents" leads to the tools.
    if (auth.isGuest && to.name === 'documents') return { name: 'tools' }
    return { name: 'login', query: { redirect: to.fullPath } }
  }
  if (to.matched.some((record) => record.meta.admin) && auth.user?.role !== 'admin') {
    return { name: 'dashboard' }
  }
})

setUnauthenticatedHandler(() => {
  const auth = useAuthStore()
  if (!auth.isAuthenticated) return
  const wasGuest = auth.isGuest
  auth.clear()
  if (wasGuest) {
    useUiStore().toast(i18n.global.t('guest.expired'), 'info')
    void router.push({ name: 'home' })
    return
  }
  const current = router.currentRoute.value
  void router.push({ name: 'login', query: { redirect: current.fullPath } })
})

export default router
