/**
 * Centralised document type labels, status labels & status styling.
 * Replaces 6+ copies of typeLabels / statusConfig / statusLabels across pages.
 */

// ── Type labels (by domain) ────────────────────────────────────────────────
export const allTypeLabels: Record<string, string> = {
  // Ventes
  QuoteSale: 'Devis',
  CustomerOrder: 'Bon de Commande Client',
  DeliveryNote: 'Bon de Livraison',
  InvoiceSale: 'Facture',
  TicketSale: 'Ticket POS',
  CreditNoteSale: 'Avoir',
  ReturnSale: 'Bon de Retour',
  // Achats
  PurchaseOrder: 'Bon de Commande',
  ReceiptNotePurchase: 'Bon de Réception',
  InvoicePurchase: 'Facture Achat',
  CreditNotePurchase: 'Avoir Fournisseur',
  ReturnPurchase: 'Bon de Retour Achat',
  // Stock
  StockEntry: 'Entrée de Stock',
  StockExit: 'Sortie de Stock',
  StockAdjustmentNote: "Ajustement d'Inventaire",
  StockTransfer: 'Transfert inter-Dépôts',
}

export const saleTypeLabels: Record<string, string> = {
  QuoteSale: 'Devis',
  CustomerOrder: 'Bon de Commande Client',
  DeliveryNote: 'Bon de Livraison',
  InvoiceSale: 'Facture',
  TicketSale: 'Ticket POS',
  CreditNoteSale: 'Avoir',
  ReturnSale: 'Bon de Retour',
}

export const purchaseTypeLabels: Record<string, string> = {
  PurchaseOrder: 'Bon de Commande',
  ReceiptNotePurchase: 'Bon de Réception',
  InvoicePurchase: 'Facture Achat',
  CreditNotePurchase: 'Avoir Fournisseur',
  ReturnPurchase: 'Bon de Retour Achat',
}

export const stockTypeLabels: Record<string, string> = {
  StockEntry: 'Entrée de Stock',
  StockExit: 'Sortie de Stock',
  StockAdjustmentNote: "Ajustement d'Inventaire",
  StockTransfer: 'Transfert inter-Dépôts',
}

// ── Status labels ───────────────────────────────────────────────────────────
export const allStatusLabels: Record<string, string> = {
  draft: 'Brouillon',
  confirmed: 'Confirmé',
  converted: 'Converti',
  delivered: 'Livré',
  received: 'Reçu',
  pending: 'En attente',
  partial: 'Partiel',
  paid: 'Payé',
  applied: 'Appliqué',
  cancelled: 'Annulé',
}

// ── Status config (badge styling) ───────────────────────────────────────────
export interface StatusStyle {
  label: string
  color: string
  bg: string
  dot: string
}

export const statusConfig: Record<string, StatusStyle> = {
  // Charte §6.5 : couleur ET libellé, jamais la couleur seule.
  draft: {
    label: 'Brouillon',
    color: 'text-stone-700 dark:text-stone-300',
    bg: 'bg-stone-100 dark:bg-stone-800',
    dot: 'bg-stone-400',
  },
  confirmed: {
    label: 'Confirmé',
    color: 'text-secondary-900 dark:text-secondary-300',
    bg: 'bg-secondary-100 dark:bg-secondary-900/30',
    dot: 'bg-secondary-600',
  },
  converted: {
    label: 'Converti',
    color: 'text-stone-800 dark:text-stone-300',
    bg: 'bg-stone-200 dark:bg-stone-800',
    dot: 'bg-stone-600',
  },
  delivered: {
    label: 'Livré',
    color: 'text-secondary-900 dark:text-secondary-300',
    bg: 'bg-secondary-100 dark:bg-secondary-900/30',
    dot: 'bg-secondary-600',
  },
  received: {
    label: 'Reçu',
    color: 'text-secondary-900 dark:text-secondary-300',
    bg: 'bg-secondary-100 dark:bg-secondary-900/30',
    dot: 'bg-secondary-600',
  },
  pending: {
    label: 'En attente',
    color: 'text-primary-900 dark:text-primary-300',
    bg: 'bg-primary-100 dark:bg-primary-900/30',
    dot: 'bg-primary-600',
  },
  partial: {
    label: 'Partiel',
    color: 'text-primary-900 dark:text-primary-300',
    bg: 'bg-primary-100 dark:bg-primary-900/30',
    dot: 'bg-primary-600',
  },
  paid: {
    label: 'Payé',
    color: 'text-success-900 dark:text-success-300',
    bg: 'bg-success-100 dark:bg-success-900/30',
    dot: 'bg-success-600',
  },
  applied: {
    label: 'Appliqué',
    color: 'text-success-900 dark:text-success-300',
    bg: 'bg-success-100 dark:bg-success-900/30',
    dot: 'bg-success-600',
  },
  cancelled: {
    label: 'Annulé',
    color: 'text-danger-900 dark:text-danger-300',
    bg: 'bg-danger-100 dark:bg-danger-900/30',
    dot: 'bg-danger-600',
  },
}

