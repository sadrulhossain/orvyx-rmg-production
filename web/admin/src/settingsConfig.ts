import type { FieldType } from './components/FormField'

export interface SettingsField {
  /** Dot path into the settings object: `phone`, `social_links.x`, `hours.mon.open`. */
  name: string
  label: string
  type?: Extract<FieldType, 'text' | 'textarea' | 'checkbox'>
  /** Renders `name` and `name_2nd` (top-level text fields only). */
  bilingual?: boolean
  required?: boolean
  hint?: string
}

/** An uploaded image kept by its own endpoint (`POST|DELETE /v1/settings/<name>`), not by the PATCH form. */
export interface SettingsImage {
  name: string
  /** Tailwind size classes for the preview of the current image. */
  preview?: string
  label: string
  hint: string
  /** Also accept an .ico file. */
  ico?: boolean
}

export interface SettingsTab {
  id: string
  label: string
  fields: SettingsField[]
  images?: SettingsImage[]
}

/** The singleton screen: one record, one form, fields grouped into tabs. Edit-only, gated by settings.view / settings.update. */
export interface SingletonConfig {
  key: string
  path: string
  title: string
  endpoint: string
  tabs: SettingsTab[]
}

const DAYS = [
  ['mon', 'Monday'],
  ['tue', 'Tuesday'],
  ['wed', 'Wednesday'],
  ['thu', 'Thursday'],
  ['fri', 'Friday'],
  ['sat', 'Saturday'],
  ['sun', 'Sunday'],
] as const

const SOCIAL = [
  ['facebook', 'Facebook'],
  ['instagram', 'Instagram'],
  ['x', 'X'],
  ['linkedin', 'LinkedIn'],
  ['youtube', 'YouTube'],
  ['tiktok', 'TikTok'],
  ['whatsapp', 'WhatsApp'],
] as const

export const settings: SingletonConfig = {
  key: 'settings',
  path: '/settings',
  title: 'Settings',
  endpoint: '/v1/settings',
  tabs: [
    {
      id: 'general',
      label: 'General',
      images: [
        { name: 'logo', preview: 'max-h-24', label: 'Site logo', hint: 'Shown in this admin and wherever the site name is displayed. JPEG, PNG or WebP; a wide transparent PNG works best. Until you upload one, the built-in logo is shown.' },
        { name: 'favicon', preview: 'size-16', label: 'Favicon', hint: 'The small icon in the browser tab. An .ico or a square PNG (at least 64 x 64 px). Until you upload one, the built-in icon is shown.', ico: true },
      ],
      fields: [
        { name: 'site_name', label: 'Site name', required: true },
        { name: 'tagline', label: 'Tagline' },
        { name: 'currency', label: 'Currency code', hint: 'For example USD, EUR or BDT.' },
        { name: 'currency_symbol', label: 'Currency symbol', hint: 'Shown before amounts, for example $, € or ৳.' },
        { name: 'timezone', label: 'Factory time zone', required: true, hint: 'Decides which day is today on the dashboards, for example Asia/Dhaka.' },
        { name: 'alert_emails', label: 'Also send alerts by email', type: 'checkbox' },
      ],
    },
    {
      id: 'production',
      label: 'Production',
      fields: [
        { name: 'floor_area_sqft', label: 'Floor area (square feet)' },
        { name: 'floor_lines', label: 'Lines on the floor' },
        { name: 'machines_per_line', label: 'Machines per line', hint: 'The most a line can hold, unless the line sets its own.' },
        { name: 'machine_footprint_sqft', label: 'Footprint of one machine (square feet)' },
        { name: 'production_hours_per_day', label: 'Production hours per day', hint: 'Overtime is not counted.' },
        { name: 'shift_start_hour', label: 'Shift starts (hour, 0-24)' },
        { name: 'shift_end_hour', label: 'Shift ends (hour, 0-24)' },
        { name: 'break1_start_hour', label: 'First break starts (hour)' },
        { name: 'break1_end_hour', label: 'First break ends (hour)', hint: 'The same as the start means no break.' },
        { name: 'break2_start_hour', label: 'Second break starts (hour)' },
        { name: 'break2_end_hour', label: 'Second break ends (hour)' },
        { name: 'overtime_start_hour', label: 'Overtime starts (hour)' },
        { name: 'overtime_end_hour', label: 'Overtime ends (hour)', hint: 'Up to 24. Overtime output counts in the totals; overtime hours are never counted as hours spent.' },
        { name: 'calculated_line_setup', label: 'Calculate machines from standard minutes', type: 'checkbox', hint: 'Off: the planner enters the machines and operators. On: the earlier calculation from standard minutes, efficiency and manpower ratios applies.' },
      ],
    },
    {
      id: 'contact',
      label: 'Contact',
      fields: [
        { name: 'address', label: 'Address', type: 'textarea' },
        { name: 'phone', label: 'Phone' },
        { name: 'email', label: 'Email' },
      ],
    },
    {
      id: 'hours',
      label: 'Opening hours',
      fields: DAYS.flatMap(([day, label]) => [
        { name: `hours.${day}.closed`, label: `${label}: closed`, type: 'checkbox' as const },
        { name: `hours.${day}.open`, label: `${label}: opens`, hint: 'HH:MM, 24-hour' },
        { name: `hours.${day}.close`, label: `${label}: closes`, hint: 'HH:MM, 24-hour' },
      ]),
    },
    {
      id: 'social',
      label: 'Social links',
      fields: SOCIAL.map(([network, label]) => ({ name: `social_links.${network}`, label, hint: 'Full URL, https://...' })),
    },
  ],
}

/** The API keys the form owns (the top-level part of each field path). */
export function settingsKeys(config: SingletonConfig): string[] {
  const keys = config.tabs.flatMap((tab) => tab.fields).flatMap((f) => [f.name.split('.')[0]!, ...(f.bilingual ? [`${f.name}_2nd`] : [])])

  return [...new Set(keys)]
}
