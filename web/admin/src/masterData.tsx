import type { CrudConfig, CrudField, Row } from './components/CrudPage'
import type { Column } from './components/DataTable'
import { ACTIVE_FILTER } from './components/ListToolbar'

const code: Column<Row> = { key: 'code', header: 'Code', sortKey: 'code' }
const name: Column<Row> = { key: 'name', header: 'Name', sortKey: 'name' }
const status: Column<Row> = { key: 'is_active', header: 'Status', render: (r) => (r.is_active ? 'Active' : 'Inactive') }

const codeField: CrudField = { name: 'code', label: 'Code', required: true }
const nameField: CrudField = { name: 'name', label: 'Name', required: true }
const activeField: CrudField = { name: 'is_active', label: 'Active', type: 'checkbox', initial: true }

type Coded = { id: number; code: string; name: string; is_active: boolean }
const byName = (item: Coded) => ({ value: item.id, label: item.is_active ? item.name : `${item.name} (inactive)` })
const byCode = (item: Coded) => ({ value: item.id, label: item.is_active ? item.code : `${item.code} (inactive)` })

const categories = { endpoint: '/v1/material-categories?all=1', map: byName }
const units = { endpoint: '/v1/units?all=1', map: byCode }

/** Every entry shares the list tools: search, status filter and sortable headers. */
const list = (config: Omit<CrudConfig, 'search' | 'filters' | 'rowLabel'> & Partial<CrudConfig>): CrudConfig => ({
  search: true,
  filters: [ACTIVE_FILTER],
  rowLabel: (r) => String(r.name),
  ...config,
})

export const masterData: CrudConfig[] = [
  list({
    key: 'buyers',
    path: '/buyers',
    title: 'Buyers',
    noun: 'Buyer',
    endpoint: '/v1/buyers',
    csv: true,
    columns: [code, name, { key: 'country', header: 'Country', sortKey: 'country' }, { key: 'contact_person', header: 'Contact' }, status],
    fields: [
      codeField,
      nameField,
      { name: 'country', label: 'Country' },
      { name: 'contact_person', label: 'Contact person' },
      { name: 'email', label: 'Email' },
      { name: 'phone', label: 'Phone' },
      { name: 'address', label: 'Address', type: 'textarea' },
      activeField,
    ],
  }),
  list({
    key: 'materials',
    path: '/materials',
    title: 'Materials',
    noun: 'Material',
    endpoint: '/v1/materials',
    csv: true,
    filters: [
      { name: 'material_category_id', label: 'Category', optionsFrom: categories },
      { name: 'unit_id', label: 'Unit', optionsFrom: units },
      ACTIVE_FILTER,
    ],
    columns: [
      code,
      name,
      { key: 'category_name', header: 'Category' },
      { key: 'unit_code', header: 'Unit' },
      { key: 'composition', header: 'Composition' },
      { key: 'wastage_percent', header: 'Wastage %', sortKey: 'wastage_percent' },
      status,
    ],
    fields: [
      codeField,
      nameField,
      { name: 'material_category_id', label: 'Category', type: 'select', required: true, optionsFrom: categories },
      { name: 'unit_id', label: 'Unit', type: 'select', required: true, optionsFrom: units },
      { name: 'purchase_unit_id', label: 'Purchase unit', type: 'select', optionsFrom: units, hint: 'For example gross. Leave blank when the item is bought in its own unit.' },
      { name: 'purchase_factor', label: 'Stock units per purchase unit', type: 'number', hint: 'For example 144 buttons in a gross.' },
      { name: 'composition', label: 'Composition', hint: 'For example 100% cotton.' },
      { name: 'specification', label: 'Specification', type: 'textarea' },
      { name: 'wastage_percent', label: 'Wastage %', type: 'number', initial: 0 },
      activeField,
    ],
  }),
  list({
    key: 'material_categories',
    path: '/material-categories',
    title: 'Material categories',
    noun: 'Material category',
    endpoint: '/v1/material-categories',
    columns: [code, name, status],
    fields: [codeField, nameField, activeField],
  }),
  list({
    key: 'sizes',
    path: '/sizes',
    title: 'Sizes',
    noun: 'Size',
    endpoint: '/v1/sizes',
    csv: true,
    columns: [code, name, { key: 'sort_order', header: 'Order', sortKey: 'sort_order' }, status],
    fields: [codeField, nameField, { name: 'sort_order', label: 'Order', type: 'number', hint: 'Smaller numbers come first, for example S 20, M 30.' }, activeField],
  }),
  list({
    key: 'colours',
    path: '/colours',
    title: 'Colours',
    noun: 'Colour',
    endpoint: '/v1/colours',
    csv: true,
    columns: [
      code,
      name,
      {
        key: 'hex',
        header: 'Swatch',
        render: (r) => (r.hex ? <span className="inline-block size-4 rounded-sm border border-line align-middle" style={{ backgroundColor: String(r.hex) }} title={String(r.hex)} /> : null),
      },
      status,
    ],
    fields: [codeField, nameField, { name: 'hex', label: 'Colour value', hint: 'Optional, for example #1f3a5f.' }, activeField],
  }),
  list({
    key: 'units',
    path: '/units',
    title: 'Units',
    noun: 'Unit',
    endpoint: '/v1/units',
    columns: [code, name, status],
    fields: [codeField, nameField, activeField],
  }),
  {
    key: 'unit_conversions',
    path: '/unit-conversions',
    title: 'Unit conversions',
    noun: 'Unit conversion',
    endpoint: '/v1/unit-conversions',
    rowLabel: (r) => `${String(r.from_unit_code)} to ${String(r.to_unit_code)}`,
    columns: [
      { key: 'from_unit_code', header: 'From' },
      { key: 'to_unit_code', header: 'To' },
      // Trailing zeros of the stored decimal are noise on screen.
      { key: 'factor', header: 'One "from" equals', render: (r) => `${String(r.factor).replace(/\.?0+$/, '')} ${String(r.to_unit_code)}` },
    ],
    fields: [
      { name: 'from_unit_id', label: 'From unit', type: 'select', required: true, optionsFrom: units },
      { name: 'to_unit_id', label: 'To unit', type: 'select', required: true, optionsFrom: units },
      { name: 'factor', label: 'Factor', type: 'number', required: true, hint: 'How many "to" units make one "from" unit.' },
    ],
  },
  list({
    key: 'certifications',
    path: '/certifications',
    title: 'Certifications',
    noun: 'Certification',
    endpoint: '/v1/certifications',
    columns: [{ ...code, header: 'Key' }, name, status],
    fields: [
      // Records store the key, so it is set once.
      { ...codeField, label: 'Key', hint: 'Lowercase letters, numbers and underscores.', when: (_v, row) => row === null },
      nameField,
      activeField,
    ],
  }),
]
