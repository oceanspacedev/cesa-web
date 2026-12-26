<?php

use Cesa\Rekrutmen\Enums\RequestManPowerStatus;
use Cesa\Rekrutmen\Livewire\PublicRequestManPowerForm;
use Cesa\Rekrutmen\Models\Division;
use Cesa\Rekrutmen\Models\RequestManPower;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Webkul\Support\Models\Company;

beforeEach(function (): void {
    Notification::fake();
    Http::preventStrayRequests();
    config(['rekrutmen.security.recaptcha.enabled' => false]);

    $this->company = Company::factory()->create(['is_active' => true, 'currency_id' => null]);
    $this->division = Division::query()->create([
        'name'       => 'Teknologi Informasi',
        'company_id' => $this->company->id,
        'is_active'  => true,
    ]);

    $this->payload = [
        'nama_pengaju'               => 'Rian Firmansyah',
        'email_address'              => 'rian@example.com',
        'posisi_pengaju'             => 'Head of IT',
        'company_id'                 => $this->company->id,
        'division_id'                => $this->division->id,
        'status_kebutuhan'           => 'New Hiring',
        'posisi_dibutuhkan'          => 'Backend Engineer',
        'level_pekerjaan'            => 'Staff',
        'jumlah_karyawan_dibutuhkan' => 2,
        'lokasi_penempatan'          => 'Cirebon',
        'estimasi_tanggal_join'      => now()->addMonth()->toDateString(),
        'job_description'            => 'Mengembangkan sistem internal.',
        'requirements_kualifikasi'   => 'Pengalaman Laravel.',
    ];
});

it('ignores workflow attributes supplied by anonymous manpower applicants', function (): void {
    $responseId = (string) Str::uuid();

    $this->postJson('/man-power/api/submit', [
        ...$this->payload,
        'status'             => 'approved',
        'approved_by'        => 987654,
        'job_posting_id'     => 987654,
        'status_response_id' => $responseId,
        'hold_reason'        => 'Injected workflow state',
        'held_at'            => now()->toDateTimeString(),
        'tanggal_pengajuan'  => '2000-01-01',
    ])->assertOk()->assertJson(['success' => true]);

    $request = RequestManPower::query()->sole();

    expect($request->status)->toBe(RequestManPowerStatus::PENDING)
        ->and($request->approved_by)->toBeNull()
        ->and($request->job_posting_id)->toBeNull()
        ->and($request->status_response_id)->not->toBe($responseId)
        ->and($request->hold_reason)->toBeNull()
        ->and($request->held_at)->toBeNull()
        ->and($request->tanggal_pengajuan->toDateString())->toBe(now()->toDateString());
});

it('rejects manpower statuses that cannot be stored as enum values', function (): void {
    $this->postJson('/man-power/api/submit', [
        ...$this->payload,
        'status_kebutuhan'          => 'REPLACEMENT',
        'nama_karyawan_replacement' => 'Previous Employee',
    ])->assertUnprocessable()->assertJsonValidationErrors('status_kebutuhan');

    expect(RequestManPower::query()->count())->toBe(0);
});

