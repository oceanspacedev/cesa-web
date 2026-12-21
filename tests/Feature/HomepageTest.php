<?php

test('homepage renders successfully and opens external links in a new tab', function () {
    $response = $this->get('/');

    $response->assertStatus(200);

    // External links should have target="_blank" and rel="noopener noreferrer"
    $response->assertSee('href="https://helpdesk.completeselular.com/"', false);
    $response->assertSee('href="https://sam.mediaselularindonesia.com/"', false);
    $response->assertSee('href="http://csa1.completeselular.com/owncloud/"', false);
    $response->assertSee('id="app-cloud-busdev"', false);
    $response->assertSee('>Cloud<', false);
    $response->assertSee('href="https://n8n.completeselular.com/"', false);
    $response->assertSee('id="app-n8n"', false);
    $response->assertSee('>n8n<', false);
    $response->assertSee('href="https://iams.completeselular.com/"', false);
    $response->assertSee('id="app-iams"', false);
    $response->assertSee('IAMS', false);
    $response->assertSee('Internal Audit Management System', false);
    expect($response->getContent())->not->toMatch('/id="app-iams"[^>]*data-local-only/');
    expect($response->getContent())->not->toMatch('/id="app-n8n"[^>]*data-local-only/');
    expect($response->getContent())->not->toMatch('/id="app-cloud-busdev"[^>]*data-local-only/');
    $response->assertDontSee('https://odoo.completeselular.com/', false);
    expect($response->getContent())->toMatch('/\.local-network-dialog\s*\{[^}]*margin:\s*auto/s');
    expect($response->getContent())->not->toMatch('/id="app-helpdesk"[^>]*data-local-only/');
    $response->assertSee('target="_blank"', false);
    $response->assertSee('rel="noopener noreferrer"', false);

    $response->assertSee('href="https://gais.oceanspace.co.id/"', false);
    $response->assertSee('id="app-gais"', false);
    $response->assertSee('svg/gais.svg', false);
    $response->assertSee('svg/helpdesk.svg', false);
    $response->assertSee('svg/dnd.svg', false);
    $response->assertSee('href="https://modul.oceanspace.co.id/"', false);
    $response->assertSee('id="app-modul"', false);
    $response->assertSee('svg/modul.svg', false);
    $response->assertSee('href="https://ontime.oceanspace.co.id/"', false);
    $response->assertSee('id="app-ontime"', false);
    $response->assertSee('svg/ontime.svg', false);
    $response->assertSee('href="https://scm-customer.oceanspace.co.id/"', false);
    $response->assertSee('id="app-scm-customer"', false);
    $response->assertSee('svg/scm-customer.svg', false);
    $response->assertSee('href="https://scm-arsip.oceanspace.co.id/"', false);
    $response->assertSee('svg/scm-arsip.svg', false);
    $response->assertSee('href="https://wms.oceanspace.co.id/"', false);
    $response->assertSee('id="app-wms"', false);
    $response->assertSee('svg/wms.svg', false);
    $response->assertSee('href="https://lms.oceanspace.co.id/"', false);
    $response->assertSee('id="app-lms"', false);
    $response->assertSee('svg/lms.svg', false);
    $response->assertDontSee('sumo.completeselular.com', false);
    $response->assertDontSee('shelf.completeselular.com', false);

    expect(strpos($response->getContent(), 'id="app-exit-clearance"'))
        ->toBeLessThan(strpos($response->getContent(), 'id="app-helpdesk"'));

    $appOrder = ['exit-clearance', 'odoo', 'odoo-mmi', 'helpdesk', 'dnd', 'gais', 'modul', 'ontime', 'lms', 'scm-customer', 'scm-arsip', 'iams', 'wms', 'sam', 'cloud-busdev', 'cloudreve', 'n8n'];
    $positions = array_map(fn (string $key) => strpos($response->getContent(), 'id="app-'.$key.'"'), $appOrder);
    expect($positions)->toBe(collect($positions)->sort()->values()->all());

    // Internal links should also be visible
    $response->assertSee('href="/form"', false);
});

test('the launcher opens Cloudreve in a new tab and shows the Cloudreve icon', function () {
    $content = $this->get('/')->assertOk()->getContent();

    expect(preg_match('/<a\b[^>]*id="app-cloudreve"[^>]*>(.*?)<\/a>/s', $content, $card))->toBe(1);

    expect($card[0])
        ->toContain('href="http://csa1.completeselular.com:5212/"')
        ->toContain('target="_blank"')
        ->toContain('rel="noopener noreferrer"')
        ->toContain('svg/cloudreve.svg')
        ->toContain('alt="Cloudreve"')
        ->toContain('>Cloudreve<')
        ->not->toContain('data-local-only');
});

test('both Odoo cards link to their own server and show the office WiFi warning', function (): void {
    $content = $this->get('/')
        ->assertOk()
        ->assertSee('hanya terbuka lewat jaringan WiFi kantor.')
        ->assertSee('Buka ')
        ->getContent();

    $cards = [
        'odoo' => [
            'name' => 'Odoo MKLI',
            'url'  => 'http://30.30.30.39:8069/',
        ],
        'odoo-mmi' => [
            'name' => 'Odoo MMI',
            'url'  => 'http://30.30.30.32:8069/web/login',
        ],
    ];

    foreach ($cards as $key => $expected) {
        expect(preg_match('/<a\b[^>]*id="app-'.$key.'"[^>]*>(.*?)<\/a>/s', $content, $card))->toBe(1);

        expect($card[0])
            ->toContain('href="'.$expected['url'].'"')
            ->toContain('data-local-only="'.$expected['name'].'"')
            ->toContain('target="_blank"')
            ->toContain('rel="noopener noreferrer"')
            ->toContain('svg/odoo.svg')
            ->toContain('alt="'.$expected['name'].'"')
            ->toContain('>'.$expected['name'].'<');
    }
});

test('apps that ship as mobile apps carry their store pages next to the web link', function () {
    $content = $this->get('/')->assertOk()->getContent();

    $samIos = 'https://apps.apple.com/id/app/sam-sales-assistant-mobile/id6756772767';
    $samAndroid = 'https://play.google.com/store/apps/details?id=com.mediaselularindonesia.sam';

    $cards = [
        'sam' => [
            'web'     => 'https://sam.mediaselularindonesia.com/',
            'ios'     => $samIos,
            'android' => $samAndroid,
        ],
        'wms' => [
            'web'     => 'https://wms.oceanspace.co.id/',
            'ios'     => $samIos,
            'android' => $samAndroid,
        ],
        'ontime' => [
            'web'     => 'https://ontime.oceanspace.co.id/',
            'ios'     => 'https://apps.apple.com/id/app/ontime-by-ocean-space/id6837040264',
            'android' => 'https://play.google.com/store/apps/details?id=co.id.oceanspace.ontime',
        ],
    ];

    foreach ($cards as $key => $urls) {
        expect(preg_match('/<a\b[^>]*id="app-'.$key.'"[^>]*>/s', $content, $match))->toBe(1);

        // Without JavaScript, and on a computer, the card still opens the web app.
        expect($match[0])
            ->toContain('href="'.$urls['web'].'"')
            ->toContain('data-ios-url="'.$urls['ios'].'"')
            ->toContain('data-android-url="'.$urls['android'].'"');
    }

    expect(preg_match('/<a\b[^>]*id="app-helpdesk"[^>]*>/s', $content, $helpdesk))->toBe(1);
    expect($helpdesk[0])->not->toContain('data-ios-url')->not->toContain('data-android-url');
});
