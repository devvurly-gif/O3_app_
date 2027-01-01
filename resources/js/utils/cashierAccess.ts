/**
 * Écrans ouverts à un caissier : la caisse, les documents de vente (liste et
 * fiche, sans création ni modification) et son profil.
 */
export function cashierMayOpen(path: string): boolean {
  const p = path.split(/[?#]/)[0]

  return p === '/pos' || p.startsWith('/pos/') || p === '/profile' || /^\/ventes\/documents(\/\d+)?\/?$/.test(p)
}

/** Faux seulement pour un caissier (avec le module caisse) hors de ses écrans. */
export function canReach(role: string | undefined, hasPos: boolean, path: string): boolean {
  return role !== 'cashier' || !hasPos || cashierMayOpen(path)
}
