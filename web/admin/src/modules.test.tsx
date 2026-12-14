import { describe, expect, it } from 'vitest'
import { blank, payload } from './lib/crud'
import { blanksToNull, getPath, setPath } from './lib/object-path'
import { moveId } from './lib/reorder'
import { modules, permissionOption } from './modules'
import { settingsKeys, settings } from './settingsConfig'
import { settingsPayload } from './pages/Settings'

const byKey = (key: string) => modules.find((m) => m.key === key)!

describe('module configs', () => {
  it('registers every admin module once, with unique keys and paths', () => {
    for (const key of ['users', 'roles', 'menus']) expect(byKey(key)).toBeDefined()
    expect(new Set(modules.map((m) => m.key)).size).toBe(modules.length)
    expect(new Set(modules.map((m) => m.path)).size).toBe(modules.length)
    expect(modules.map((m) => m.path)).not.toContain(settings.path)
  })

  it('is well formed: v1 endpoints, matching paths, unique field names, a column per header', () => {
    for (const m of modules) {
      expect(m.endpoint).toMatch(/^\/v1\//)
      expect(m.path).toBe(`/${m.key.replaceAll('_', '-')}`)
      expect(m.columns.length).toBeGreaterThan(0)
      const names = m.fields.map((f) => f.name)
      expect(new Set(names).size, m.key).toBe(names.length)
      for (const f of m.fields) if (f.bilingual) expect(['text', 'textarea', undefined]).toContain(f.type)
    }
  })

  it('points reorder at <endpoint>/reorder', () => {
    expect(byKey('menus').reorder?.endpoint).toBe(`${byKey('menus').endpoint}/reorder`)
  })

  it('menus: reorder stays within one parent', () => {
    const m = byKey('menus')
    const group = m.reorder!.group!
    expect(group({ id: 1, parent_id: 5 })).toBe(group({ id: 2, parent_id: 5 }))
    expect(group({ id: 3, parent_id: null })).not.toBe(group({ id: 2, parent_id: 5 }))
  })

  it('users: roles come from the API as a checkgroup, password is a password field', () => {
    const u = byKey('users')
    const roles = u.fields.find((f) => f.name === 'roles')!
    expect(roles.type).toBe('checkgroup')
    expect(roles.optionsFrom?.endpoint).toBe('/v1/roles')
    expect(u.fields.find((f) => f.name === 'password')?.type).toBe('password')
    expect(blank(u.fields)).toMatchObject({ roles: [], password: '' })
  })

  it('roles: permissions matrix is built from permission names', () => {
    const r = byKey('roles').fields.find((f) => f.name === 'permissions')!
    expect(r.optionsFrom?.endpoint).toBe('/v1/permissions')
    expect(permissionOption('faqs.view')).toEqual({ value: 'faqs.view', label: 'view', group: 'faqs' })
    expect(permissionOption('dashboard.view').group).toBe('dashboard')
  })

  it('payload sends only configured fields, with blanks as null', () => {
    const u = byKey('users')
    expect(payload(u.fields, { name: 'A', email: '', password: '', roles: ['x'], id: 9, extra: 1 })).toEqual({ name: 'A', email: null, password: null, roles: ['x'] })
  })
})

describe('settings config', () => {
  it('has tabs with unique ids and unique field names', () => {
    expect(new Set(settings.tabs.map((t) => t.id)).size).toBe(settings.tabs.length)
    const names = settings.tabs.flatMap((t) => t.fields.map((f) => f.name))
    expect(new Set(names).size).toBe(names.length)
  })

  it('covers every API key and sends only those', () => {
    expect(settingsKeys(settings).sort()).toEqual(
      ['address', 'alert_emails', 'break1_end_hour', 'break1_start_hour', 'break2_end_hour', 'break2_start_hour', 'calculated_line_setup', 'currency', 'currency_symbol', 'email', 'floor_area_sqft', 'floor_lines', 'hours', 'machine_footprint_sqft', 'machines_per_line', 'overtime_end_hour', 'overtime_start_hour', 'phone', 'production_hours_per_day', 'shift_end_hour', 'shift_start_hour', 'site_name', 'social_links', 'tagline', 'timezone'].sort(),
    )
    const body = settingsPayload(settings, { site_name: 'S', phone: '', updated_at: 'x', hours: { mon: { open: '', close: '', closed: true } }, social_links: { x: '' } })
    expect(body).toMatchObject({ site_name: 'S', phone: null, hours: { mon: { open: null, close: null, closed: true } }, social_links: { x: null } })
    expect(body).not.toHaveProperty('updated_at')
  })

  it('has the site name and a field per weekday and network', () => {
    expect(settings.tabs[0]!.fields[0]).toMatchObject({ name: 'site_name' })
    const names = settings.tabs.flatMap((t) => t.fields.map((f) => f.name))
    expect(names.filter((n) => n.startsWith('hours.'))).toHaveLength(21)
    expect(names).toContain('social_links.whatsapp')
  })
})

describe('helpers', () => {
  it('moveId puts the dragged id at the target position', () => {
    expect(moveId([1, 2, 3, 4], 1, 3)).toEqual([2, 3, 1, 4])
    expect(moveId([1, 2, 3, 4], 4, 1)).toEqual([4, 1, 2, 3])
    const same = [1, 2]
    expect(moveId(same, 1, 1)).toBe(same)
    expect(moveId(same, 1, 9)).toBe(same)
  })

  it('getPath / setPath work on nested objects without mutating', () => {
    const src = { hours: { mon: { open: '09:00' } } }
    expect(getPath(src, 'hours.mon.open')).toBe('09:00')
    expect(getPath(src, 'hours.tue.open')).toBeUndefined()
    const next = setPath(src, 'hours.tue.open', '10:00')
    expect(getPath(next, 'hours.tue.open')).toBe('10:00')
    expect(src).toEqual({ hours: { mon: { open: '09:00' } } })
  })

  it('blanksToNull converts empty strings deeply', () => {
    expect(blanksToNull({ a: '', b: [''], c: { d: '', e: 0, f: false } })).toEqual({ a: null, b: [null], c: { d: null, e: 0, f: false } })
  })
})

describe('users screen', () => {
  const u = byKey('users')
  const row = { id: 1, email: 'a@x.test', status: 'active', is_superadmin: false }

  it('offers suspend to an active user and reactivate to a suspended one, never for a superadmin', () => {
    const labels = (r: Record<string, unknown>) => u.rowActions!.filter((a) => a.show?.({ ...row, ...r } as never) ?? true).map((a) => a.label)

    expect(labels({})).toEqual(['Suspend', 'Sign out everywhere'])
    expect(labels({ status: 'suspended' })).toEqual(['Reactivate', 'Sign out everywhere'])
    expect(labels({ is_superadmin: true })).not.toContain('Suspend')
  })

  it('hides edit and delete for a superadmin row', () => {
    expect(u.rowCanEdit!({ ...row, is_superadmin: true } as never)).toBe(false)
    expect(u.rowCanDelete!({ ...row, is_superadmin: true } as never)).toBe(false)
    expect(u.rowCanEdit!(row as never)).toBe(true)
  })
})

describe('menus screen', () => {
  const m = byKey('menus')

  it('offers renaming, icon and visibility only: entries come from the code', () => {
    expect(m.canCreate).toBe(false)
    expect(m.rowCanDelete!({ id: 1 } as never)).toBe(false)
    expect(m.fields.map((f) => f.name)).toEqual(['title', 'icon', 'active'])
  })
})

describe('master data screens', () => {
  const keys = ['buyers', 'materials', 'material_categories', 'sizes', 'colours', 'units', 'unit_conversions', 'certifications']

  it('registers all of them, with CSV where the API offers it', () => {
    for (const key of keys) expect(byKey(key), key).toBeDefined()
    expect(keys.filter((k) => byKey(k).csv)).toEqual(['buyers', 'materials', 'sizes', 'colours'])
  })

  it('materials: category and unit come from the full lists, not the first page', () => {
    const m = byKey('materials')
    for (const name of ['material_category_id', 'unit_id']) expect(m.fields.find((f) => f.name === name)!.optionsFrom!.endpoint).toContain('all=1')
  })

  it('certifications: the key is set only when the record is created', () => {
    const key = byKey('certifications').fields.find((f) => f.name === 'code')!
    expect(key.when!({}, null)).toBe(true)
    expect(key.when!({}, { id: 1 })).toBe(false)
  })
})
