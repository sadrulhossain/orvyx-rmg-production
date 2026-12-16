<?php

/*
|--------------------------------------------------------------------------
| Settings
|--------------------------------------------------------------------------
|
| The only place settings are declared: key => definition. A definition has
|   type    string|text|email|boolean|integer|json|image|secret
|   default value used until the setting is edited (never stored just to hold it)
|   rules   Laravel validation rules for the value (PATCH sends only changed keys)
|   nested  rules for sub-keys of a json value, e.g. 'hours.*.closed'
|   public  true = included in GET /public/settings (secrets can never be public)
| Types: `image` settings are changed only through their upload endpoint; `secret`
| settings are stored encrypted, write-only (the API says whether one is set, never its value).
|
*/

$open = ['open' => '09:00', 'close' => '17:00', 'closed' => false];
$closed = ['open' => null, 'close' => null, 'closed' => true];
$days = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

return [

    'settings' => [
        'site_name' => ['type' => 'string', 'default' => 'RMG Production', 'public' => true, 'rules' => ['required', 'string', 'max:120']],
        'tagline' => ['type' => 'string', 'default' => 'Order plan to packing and delivery', 'public' => true, 'rules' => ['nullable', 'string', 'max:255']],
        'timezone' => ['type' => 'string', 'default' => 'Asia/Dhaka', 'public' => false, 'rules' => ['required', 'timezone:all']],
        'alert_emails' => ['type' => 'boolean', 'default' => false, 'public' => false, 'rules' => ['required', 'boolean']],
        'logo' => ['type' => 'image', 'default' => null, 'public' => true],
        'favicon' => ['type' => 'image', 'default' => null, 'public' => true],
        'currency' => ['type' => 'string', 'default' => 'BDT', 'public' => true, 'rules' => ['nullable', 'string', 'max:10']],
        'currency_symbol' => ['type' => 'string', 'default' => '৳', 'public' => true, 'rules' => ['nullable', 'string', 'max:10']],
        'address' => ['type' => 'text', 'default' => null, 'public' => true, 'rules' => ['nullable', 'string', 'max:500']],
        'phone' => ['type' => 'string', 'default' => null, 'public' => true, 'rules' => ['nullable', 'string', 'max:40']],
        'email' => ['type' => 'email', 'default' => null, 'public' => true, 'rules' => ['nullable', 'email', 'max:255']],
        'hours' => [
            'type' => 'json',
            'default' => array_combine($days, [$open, $open, $open, $open, $open, $closed, $closed]),
            'public' => true,
            'rules' => ['nullable', 'array:'.implode(',', $days)],
            'nested' => [
                'hours.*' => ['array:open,close,closed'],
                'hours.*.closed' => ['required', 'boolean'],
                'hours.*.open' => ['nullable', 'date_format:H:i'],
                'hours.*.close' => ['nullable', 'date_format:H:i'],
            ],
        ],
        // Support people added to a line as a share of its operators (percent, rounded up), and supervisors per line.
        'manpower_rules' => [
            'type' => 'json',
            'default' => ['helper_percent' => 15, 'quality_percent' => 10, 'supervisors' => 1],
            'public' => false,
            'rules' => ['required', 'array:helper_percent,quality_percent,supervisors'],
            'nested' => [
                'manpower_rules.helper_percent' => ['sometimes', 'required', 'integer', 'between:0,100'],
                'manpower_rules.quality_percent' => ['sometimes', 'required', 'integer', 'between:0,100'],
                'manpower_rules.supervisors' => ['sometimes', 'required', 'integer', 'between:0,10'],
            ],
        ],
        // Off: the planner enters machines and operators. On: the machines needed come from standard minutes and an efficiency percent.
        'calculated_line_setup' => ['type' => 'boolean', 'default' => false, 'public' => false, 'rules' => ['required', 'boolean']],
        // The floor model: how many machines fit, against the lines the planner has.
        'floor_area_sqft' => ['type' => 'integer', 'default' => 25000, 'public' => false, 'rules' => ['required', 'integer', 'min:0', 'max:100000000']],
        'floor_lines' => ['type' => 'integer', 'default' => 25, 'public' => false, 'rules' => ['required', 'integer', 'min:0', 'max:1000']],
        'machines_per_line' => ['type' => 'integer', 'default' => 40, 'public' => false, 'rules' => ['required', 'integer', 'min:0', 'max:1000']],
        'machine_footprint_sqft' => ['type' => 'integer', 'default' => 25, 'public' => false, 'rules' => ['required', 'integer', 'min:1', 'max:10000']],
        'production_hours_per_day' => ['type' => 'integer', 'default' => 8, 'public' => false, 'rules' => ['required', 'integer', 'min:1', 'max:24']],
        // The work calendar: hours are whole hours of the day, 0 to 24. A break whose start equals its end is not a break.
        'shift_start_hour' => ['type' => 'integer', 'default' => 8, 'public' => false, 'rules' => ['required', 'integer', 'between:0,23']],
        'shift_end_hour' => ['type' => 'integer', 'default' => 18, 'public' => false, 'rules' => ['required', 'integer', 'between:1,24']],
        'break1_start_hour' => ['type' => 'integer', 'default' => 13, 'public' => false, 'rules' => ['required', 'integer', 'between:0,24']],
        'break1_end_hour' => ['type' => 'integer', 'default' => 14, 'public' => false, 'rules' => ['required', 'integer', 'between:0,24']],
        'break2_start_hour' => ['type' => 'integer', 'default' => 16, 'public' => false, 'rules' => ['required', 'integer', 'between:0,24']],
        'break2_end_hour' => ['type' => 'integer', 'default' => 17, 'public' => false, 'rules' => ['required', 'integer', 'between:0,24']],
        'overtime_start_hour' => ['type' => 'integer', 'default' => 18, 'public' => false, 'rules' => ['required', 'integer', 'between:0,24']],
        'overtime_end_hour' => ['type' => 'integer', 'default' => 20, 'public' => false, 'rules' => ['required', 'integer', 'between:0,24']],
        // Manufacturing cost heads of a new quotation, saved from a quotation: {currency, exchange_rate, heads}.
        'quotation_cost_defaults' => ['type' => 'json', 'default' => null, 'public' => false, 'rules' => ['nullable', 'array:currency,exchange_rate,heads']],
        'social_links' => [
            'type' => 'json',
            'default' => [],
            'public' => true,
            'rules' => ['nullable', 'array:facebook,instagram,x,linkedin,youtube,tiktok,whatsapp'],
            'nested' => ['social_links.*' => ['nullable', 'url', 'max:255']],
        ],
    ],

];
