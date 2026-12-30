export const SALES_TYPES = ['QuoteSale', 'CustomerOrder', 'DeliveryNote', 'InvoiceSale', 'TicketSale', 'CreditNoteSale']
export const PURCHASE_TYPES = ['PurchaseOrder', 'InvoicePurchase', 'ReceiptNotePurchase', 'CreditNotePurchase']

export const STOCK_TYPES = ['StockEntry', 'StockExit', 'StockAdjustmentNote', 'StockTransfer']

export const DOCUMENT_ACTIONS = [
  { value: 'view', label: 'Voir' },
  { value: 'create', label: 'Créer' },
  { value: 'update', label: 'Modifier' },
  { value: 'delete', label: 'Supprimer' },
  { value: 'confirm', label: 'Confirmer' },
  { value: 'cancel', label: 'Annuler' },
]

/** Permissions « voir » d'une liste de types de documents. */
export const viewAny = (types: string[]) => types.map((type) => `doc_${type}.view`)