it('rejects a division belonging to another company', function (): void {
    $otherCompany = Company::factory()->create(['is_active' => true, 'currency_id' => null]);

    $this->postJson('/man-power/api/submit', [
        ...$this->payload,
        'company_id' => $otherCompany->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('division_id');

    expect(RequestManPower::query()->count())->toBe(0);
});

it('rejects inactive or deleted companies and divisions', function (string $target, string $state): void {
    $record = $this->{$target};

    if ($state === 'deleted') {
        $record->delete();
    } else {
        $record->update(['is_active' => false]);
    }

    $this->postJson('/man-power/api/submit', $this->payload)
        ->assertUnprocessable()->assertJsonValidationErrors($target.'_id');

    expect(RequestManPower::query()->count())->toBe(0);
})->with([
    'inactive company'  => ['company', 'inactive'],
    'deleted company'   => ['company', 'deleted'],
    'inactive division' => ['division', 'inactive'],
    'deleted division'  => ['division', 'deleted'],
]);

it('requires and verifies recaptcha on the public manpower endpoint', function (): void {
    config([
        'rekrutmen.security.recaptcha.enabled'    => true,
        'rekrutmen.security.recaptcha.site_key'   => 'test-site-key',
        'rekrutmen.security.recaptcha.secret_key' => 'test-secret-key',
    ]);

    $this->postJson('/man-power/api/submit', $this->payload)
        ->assertUnprocessable()->assertJsonValidationErrors('recaptcha_token');

    Http::fake(['www.google.com/recaptcha/api/siteverify' => Http::response(['success' => false])]);

    $this->postJson('/man-power/api/submit', [...$this->payload, 'recaptcha_token' => 'invalid-token'])
        ->assertUnprocessable()->assertJsonValidationErrors('recaptcha_token');

    expect(RequestManPower::query()->count())->toBe(0);
});

function manPowerFormFilledWith(array $payload): Testable
{
    return Livewire::test(PublicRequestManPowerForm::class)
        ->fillForm(Arr::except($payload, ['division_id']));
}

function createDivisionAction(): TestAction
{
    return TestAction::make('createDivision')->schemaComponent('division_id');
}

it('switches between choosing and adding a division only after a company is chosen', function (): void {
    $emptyCompany = Company::factory()->create(['is_active' => true, 'currency_id' => null]);

    Livewire::test(PublicRequestManPowerForm::class)
        ->assertDontSeeText(__('rekrutmen::livewire/public-request-man-power-form.actions.create_division'))
        ->set('data.company_id', $emptyCompany->id)
        ->assertActionVisible(createDivisionAction())
        ->assertSeeText(__('rekrutmen::livewire/public-request-man-power-form.actions.create_division'))
        ->callAction(createDivisionAction())
        ->assertSet('isCreatingDivision', true)
        ->assertFormFieldHidden('division_id')
        ->assertFormFieldVisible('new_division_name')
        ->set('data.new_division_name', 'Keuangan')
        ->callAction(TestAction::make('selectExistingDivision')->schemaComponent('new_division_name'))
        ->assertSet('isCreatingDivision', false)
        ->assertSet('data.new_division_name', null)
        ->assertFormFieldVisible('division_id')
        ->callAction(createDivisionAction())
        ->set('data.new_division_name', 'Keuangan')
        ->set('data.company_id', $this->company->id)
        ->assertSet('isCreatingDivision', false)
        ->assertSet('data.new_division_name', null)
        ->assertSet('data.division_id', null)
        ->assertSet('data.company_id', $this->company->id);

    expect(Division::query()->count())->toBe(1);
});

it('creates a missing division together with the manpower request', function (): void {
    manPowerFormFilledWith($this->payload)
        ->callAction(createDivisionAction())
        ->set('data.new_division_name', "  Keuangan \t  Pajak ")
        ->call('submit')
        ->assertHasNoErrors();

    $division = Division::query()->where('name', 'Keuangan Pajak')->sole();
    $request = RequestManPower::query()->sole();

    expect($division->company_id)->toBe($this->company->id)
        ->and($division->is_active)->toBeTrue()
        ->and($division->creator_id)->toBeNull()
        ->and($request->division_id)->toBe($division->id)
        ->and($request->company_id)->toBe($this->company->id)
        ->and($request->divisi)->toBe('Keuangan Pajak');
});

it('uses one division when two applicants have already started adding the same name', function (): void {
    $first = manPowerFormFilledWith($this->payload)
        ->callAction(createDivisionAction())
        ->set('data.new_division_name', 'Layanan Pelanggan');
    $second = manPowerFormFilledWith([...$this->payload, 'email_address' => 'melati@example.com'])
        ->callAction(createDivisionAction())
        ->set('data.new_division_name', '  layanan   PELANGGAN ');

    $first->call('submit')->assertHasNoErrors();
    $second->call('submit')->assertHasNoErrors();

    $division = Division::query()->where('name', 'Layanan Pelanggan')->sole();

    expect(Division::query()->count())->toBe(2)
        ->and(RequestManPower::query()->where('division_id', $division->id)->count())->toBe(2);
});

it('reuses an active division of the chosen company regardless of case', function (): void {
    $otherCompany = Company::factory()->create(['is_active' => true, 'currency_id' => null]);
    Division::query()->create(['name' => 'Keuangan', 'company_id' => $otherCompany->id, 'is_active' => true]);

    manPowerFormFilledWith($this->payload)
        ->callAction(createDivisionAction())
        ->set('data.new_division_name', ' teknologi   INFORMASI ')
        ->call('submit')
        ->assertHasNoErrors();

    expect(RequestManPower::query()->sole()->division_id)->toBe($this->division->id)
        ->and(Division::query()->where('company_id', $this->company->id)->count())->toBe(1);

    manPowerFormFilledWith($this->payload)
        ->callAction(createDivisionAction())
        ->set('data.new_division_name', 'keuangan')
        ->call('submit')
        ->assertHasNoErrors();

    $createdDivision = Division::query()->where('company_id', $this->company->id)->where('name', 'keuangan')->sole();

    expect(RequestManPower::query()->latest('id')->first()->division_id)->toBe($createdDivision->id)
        ->and(Division::query()->where('company_id', $otherCompany->id)->count())->toBe(1);
});

it('rejects unusable new division names without writing anything', function (string $name, ?string $existingState): void {
    if ($existingState !== null) {
        $existing = Division::query()->create(['name' => 'Gudang', 'company_id' => $this->company->id, 'is_active' => $existingState !== 'inactive']);

        if ($existingState === 'deleted') {
            $existing->delete();
        }
    }

    $divisionCount = Division::withTrashed()->count();

    manPowerFormFilledWith($this->payload)
        ->callAction(createDivisionAction())
        ->set('data.new_division_name', $name)
        ->call('submit')
        ->assertHasErrors('data.new_division_name');

    expect(RequestManPower::query()->count())->toBe(0)
        ->and(Division::withTrashed()->count())->toBe($divisionCount);
})->with([
    'blank'           => ['   ', null],
    'too long'        => [str_repeat('a', 256), null],
    'inactive match'  => [' gudang ', 'inactive'],
    'deleted match'   => ['GUDANG', 'deleted'],
]);

it('does not create a division when the chosen company becomes unavailable', function (): void {
    $component = manPowerFormFilledWith($this->payload)
        ->callAction(createDivisionAction())
        ->set('data.new_division_name', 'Keuangan');

    $this->company->update(['is_active' => false]);

    $component->call('submit')->assertHasErrors('data.company_id');

    expect(RequestManPower::query()->count())->toBe(0)
        ->and(Division::query()->count())->toBe(1);
});

it('verifies recaptcha before creating a new division', function (): void {
    config([
        'rekrutmen.security.recaptcha.enabled'    => true,
        'rekrutmen.security.recaptcha.site_key'   => 'test-site-key',
        'rekrutmen.security.recaptcha.secret_key' => 'test-secret-key',
    ]);
    Http::fake(['www.google.com/recaptcha/api/siteverify' => Http::response(['success' => false])]);

    manPowerFormFilledWith([...$this->payload, 'recaptcha_token' => 'invalid-token'])
        ->callAction(createDivisionAction())
        ->set('data.new_division_name', 'Keuangan')
        ->call('submit')
        ->assertHasErrors('data.recaptcha_token');

    expect(RequestManPower::query()->count())->toBe(0)
        ->and(Division::query()->count())->toBe(1);
});

it('keeps submitting with an existing division and rejects one from another company', function (): void {
    $otherCompany = Company::factory()->create(['is_active' => true, 'currency_id' => null]);
    $foreignDivision = Division::query()->create(['name' => 'Legal', 'company_id' => $otherCompany->id, 'is_active' => true]);

    manPowerFormFilledWith($this->payload)
        ->set('data.division_id', $foreignDivision->id)
        ->call('submit')
        ->assertHasErrors('data.division_id')
        ->assertSet('data.company_id', $this->company->id);

    expect(RequestManPower::query()->count())->toBe(0);

    manPowerFormFilledWith($this->payload)
        ->set('data.division_id', $this->division->id)
        ->call('submit')
        ->assertHasNoErrors();

    expect(RequestManPower::query()->sole()->division_id)->toBe($this->division->id)
        ->and(Division::query()->count())->toBe(2);
});
