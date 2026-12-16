import type { CrudConfig, CrudField } from './components/CrudPage'
import type { Option } from './lib/orders'

type Named = { id: number; code: string; name: string }

const styles = { endpoint: '/v1/styles?all=1&is_active=1', map: (s: Named) => ({ value: s.id, label: `${s.code} - ${s.name}` }) }
const catalog = (pluck: string) => ({ endpoint: '/v1/catalogs/orders', pluck, map: (o: Option) => o })

const createOnly: CrudField['when'] = (_, row) => row === null

export const quotationConfig: CrudConfig = {
  key: 'quotations',
  path: '/quotations',
  title: 'Quotations',
  noun: 'Quotation',
  endpoint: '/v1/quotations',
  detail: true,
  search: true,
  rowLabel: (r) => String(r.number),
  rowCanEdit: () => false,
  rowCanDelete: (r) => r.status === 'draft',
  columns: [
    { key: 'number', header: 'Quotation', sortKey: 'number' },
    { key: 'buyer_name', header: 'Buyer' },
    { key: 'style_code', header: 'Style' },
    { key: 'order_quantity', header: 'Pieces' },
    { key: 'status_label', header: 'Status' },
  ],
  fields: [
    { name: 'number', label: 'Quotation number', required: true },
    { name: 'style_id', label: 'Style', type: 'select', required: true, optionsFrom: styles, when: createOnly, hint: 'The buyer and the goods come from the style.' },
    { name: 'order_quantity', label: 'Order quantity', type: 'number', required: true },
    { name: 'production_days', label: 'Production days', type: 'number', required: true },
    { name: 'currency', label: 'Currency', type: 'select', optionsFrom: catalog('currencies'), initial: 'USD' },
    { name: 'exchange_rate', label: 'Dollar rate (BDT per unit)', type: 'number', hint: 'Not needed for BDT.' },
    { name: 'total_lines', label: 'Total lines', type: 'number', hint: 'Left out: from the floor settings.' },
    { name: 'lines_required', label: 'Lines required', type: 'number' },
    { name: 'machines_per_line', label: 'Machines per line', type: 'number', hint: 'Left out: from the floor settings.' },
    { name: 'normal_rate', label: 'Normal rate (pieces per line per hour)', type: 'number' },
    { name: 'notes', label: 'Notes', type: 'textarea' },
  ],
}
