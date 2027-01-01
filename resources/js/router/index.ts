import { cashierMayOpen } from '@/utils/cashierAccess'
import { PURCHASE_TYPES, SALES_TYPES, viewAny } from '@/utils/documentPermissions'
import { createRouter, createWebHistory, START_LOCATION } from 'vue-router'
import type { RouteRecordRaw } from 'vue-router'
import { useAuthStore } from '@/stores/authStore'

declare module 'vue-router' {
  interface RouteMeta {
    layout?: string
    title?: string
    breadcrumb?: string
    adminOnly?: boolean
    permission?: string
    guest?: boolean
    public?: boolean
  }
}

const routes: RouteRecordRaw[] = [
  { path: '/', redirect: '/dashboard' },

  { path: '/landing', component: () => import('../pages/LandingPage.vue'), meta: { guest: true, layout: 'none' } },
  // Readable by anyone, signed in or not.
  { path: '/legal/:doc(cgs|privacy|mentions)', component: () => import('../pages/LegalPage.vue'), meta: { public: true, layout: 'none' } },
  { path: '/login', component: () => import('../pages/auth/Login.vue'), meta: { guest: true } },

  // ── Public registration funnel (central domain) ──────────────────
  { path: '/register', component: () => import('../pages/auth/Register.vue'), meta: { guest: true, layout: 'none' } },
  {
    path: '/register/sent',
    component: () => import('../pages/auth/RegisterSent.vue'),
    meta: { guest: true, layout: 'none' },
  },
  {
    path: '/register/verified',
    component: () => import('../pages/auth/RegisterVerified.vue'),
    meta: { guest: true, layout: 'none' },
  },

  {
    path: '/dashboard',
    component: () => import('../pages/Dashboard.vue'),
    meta: { layout: 'app', title: 'Dashboard', breadcrumb: 'Dashboard' },
  },
  {
    // Joignable meme quand l'abonnement est echu : c'est la seule page qui
    // permet de regulariser, la fermer reviendrait a enfermer le client.
    path: '/abonnement',
    component: () => import('../pages/Subscription.vue'),
    meta: { layout: 'app', title: 'Abonnement', breadcrumb: 'Abonnement' },
  },
  {
    path: '/profile',
    component: () => import('../pages/Profile.vue'),
    meta: { layout: 'app', title: 'Mon Profil', breadcrumb: 'Profil' },
  },
  {
    path: '/products',
    component: () => import('../pages/Products.vue'),
    meta: { layout: 'app', title: 'Products', breadcrumb: 'Products' },
  },
  {
    path: '/products/trashed',
    component: () => import('../pages/ProductsTrashed.vue'),
    meta: { layout: 'app', title: 'Produits supprimés', breadcrumb: 'Corbeille' },
  },
  {
    path: '/categories',
    component: () => import('../pages/Categories.vue'),
    meta: { layout: 'app', title: 'Categories', breadcrumb: 'Categories' },
  },
  {
    path: '/brands',
    component: () => import('../pages/Brands.vue'),
    meta: { layout: 'app', title: 'Brands', breadcrumb: 'Brands' },
  },
  {
    path: '/price-lists',
    component: () => import('../pages/PriceLists.vue'),
    meta: { permission: 'pricing.manage', layout: 'app', title: 'Price Lists', breadcrumb: 'Price Lists' },
  },
  {
    path: '/products/labels',
    component: () => import('../pages/ProductLabels.vue'),
    meta: { layout: 'app', title: 'Étiquettes produits', breadcrumb: 'Étiquettes' },
  },
  {
    path: '/warehouses',
    component: () => import('../pages/Warehouses.vue'),
    meta: { layout: 'app', title: 'Warehouses', breadcrumb: 'Warehouses' },
  },
  {
    path: '/treasury',
    component: () => import('../pages/Treasury.vue'),
    meta: { layout: 'app', title: 'Trésorerie', breadcrumb: 'Trésorerie' },
  },
  {
    path: '/customers',
    component: () => import('../pages/Customers.vue'),
    meta: { layout: 'app', title: 'Customers', breadcrumb: 'Customers' },
  },
  {
    path: '/suppliers',
    component: () => import('../pages/Suppliers.vue'),
    meta: { permission: 'third_partners.view_suppliers', layout: 'app', title: 'Suppliers', breadcrumb: 'Suppliers' },
  },

  // Ventes
  {
    path: '/ventes/documents',
    component: () => import('../pages/ventes/DocumentsVente.vue'),
    meta: { layout: 'app', title: 'Documents de Vente', breadcrumb: 'Documents de Vente' },
  },
  {
    path: '/ventes/documents/create',
    component: () => import('../pages/ventes/DocumentCreateVente.vue'),
    meta: { layout: 'app', title: 'Nouveau Document Vente', breadcrumb: 'Nouveau' },
  },
  {
    path: '/ventes/documents/:id/edit',
    component: () => import('../pages/ventes/DocumentEditVente.vue'),
    meta: { layout: 'app', title: 'Modifier Document Vente', breadcrumb: 'Modifier' },
  },
  {
    path: '/ventes/documents/:id',
    component: () => import('../pages/ventes/DocumentVenteShow.vue'),
    meta: { layout: 'app', title: 'Document', breadcrumb: 'Détail' },
  },
  {
    path: '/ventes/relances',
    component: () => import('../pages/ventes/RelancesPaiement.vue'),
    meta: { layout: 'app', title: 'Relances de paiement', breadcrumb: 'Relances' },
  },
  {
    path: '/ventes/messagerie',
    component: () => import('../pages/ventes/OrderMessaging.vue'),
    meta: { layout: 'app', title: 'Messagerie commandes', breadcrumb: 'Messagerie' },
  },

  // Stock

  {
    path: '/stock/inventaire',
    component: () => import('../pages/stock/Inventaire.vue'),
    meta: { layout: 'app', title: 'Inventaire', breadcrumb: 'Inventaire' },
  },
  {
    path: '/stock/mouvements',
    component: () => import('../pages/stock/MouvementsStock.vue'),
    meta: { layout: 'app', title: 'Mouvements Stock', breadcrumb: 'Mouvements' },
  },
  {
    path: '/stock/documents',
    component: () => import('../pages/stock/DocumentsStock.vue'),
    meta: { layout: 'app', title: 'Documents de Stock', breadcrumb: 'Documents de Stock' },
  },
  {
    path: '/stock/documents/create',
    component: () => import('../pages/stock/DocumentCreateStock.vue'),
    meta: { layout: 'app', title: 'Nouveau Document Stock', breadcrumb: 'Nouveau' },
  },
  {
    path: '/stock/documents/:id',
    component: () => import('../pages/stock/DocumentStockShow.vue'),
    meta: { layout: 'app', title: 'Document Stock', breadcrumb: 'Détail' },
  },
  {
    path: '/stock/documents/:id/edit',
    component: () => import('../pages/stock/DocumentEditStock.vue'),
    meta: { layout: 'app', title: 'Modifier Document Stock', breadcrumb: 'Modifier' },
  },

  // Achats
  {
    path: '/achats/documents',
    component: () => import('../pages/achats/DocumentsAchat.vue'),
    meta: { layout: 'app', title: "Documents d'Achat", breadcrumb: "Documents d'Achat" },
  },
  {
    path: '/achats/documents/create',
    component: () => import('../pages/achats/DocumentCreateAchat.vue'),
    meta: { layout: 'app', title: 'Nouveau Document Achat', breadcrumb: 'Nouveau' },
  },
  {
    path: '/achats/ocr-import',
    component: () => import('../pages/achats/OcrInvoiceImport.vue'),
    meta: { layout: 'app', title: 'Import Facture OCR', breadcrumb: 'Import OCR' },
  },
  {
    path: '/achats/documents/:id/edit',
    component: () => import('../pages/achats/DocumentEditAchat.vue'),
    meta: { layout: 'app', title: 'Modifier Document Achat', breadcrumb: 'Modifier' },
  },
  {
    path: '/achats/documents/:id',
    component: () => import('../pages/achats/DocumentAchatShow.vue'),
    meta: { layout: 'app', title: 'Document', breadcrumb: 'Détail' },
  },

  // Reports (admin, manager)
  {
    path: '/reports',
    component: () => import('../pages/Reports.vue'),
    meta: { permission: 'reports.access', layout: 'app', title: 'Rapports', breadcrumb: 'Rapports' },
  },

  // Storage Gallery
  {
    path: '/storage/gallery',
    component: () => import('../pages/StorageGallery.vue'),
    meta: { layout: 'app', title: 'Galerie Images', breadcrumb: 'Galerie Images' },
  },

  // Marketing & eCom
  {
    path: '/marketing/promotions',
    component: () => import('../pages/marketing/Promotions.vue'),
    meta: { permission: 'marketing.manage', layout: 'app', title: 'Promotions & Bannières', breadcrumb: 'Marketing' },
  },
  {
    path: '/marketing/slides',
    redirect: '/marketing/promotions',
  },

  // POS (module-gated, layout: pos)
  {
    path: '/pos',
    component: () => import('../pages/pos/PosLogin.vue'),
    meta: { layout: 'pos', title: 'Point de Vente' },
  },
  {
    path: '/pos/main',
    component: () => import('../pages/pos/PosMain.vue'),
    meta: { layout: 'pos', title: 'POS' },
  },
  {
    path: '/pos/tickets',
    component: () => import('../pages/pos/PosTickets.vue'),
    meta: { layout: 'pos', title: 'Tickets POS' },
  },
  {
    path: '/pos/close',
    component: () => import('../pages/pos/PosSessionClose.vue'),
    meta: { layout: 'pos', title: 'Fermeture Session' },
  },

  // Settings (admin only)
  // « Settings » du fil d'Ariane et un lien direct pointent sur /settings, qui n'avait aucune page : écran vide.
  { path: '/settings', redirect: '/settings/app' },
  {
    path: '/settings/users',
    component: () => import('../pages/settings/Users.vue'),
    meta: { layout: 'app', title: 'Users', breadcrumb: 'Utilisateurs', adminOnly: true },
  },
  {
    path: '/settings/orchestrateur',
    component: () => import('../pages/agents/Orchestrateur.vue'),
    meta: { layout: 'app', title: 'Orchestrateur', breadcrumb: 'Orchestrateur', adminOnly: true },
  },
  {
    path: '/settings/agents',
    component: () => import('../pages/agents/AgentActivity.vue'),
    meta: { layout: 'app', title: 'Activité des agents', breadcrumb: 'Activité des agents', adminOnly: true },
  },
  {
    path: '/settings/roles',
    component: () => import('../pages/settings/Roles.vue'),
    meta: { layout: 'app', title: 'Rôles & Permissions', breadcrumb: 'Rôles & Permissions', adminOnly: true },
  },
  {
    path: '/settings/structure-incrementors',
    component: () => import('../pages/settings/StructureIncrementors.vue'),
    meta: { layout: 'app', title: 'Structure Incrementors', breadcrumb: 'Numéroteurs Structure', adminOnly: true },
  },
  {
    path: '/settings/document-incrementors',
    component: () => import('../pages/settings/DocumentIncrementors.vue'),
    meta: { layout: 'app', title: 'Document Incrementors', breadcrumb: 'Numéroteurs Document', adminOnly: true },
  },
  {
    path: '/settings/document-templates',
    component: () => import('../pages/settings/DocumentTemplates.vue'),
    meta: {
      layout: 'app',
      title: 'Modèles de documents',
      breadcrumb: 'Modèles de documents',
      adminOnly: true,
    },
  },
  {
    path: '/settings/app',
    component: () => import('../pages/settings/AppSettings.vue'),
    meta: { layout: 'app', title: 'App Settings', breadcrumb: 'Paramètres', adminOnly: true },
  },
  {
    path: '/settings/pos-terminals',
    component: () => import('../pages/settings/PosTerminals.vue'),
    meta: { layout: 'app', title: 'Terminaux POS', breadcrumb: 'Terminaux POS', adminOnly: true },
  },
  {
    path: '/settings/pos-sessions',
    component: () => import('../pages/settings/PosSessions.vue'),
    // Plus adminOnly : valider une caisse est un geste de responsable, et le
    // serveur ouvre deja la route a admin comme a manager.
    meta: { permission: 'pos.supervise', layout: 'app', title: 'Sessions POS', breadcrumb: 'Sessions POS' },
  },
  {
    path: '/settings/bulk-prices',
    component: () => import('../pages/settings/BulkPrices.vue'),
    // Pas adminOnly : reviser un tarif est un geste de gestionnaire, et la
    // route API comme l'ecran sont gardes par `products.update`.
    meta: { layout: 'app', title: 'Révision des prix', breadcrumb: 'Révision des prix' },
  },
  {
    path: '/settings/imports',
    component: () => import('../pages/settings/Imports.vue'),
    meta: { layout: 'app', title: 'Imports', breadcrumb: 'Imports', adminOnly: true },
  },
  {
    path: '/settings/activity-log',
    component: () => import('../pages/settings/ActivityLog.vue'),
    meta: { layout: 'app', title: "Piste d'audit", breadcrumb: "Piste d'audit", adminOnly: true },
  },
  {
    path: '/guides',
    component: () => import('../pages/Guides.vue'),
    meta: { layout: 'app', title: 'Guides', breadcrumb: "Guides d'utilisation" },
  },

  // ── Central Admin (Tenant Management) ────────────────────────────
  {
    path: '/central/tenants',
    component: () => import('../pages/central/TenantList.vue'),
    meta: { layout: 'app', title: 'Gestion Clients', breadcrumb: 'Clients', adminOnly: true },
  },
  {
    path: '/central/plans',
    component: () => import('../pages/central/PlanCatalog.vue'),
    meta: { layout: 'app', title: 'Formules et prix', breadcrumb: 'Formules et prix', adminOnly: true },
  },
  {
    path: '/central/tenants/create',
    component: () => import('../pages/central/TenantCreate.vue'),
    meta: { layout: 'app', title: 'Nouveau Client', breadcrumb: 'Nouveau Client', adminOnly: true },
  },
  {
    path: '/central/tenants/:id',
    component: () => import('../pages/central/TenantShow.vue'),
    meta: { layout: 'app', title: 'Détail Client', breadcrumb: 'Détail', adminOnly: true },
  },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
})

