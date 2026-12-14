import type { CrudConfig, CrudField, Row } from './components/CrudPage'
import { ACTIVE_FILTER } from './components/ListToolbar'
import type { Option } from './lib/orders'

type Named = { id: number; code: string; name: string }

const buyers = { endpoint: '/v1/buyers?all=1', map: (b: Named) => ({ value: b.id, label: b.name }) }
const styles = { endpoint: '/v1/styles?all=1&is_active=1', map: (s: Named) => ({ value: s.id, label: `${s.code} - ${s.name}` }) }
const certifications = { endpoint: '/v1/certifications?all=1', map: (c: Named) => ({ value: c.code, label: c.name }) }
const catalog = (pluck: string) => ({ endpoint: '/v1/catalogs/orders', pluck, map: (o: Option) => o })

const createOnly: CrudField['when'] = (_, row) => row === null

export const styleConfig: CrudConfig = {
  key: 'styles',
  path: '/styles',
  title: 'Styles',
  noun: 'Style',
  endpoint: '/v1/styles',
  detail: true,
  search: true,
  filters: [{ name: 'buyer_id', label: 'Buyer', optionsFrom: buyers }, ACTIVE_FILTER],
  rowLabel: (r) => String(r.code),
  // The detail page edits the style, next to its bill of materials and files.
  rowCanEdit: () => false,
  columns: [
    { key: 'code', header: 'Code', sortKey: 'code' },
    { key: 'name', header: 'Name', sortKey: 'name' },
    { key: 'buyer_name', header: 'Buyer' },
    { key: 'garment_type_label', header: 'Garment type' },
    { key: 'is_active', header: 'Status', render: (r: Row) => (r.is_active ? 'Active' : 'Inactive') },
  ],
  fields: [
    { name: 'code', label: 'Style code', required: true },
    { name: 'name', label: 'Name', required: true },
    { name: 'buyer_id', label: 'Buyer', type: 'select', required: true, optionsFrom: buyers },
    { name: 'garment_type', label: 'Garment type', type: 'select', required: true, optionsFrom: catalog('garment_types') },
    { name: 'description', label: 'Description', type: 'textarea' },
    { name: 'is_active', label: 'Active', type: 'checkbox', initial: true },
    { name: 'label_main', label: 'Main label' },
    { name: 'label_size', label: 'Size label' },
    { name: 'label_care', label: 'Care label' },
    { name: 'fabric_quality', label: 'Fabric quality' },
    { name: 'fabric_certification', label: 'Fabric certification', type: 'select', optionsFrom: certifications },
    { name: 'supplier_preference', label: 'Supplier preference' },
    { name: 'buttons_front', label: 'Buttons, front', type: 'number' },
    { name: 'buttons_cuff', label: 'Buttons, cuff', type: 'number' },
    { name: 'pocket_count', label: 'Pockets', type: 'number' },
    { name: 'wash_instruction', label: 'Wash instruction', type: 'textarea' },
  ],
}

export const orderConfig: CrudConfig = {
  key: 'orders',
  path: '/orders',
  title: 'Orders',
  noun: 'Order',
  endpoint: '/v1/orders',
  detail: true,
  search: true,
  filters: [
    { name: 'status', label: 'Status', optionsFrom: catalog('order_statuses') },
    { name: 'buyer_id', label: 'Buyer', optionsFrom: buyers },
  ],
  rowLabel: (r) => String(r.number),
  rowCanEdit: () => false,
  rowCanDelete: (r) => r.status === 'draft',
  columns: [
    { key: 'number', header: 'Order', sortKey: 'number' },
    { key: 'buyer_name', header: 'Buyer' },
    { key: 'style_code', header: 'Style' },
    { key: 'quantity', header: 'Pieces' },
    { key: 'delivery_date', header: 'Delivery', sortKey: 'delivery_date' },
    { key: 'status_label', header: 'Status' },
  ],
  fields: [
    { name: 'number', label: 'Order number', required: true },
    { name: 'style_id', label: 'Style', type: 'select', required: true, optionsFrom: styles, when: createOnly, hint: 'The buyer and the bill of materials come from the style.' },
    { name: 'buyer_po', label: 'Buyer PO' },
    { name: 'order_date', label: 'Order date', type: 'date', required: true },
    { name: 'delivery_date', label: 'Delivery date', type: 'date', required: true },
    { name: 'currency', label: 'Currency', type: 'select', optionsFrom: catalog('currencies'), initial: 'BDT' },
    { name: 'exchange_rate', label: 'Exchange rate to BDT', type: 'number', initial: 1, hint: 'Value of one unit of the currency in BDT.' },
    { name: 'certification_codes', label: 'Certification needs', type: 'checkgroup', optionsFrom: certifications },
    { name: 'notes', label: 'Notes', type: 'textarea' },
  ],
}
