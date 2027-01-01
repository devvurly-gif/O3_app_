import { describe, expect, it } from 'vitest'
import { cashierMayOpen, canReach } from './cashierAccess'

describe('cashierMayOpen', () => {
  it('ouvre la caisse et les documents de vente', () => {
    for (const p of ['/pos', '/pos/main', '/ventes/documents?a_encaisser=1', '/ventes/documents/12', '/profile']) {
      expect(cashierMayOpen(p)).toBe(true)
    }
  })

  it('ferme la création, la modification et les autres menus', () => {
    for (const p of ['/ventes/documents/create', '/ventes/documents/12/edit', '/dashboard', '/products', '/customers', '/posters']) {
      expect(cashierMayOpen(p)).toBe(false)
    }
  })
})

describe('canReach', () => {
  it('ne limite que le caissier', () => {
    expect(canReach('cashier', true, '/guides')).toBe(false)
    expect(canReach('cashier', false, '/guides')).toBe(true)
    expect(canReach('manager', true, '/guides')).toBe(true)
  })
})