router.beforeEach(async (to, from) => {
  const auth = useAuthStore()

  if (to.meta.public) return undefined

  // ── 1. Auth check ──────────────────────────────────────────────
  const isAuthenticated = auth.isAuthenticated

  // Helper: check if on central domain
  const centralDomains = ['localhost', '127.0.0.1', import.meta.env.VITE_CENTRAL_DOMAIN].filter(Boolean)
  const onCentralDomain =
    (window as { __O3_CENTRAL__?: boolean }).__O3_CENTRAL__ === true || centralDomains.includes(window.location.hostname)

  // Guest-only page (login, landing) — redirect after login
  if (to.meta.guest) {
    if (!isAuthenticated) return undefined
    // Central domain → redirect to tenant management
    if (onCentralDomain) {
      return { path: '/central/tenants' }
    }
    return { path: '/dashboard' }
  }

  // All other pages require authentication
  if (!isAuthenticated) {
    // On central domain, show landing page instead of login
    if (onCentralDomain && to.path !== '/login') {
      return { path: '/landing' }
    }
    return { path: '/login', query: { redirect: to.fullPath } }
  }

  // ── 2. Ensure user data is loaded (after page refresh) ─────────
  if (!auth.user) {
    try {
      await auth.fetchMe()
    } catch {
      return { path: '/login' }
    }
    // If fetchMe failed silently (token invalid → cleared)
    if (!auth.isAuthenticated) {
      return { path: '/login' }
    }
  }

  // La caisse est la page d'accueil du caissier : à la connexion et à l'ouverture
  // de l'application. Le tableau de bord reste accessible depuis la caisse.
  const arriving = from === START_LOCATION || from.path === '/login'
  if (arriving && to.path === '/dashboard' && !onCentralDomain && auth.userRole === 'cashier'
    && auth.hasModule('pos') && auth.hasPermission('pos.access')) {
    return { path: '/pos' }
  }

  // Le caissier ne sort pas de la caisse et des documents de vente.
  if (!onCentralDomain && auth.userRole === 'cashier' && auth.hasModule('pos') && auth.hasPermission('pos.access')
    && !cashierMayOpen(to.path)) {
    return { path: '/pos' }
  }

  // ── 3. Admin-only guard ────────────────────────────────────────
  if (to.meta.adminOnly && auth.userRole !== 'admin') {
    return { path: '/dashboard' }
  }

  if (to.meta.permission && !auth.hasPermission(to.meta.permission)) {
    return { path: '/dashboard' }
  }

  // ── 3a. Documents : au moins un type de la section doit être visible ──
  if (to.path.startsWith('/achats') && !auth.hasAnyPermission(...viewAny(PURCHASE_TYPES))) {
    return { path: '/dashboard' }
  }
  if (to.path.startsWith('/ventes/') && !auth.hasAnyPermission(...viewAny(SALES_TYPES))) {
    return { path: '/dashboard' }
  }

  // ── 3b. Central-only guard (tenant management) ─────────────────
  if (to.path.startsWith('/central') && !onCentralDomain) {
    return { path: '/dashboard' }
  }

  // On central domain, redirect non-central pages to tenant management
  if (onCentralDomain && to.path === '/dashboard') {
    return { path: '/central/tenants' }
  }

  // ── 4. POS module guard (frontend-side) ────────────────────────
  if (to.path.startsWith('/pos') && !auth.hasModule('pos')) {
    return { path: '/dashboard' }
  }
})

// ── Dynamic page title ──────────────────────────────────────────
router.afterEach((to) => {
  const title = to.meta.title
  document.title = title ? `${title} — O3 App` : 'O3 App — Gestion commerciale'
})

export default router
