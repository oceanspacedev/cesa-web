<?php

namespace App\Http\Controllers;

use Barryvdh\Debugbar\Facades\Debugbar;
use Illuminate\View\View;
use Webkul\PluginManager\Package;

class CesaHomeController extends Controller
{
    /**
     * All registered CESA internal applications.
     *
     * An app that also ships as a mobile app lists its store pages in `ios_url`
     * and `android_url`; the launcher opens those instead of `url` on a phone
     * or tablet running that system.
     *
     * @var array<int, array{key: string, name: string, description: string, url: string, color: string, icon: string, always_show: bool, local_only?: bool, logo_key?: string, ios_url?: string, android_url?: string}>
     */
    protected array $apps = [
        [
            'key'         => 'form-transfer',
            'name'        => 'Form Transfer',
            'description' => 'Pengajuan transfer dana',
            'url'         => '/form',
            'color'       => 'blue',
            'icon'        => 'transfer',
            'always_show' => false,
        ],
        [
            'key'         => 'lead',
            'name'        => 'LEAD',
            'description' => 'Pengelolaan prospek toko',
            'url'         => '/lead',
            'color'       => 'teal',
            'icon'        => 'lead',
            'always_show' => false,
        ],
        [
            'key'         => 'rekrutmen',
            'name'        => 'Man Power',
            'description' => 'Permintaan tenaga kerja',
            'url'         => '/man-power',
            'color'       => 'purple',
            'icon'        => 'manpower',
            'always_show' => false,
        ],
        [
            'key'         => 'exit-clearance',
            'name'        => 'Exit Clearance',
            'description' => 'Proses offboarding karyawan',
            'url'         => '/exit-clearance',
            'color'       => 'amber',
            'icon'        => 'exit',
            'always_show' => false,
        ],
        [
            'key'         => 'odoo',
            'name'        => 'Odoo MKLI',
            'description' => 'Sistem ERP Odoo',
            'url'         => 'http://30.30.30.39:8069/',
            'color'       => 'purple',
            'icon'        => 'odoo',
            'always_show' => true,
            'local_only'  => true,
        ],
        [
            'key'         => 'odoo-mmi',
            'name'        => 'Odoo MMI',
            'description' => 'Sistem ERP Odoo',
            'url'         => 'http://30.30.30.32:8069/web/login',
            'logo_key'    => 'odoo',
            'color'       => 'purple',
            'icon'        => 'odoo',
            'always_show' => true,
            'local_only'  => true,
        ],
        [
            'key'         => 'helpdesk',
            'name'        => 'Helpdesk',
            'description' => 'Tiket & dukungan internal',
            'url'         => 'https://helpdesk.completeselular.com/',
            'color'       => 'red',
            'icon'        => 'helpdesk',
            'always_show' => true,
        ],
        [
            'key'         => 'dnd',
            'name'        => 'DND',
            'description' => 'Aplikasi internal DND',
            'url'         => 'https://dnd.completeselular.com/',
            'color'       => 'navy',
            'icon'        => 'dnd',
            'always_show' => true,
        ],
        [
            'key'         => 'gais',
            'name'        => 'GAIS',
            'description' => 'Aplikasi internal GAIS (SUMO & Shelf)',
            'url'         => 'https://gais.oceanspace.co.id/',
            'color'       => 'blue',
            'icon'        => 'shelf',
            'always_show' => true,
        ],
        [
            'key'         => 'modul',
            'name'        => 'MODUL',
            'description' => 'Aplikasi internal MODUL',
            'url'         => 'https://modul.oceanspace.co.id/',
            'color'       => 'green',
            'icon'        => 'shelf',
            'always_show' => true,
        ],
        [
            'key'         => 'ontime',
            'name'        => 'ONTIME',
            'description' => 'Aplikasi internal ONTIME',
            'url'         => 'https://ontime.oceanspace.co.id/',
            'ios_url'     => 'https://apps.apple.com/id/app/ontime-by-ocean-space/id6837040264',
            'android_url' => 'https://play.google.com/store/apps/details?id=co.id.oceanspace.ontime',
            'color'       => 'red',
            'icon'        => 'shelf',
            'always_show' => true,
        ],
        [
            'key'         => 'lms',
            'name'        => 'LMS',
            'description' => 'Learning Management System',
            'url'         => 'https://lms.oceanspace.co.id/',
            'color'       => 'green',
            'icon'        => 'shelf',
            'always_show' => true,
        ],
        [
            'key'         => 'scm-customer',
            'name'        => 'SCM Customer',
            'description' => 'Aplikasi internal SCM Customer',
            'url'         => 'https://scm-customer.oceanspace.co.id/',
            'color'       => 'blue',
            'icon'        => 'shelf',
            'always_show' => true,
        ],
        [
            'key'         => 'scm-arsip',
            'name'        => 'SCM Arsip',
            'description' => 'Arsip dokumen pajak (SCM TaxVault)',
            'url'         => 'https://scm-arsip.oceanspace.co.id/',
            'color'       => 'blue',
            'icon'        => 'shelf',
            'always_show' => true,
        ],
        [
            'key'         => 'iams',
            'name'        => 'IAMS',
            'description' => 'Internal Audit Management System',
            'url'         => 'https://iams.completeselular.com/',
            'color'       => 'indigo',
            'icon'        => 'iams',
            'always_show' => true,
        ],
        [
            'key'         => 'wms',
            'name'        => 'WMS',
            'description' => 'Warehouse Management System',
            'url'         => 'https://wms.oceanspace.co.id/',
            'ios_url'     => 'https://apps.apple.com/id/app/sam-sales-assistant-mobile/id6756772767',
            'android_url' => 'https://play.google.com/store/apps/details?id=com.mediaselularindonesia.sam',
            'color'       => 'indigo',
            'icon'        => 'dnd',
            'always_show' => true,
        ],
        [
            'key'         => 'sam',
            'name'        => 'SAM',
            'description' => 'Sistem Aktivasi & Monitoring',
            'url'         => 'https://sam.mediaselularindonesia.com/',
            'ios_url'     => 'https://apps.apple.com/id/app/sam-sales-assistant-mobile/id6756772767',
            'android_url' => 'https://play.google.com/store/apps/details?id=com.mediaselularindonesia.sam',
            'color'       => 'orange',
            'icon'        => 'sam',
            'always_show' => true,
        ],
        [
            'key'         => 'cloud-busdev',
            'name'        => 'Cloud',
            'description' => 'Penyimpanan file Busdev',
            'url'         => 'http://csa1.completeselular.com/owncloud/',
            'color'       => 'sky',
            'icon'        => 'cloud',
            'always_show' => true,
        ],
        [
            'key'         => 'cloudreve',
            'name'        => 'Cloudreve',
            'description' => 'Penyimpanan dan berbagi file',
            'url'         => 'http://csa1.completeselular.com:5212/',
            'color'       => 'sky',
            'icon'        => 'cloud',
            'always_show' => true,
        ],
        [
            'key'         => 'n8n',
            'name'        => 'n8n',
            'description' => 'Otomasi alur kerja',
            'url'         => 'https://n8n.completeselular.com/',
            'color'       => 'pink',
            'icon'        => 'n8n',
            'always_show' => true,
        ],
    ];

    /**
     * Display the CESA app launcher home page.
     */
    public function index(): View
    {
        if (class_exists(Debugbar::class)) {
            Debugbar::disable();
        }

        $visibleApps = collect($this->apps)
            ->filter(fn (array $app) => $app['always_show'] || ! str_starts_with($app['url'], 'http') || Package::isPluginInstalled($app['key']))
            ->values()
            ->toArray();

        if (Package::isPluginInstalled('waste')) {
            array_splice($visibleApps, 1, 0, [[
                'key'         => 'waste',
                'name'        => 'Waste',
                'description' => 'Laporan waste dan adjustment outlet',
                'url'         => route('waste.public.index'),
                'color'       => 'green',
                'icon'        => 'waste',
                'always_show' => false,
            ]]);
        }

        if (Package::isPluginInstalled('id-card')) {
            $visibleApps[] = [
                'key'         => 'id-card',
                'name'        => 'ID Card',
                'description' => 'Pembuatan ID card Sales dan Kurir',
                'url'         => route('id-card.public.form'),
                'color'       => 'blue',
                'icon'        => 'employee',
                'always_show' => false,
            ];
        }

        return view('cesa-home', [
            'apps' => $visibleApps,
        ]);
    }
}
