import type { CrudConfig, CrudField, Row } from './components/CrudPage'
import type { Column } from './components/DataTable'
import { ACTIVE_FILTER } from './components/ListToolbar'
import type { Option } from './lib/orders'

type Named = { id: number; code: string; name: string }

const code: Column<Row> = { key: 'code', header: 'Code', sortKey: 'code' }
const name: Column<Row> = { key: 'name', header: 'Name', sortKey: 'name' }
const status: Column<Row> = { key: 'is_active', header: 'Status', render: (r) => (r.is_active ? 'Active' : 'Inactive') }

const codeField: CrudField = { name: 'code', label: 'Code', required: true }
const nameField: CrudField = { name: 'name', label: 'Name', required: true }
const activeField: CrudField = { name: 'is_active', label: 'Active', type: 'checkbox', initial: true }

const sections = { endpoint: '/v1/sections?all=1', map: (s: Named) => ({ value: s.id, label: s.name }) }
const buildings = { endpoint: '/v1/buildings?all=1', map: (b: Named) => ({ value: b.id, label: b.name }) }
const floors = { endpoint: '/v1/building-floors?all=1', map: (f: Named & { building_name: string }) => ({ value: f.id, label: `${f.building_name} / ${f.name}` }) }
const machineStatuses = [
  { value: 'available', label: 'Available' },
  { value: 'maintenance', label: 'In maintenance' },
  { value: 'retired', label: 'Retired' },
]
const lines = { endpoint: '/v1/lines?all=1', map: (l: Named) => ({ value: l.id, label: l.code }) }
const stageType: CrudField = { name: 'stage_type', label: 'Kind of work', type: 'select', required: true, optionsFrom: { endpoint: '/v1/catalogs/orders', pluck: 'stage_types', map: (o: Option) => o } }

const list = (config: Omit<CrudConfig, 'search' | 'rowLabel'> & Partial<CrudConfig>): CrudConfig => ({
  search: true,
  filters: [ACTIVE_FILTER],
  rowLabel: (r) => String(r.name),
  ...config,
})

export const floor: CrudConfig[] = [
  list({
    key: 'buildings',
    path: '/buildings',
    title: 'Buildings',
    noun: 'Building',
    endpoint: '/v1/buildings',
    columns: [code, name, status],
    fields: [codeField, nameField, activeField],
  }),
  list({
    key: 'building_floors',
    path: '/building-floors',
    title: 'Building floors',
    noun: 'Floor',
    endpoint: '/v1/building-floors',
    filters: [{ name: 'building_id', label: 'Building', optionsFrom: buildings }, ACTIVE_FILTER],
    columns: [code, name, { key: 'building_name', header: 'Building' }, status],
    fields: [{ name: 'building_id', label: 'Building', type: 'select', required: true, optionsFrom: buildings }, codeField, nameField, activeField],
  }),
  list({
    key: 'sections',
    path: '/sections',
    title: 'Sections',
    noun: 'Section',
    endpoint: '/v1/sections',
    columns: [code, name, { key: 'stage_type_label', header: 'Kind of work' }, status],
    fields: [codeField, nameField, stageType, { name: 'building_floor_id', label: 'Floor', type: 'select', optionsFrom: floors }, activeField],
  }),
  list({
    key: 'lines',
    path: '/lines',
    title: 'Lines',
    noun: 'Line',
    endpoint: '/v1/lines',
    filters: [{ name: 'section_id', label: 'Section', optionsFrom: sections }, ACTIVE_FILTER],
    columns: [code, name, { key: 'section_name', header: 'Section' }, { key: 'operators', header: 'Operators' }, { key: 'helpers', header: 'Helpers' }, { key: 'machines_count', header: 'Machines' }, { key: 'workers', header: 'Capacity (workers)' }, status],
    fields: [
      codeField,
      nameField,
      { name: 'section_id', label: 'Section', type: 'select', required: true, optionsFrom: sections },
      { name: 'operators', label: 'Operators', type: 'number', required: true, hint: 'Once machines are registered on the line, only as many operators as machines count.' },
      { name: 'helpers', label: 'Helpers', type: 'number', initial: 0 },
      { name: 'machine_capacity', label: 'Machine capacity', type: 'number', hint: 'Blank: the machines per line from the settings.' },
      activeField,
    ],
  }),
  list({
    key: 'machines',
    path: '/machines',
    title: 'Machines',
    noun: 'Machine',
    endpoint: '/v1/machines',
    csv: true,
    filters: [{ name: 'line_id', label: 'Line', optionsFrom: lines }, { name: 'building_floor_id', label: 'Floor', optionsFrom: floors }, { name: 'status', label: 'Status', options: machineStatuses }, ACTIVE_FILTER],
    columns: [code, { key: 'tag_number', header: 'Tag' }, name, { key: 'machine_type', header: 'Type', sortKey: 'machine_type' }, { key: 'floor_name', header: 'Location' }, { key: 'line_code', header: 'Line' }, { key: 'status_label', header: 'Status', sortKey: 'status' }, status],
    fields: [
      codeField,
      { name: 'tag_number', label: 'Tag number' },
      nameField,
      { name: 'machine_type', label: 'Type', hint: 'For example single needle lockstitch. Operations use the same words.' },
      { name: 'building_floor_id', label: 'Floor', type: 'select', optionsFrom: floors },
      { name: 'line_id', label: 'Line', type: 'select', optionsFrom: lines },
      { name: 'status', label: 'Status', type: 'select', options: machineStatuses, initial: 'available' },
      activeField,
    ],
  }),
  list({
    key: 'defect_codes',
    path: '/defect-codes',
    title: 'Defect codes',
    noun: 'Defect code',
    endpoint: '/v1/defect-codes',
    columns: [{ ...code, header: 'Key' }, name, { key: 'category_label', header: 'Category' }, { key: 'severity_label', header: 'Severity' }, status],
    fields: [
      { name: 'code', label: 'Key', required: true, when: (_v, row) => row === null, hint: 'Lowercase letters, digits and underscores. It cannot be changed later.' },
      nameField,
      { name: 'category', label: 'Category', type: 'select', required: true, optionsFrom: { endpoint: '/v1/catalogs/orders', pluck: 'defect_categories', map: (o: Option) => o } },
      { name: 'severity', label: 'Severity', type: 'select', required: true, optionsFrom: { endpoint: '/v1/catalogs/orders', pluck: 'defect_severities', map: (o: Option) => o } },
      activeField,
    ],
  }),
  list({
    key: 'operations',
    path: '/operations',
    title: 'Operations',
    noun: 'Operation',
    endpoint: '/v1/operations',
    csv: true,
    columns: [code, name, { key: 'stage_type', header: 'Kind of work' }, { key: 'machine_type', header: 'Machine type' }, { key: 'smv', header: 'Standard minutes', sortKey: 'smv' }, status],
    fields: [codeField, nameField, stageType, { name: 'machine_type', label: 'Machine type' }, { name: 'smv', label: 'Standard minutes', type: 'number', required: true }, activeField],
  }),
]