/** Get status style, with fallback to draft */
export function getStatusStyle(status: string): StatusStyle {
  return statusConfig[status] ?? statusConfig.draft
}

// ── Payment method labels ───────────────────────────────────────────────────
export const paymentMethodLabels: Record<string, string> = {
  cash: 'Espèces',
  bank_transfer: 'Virement',
  cheque: 'Chèque',
  effet: 'Effet',
  credit: 'Crédit',
}

// ── Fiches tiers : badges compacts de l'historique ──────────────────────────
/**
 * Les fiches client et fournisseur listent l'historique des documents dans une
 * colonne etroite. Elles emploient donc des libelles courts — « BL », « Facture
 * achat » — la ou le reste de l'application ecrit le nom complet porte par
 * `allTypeLabels`. Ce sont deux jeux de libelles voulus, pas une divergence.
 *
 * De meme, ces badges-ci sont plats (clair uniquement) quand `statusConfig`
 * porte un theme sombre : ils vivent a l'interieur d'une modale deja teintee.
 *
 * Clients.vue et Fournisseurs.vue en portaient chacun une copie identique.
 */
export const partnerDocTypeLabels: Record<string, string> = {
  QuoteSale: 'Devis',
  CustomerOrder: 'Commande',
  DeliveryNote: 'BL',
  InvoiceSale: 'Facture',
  CreditNoteSale: 'Avoir',
  ReturnSale: 'Retour',
  PurchaseOrder: 'Commande',
  ReceiptNotePurchase: 'BR',
  InvoicePurchase: 'Facture achat',
  CreditNotePurchase: 'Avoir achat',
  ReturnPurchase: 'Retour achat',
}

export function partnerDocTypeLabel(type: string): string {
  return partnerDocTypeLabels[type] ?? type
}

export const partnerDocTypeBadgeClasses: Record<string, string> = {
  InvoiceSale: 'bg-primary-100 text-primary-900',
  CreditNoteSale: 'bg-primary-50 text-primary-900',
  InvoicePurchase: 'bg-secondary-100 text-secondary-900',
  DeliveryNote: 'bg-success-100 text-success-900',
  QuoteSale: 'bg-stone-100 text-stone-700',
  CustomerOrder: 'bg-secondary-50 text-secondary-800',
  ReceiptNotePurchase: 'bg-secondary-100 text-secondary-900',
  PurchaseOrder: 'bg-stone-200 text-stone-800',
  ReturnSale: 'bg-danger-100 text-danger-900',
  ReturnPurchase: 'bg-danger-100 text-danger-900',
}

export function partnerDocTypeBadgeClass(type: string): string {
  return partnerDocTypeBadgeClasses[type] ?? 'bg-stone-100 text-stone-700'
}

export const partnerStatusBadgeClasses: Record<string, string> = {
  paid: 'bg-success-100 text-success-900',
  partial: 'bg-primary-100 text-primary-900',
  confirmed: 'bg-secondary-100 text-secondary-900',
  draft: 'bg-stone-100 text-stone-700',
  cancelled: 'bg-danger-100 text-danger-900',
}

export function partnerStatusBadgeClass(status: string): string {
  return partnerStatusBadgeClasses[status] ?? 'bg-stone-100 text-stone-700'
}

/**
 * Tout l'enum `document_headers.status`, pas seulement la moitie courante.
 *
 * La table n'en connaissait que six sur dix, et le repli rendait le code brut :
 * un bon converti s'affichait « converted », un document envoye « sent ».
 * `allStatusLabels` couvre tout sauf `sent`, avec les memes mots — on part de
 * lui pour que les deux tables ne puissent plus diverger.
 */
export const partnerStatusLabels: Record<string, string> = {
  ...allStatusLabels,
  sent: 'Envoyé',
}

/**
 * Libelle d'etat pour l'historique d'une fiche tiers.
 *
 * Le bon de livraison fait exception : « confirmed » y signifie que la
 * marchandise est partie, pas qu'elle est payee — d'ou « Livré ».
 */
export function partnerStatusLabel(status: string, documentType?: string): string {
  if (documentType === 'DeliveryNote' && status === 'confirmed') {
    return 'Livré'
  }
  return partnerStatusLabels[status] ?? status
}

// ── Sigles ──────────────────────────────────────────────────────────────────
/** Sigles employes dans les listes de reglement, ou la place manque encore. */
export const docTypeShortLabels: Record<string, string> = {
  DeliveryNote: 'BL',
  InvoiceSale: 'FAC',
  InvoicePurchase: 'FACA',
}

export function docTypeShortLabel(type: string): string {
  return docTypeShortLabels[type] ?? type
}

/** Libelle d'un mode de reglement, avec repli sur le code brut. */
export function paymentMethodLabel(method: string): string {
  return paymentMethodLabels[method] ?? method
}
