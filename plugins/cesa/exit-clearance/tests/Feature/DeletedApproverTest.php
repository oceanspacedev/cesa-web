<?php

namespace Cesa\ExitClearance\Tests\Feature;

use App\Models\User;
use Cesa\ExitClearance\Filament\Resources\RequestResource;
use Cesa\ExitClearance\Livewire\PublicExitClearanceApprovalPage;
use Cesa\ExitClearance\Livewire\PublicExitClearanceProgressPage;
use Cesa\ExitClearance\Models\Approver;
use Cesa\ExitClearance\Models\Request;
use Cesa\ExitClearance\Services\ExitClearanceRequestService;
use Cesa\ExitClearance\Tests\ExitClearanceTestCase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use ReflectionMethod;

class DeletedApproverTest extends ExitClearanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        require base_path('plugins/cesa/exit-clearance/routes/web.php');

        $routes = app('router')->getRoutes();
        $routes->refreshNameLookups();
        $routes->refreshActionLookups();

        Notification::fake();
        Queue::fake();

        $this->travelTo(now()->setDateTime(2026, 12, 2, 10, 48));
    }

    public function test_deleting_an_approver_records_who_deleted_it_and_restoring_clears_it(): void
    {
        [, $pendingApprover] = $this->createPendingRequestWithApprovers('EXC-APD-01');

        $deleter = User::factory()->create(['name' => 'Budi Penghapus']);

        $this->actingAs($deleter);

        $pendingApprover->delete();

        $deleted = Approver::withTrashed()->findOrFail($pendingApprover->getKey());

        expect($deleted->deleted_by_id)->toBe($deleter->getKey())
            ->and($deleted->deletedBy->name)->toBe('Budi Penghapus');

        $deleted->restore();

        expect($deleted->fresh()->deleted_by_id)->toBeNull()
            ->and($deleted->fresh()->trashed())->toBeFalse();
    }

    public function test_approval_link_of_a_deleted_approver_shows_who_and_when_instead_of_not_found(): void
    {
        [$request, $pendingApprover] = $this->createPendingRequestWithApprovers('EXC-APD-02');

        $this->actingAs(User::factory()->create(['name' => 'Budi Penghapus']));

        $pendingApprover->delete();

        auth()->logout();

        $this->withoutVite();

        $this->get($this->approvalUrl($request, $pendingApprover))
            ->assertOk()
            ->assertSee('data-testid="approval-approver-deleted"', false)
            ->assertSee(__('exit-clearance::livewire/public-exit-clearance-approval-page.approver_deleted_title'))
            ->assertSee('Budi Penghapus')
            ->assertSee('2026-12-02 10:48')
            ->assertSee('EXC-APD-02')
            ->assertDontSee('data-testid="approval-action-buttons"', false);
    }

    public function test_approval_link_of_an_approver_deleted_by_an_unknown_user_says_not_recorded(): void
    {
        [$request, $pendingApprover] = $this->createPendingRequestWithApprovers('EXC-APD-03');

        $pendingApprover->delete();

        $this->withoutVite();

        $this->get($this->approvalUrl($request, $pendingApprover))
            ->assertOk()
            ->assertSee('data-testid="approval-approver-deleted"', false)
            ->assertSee(__('exit-clearance::livewire/public-exit-clearance-approval-page.deleted_by_unknown'));

        Livewire::test(PublicExitClearanceProgressPage::class, [
            'response' => $request->form_response_id,
        ])
            ->assertSee(__('exit-clearance::livewire/public-exit-clearance-progress-page.approver_deleted_info_unknown', [
                'at' => '2026-12-02 10:48',
            ]));
    }

    public function test_approver_deleted_while_the_page_was_open_cannot_approve(): void
    {
        [$request, $pendingApprover] = $this->createPendingRequestWithApprovers('EXC-APD-04');

        $component = Livewire::test(PublicExitClearanceApprovalPage::class, [
            'request'  => $request->getKey(),
            'approver' => $pendingApprover->getKey(),
        ])->assertSet('approverDeleted', false);

        $pendingApprover->delete();

        $component->call('approve');

        $pivotStatus = $request->fresh()
            ->approvers
            ->firstWhere('id', $pendingApprover->getKey())
            ->pivot
            ->status;

        expect($pivotStatus)->toBe(ExitClearanceRequestService::APPROVAL_PENDING);
    }

    public function test_approval_flow_on_public_pages_flags_deleted_approver_with_who_and_when(): void
    {
        [$request, $pendingApprover, $approvedApprover] = $this->createPendingRequestWithApprovers('EXC-APD-05');

        $this->actingAs(User::factory()->create(['name' => 'Budi Penghapus']));

        $pendingApprover->delete();

        $expectedInfo = __('exit-clearance::livewire/public-exit-clearance-progress-page.approver_deleted_info', [
            'at' => '2026-12-02 10:48',
            'by' => 'Budi Penghapus',
        ]);

        Livewire::test(PublicExitClearanceProgressPage::class, [
            'response' => $request->form_response_id,
        ])
            ->assertSee('data-testid="approval-flow-approver-deleted"', false)
            ->assertSee($expectedInfo);

        Livewire::test(PublicExitClearanceApprovalPage::class, [
            'request'  => $request->getKey(),
            'approver' => $approvedApprover->getKey(),
        ])
            ->assertSet('approverDeleted', false)
            ->assertSee('data-testid="approval-flow-approver-deleted"', false)
            ->assertSee(__('exit-clearance::livewire/public-exit-clearance-approval-page.approver_deleted_info', [
                'at' => '2026-12-02 10:48',
                'by' => 'Budi Penghapus',
            ]));
    }

    public function test_admin_approval_flow_entries_show_who_deleted_the_approver_and_when(): void
    {
        [$request, $pendingApprover] = $this->createPendingRequestWithApprovers('EXC-APD-06');

        $this->actingAs(User::factory()->create(['name' => 'Budi Penghapus']));

        $pendingApprover->delete();

        $method = new ReflectionMethod(RequestResource::class, 'getApprovalFlowEntries');

        $entries = collect($method->invoke(null, $request->fresh()));

        $deletedEntry = $entries->firstWhere('is_deleted', true);

        expect($deletedEntry['deleted_info'])->toBe(__('exit-clearance::filament/resources/request.infolist_fields.approver_deleted_info', [
            'at' => '2026-12-02 10:48',
            'by' => 'Budi Penghapus',
        ]))
            ->and($entries->firstWhere('is_deleted', false)['deleted_info'])->toBeNull();
    }

    private function approvalUrl(Request $request, Approver $approver): string
    {
        return URL::signedRoute('exit-clearance.public.approval', [
            'request'  => $request->getKey(),
            'approver' => $approver->getKey(),
        ]);
    }

    /**
     * @return array{0: Request, 1: Approver, 2: Approver}
     */
    private function createPendingRequestWithApprovers(string $formUid): array
    {
        $pendingApprover = Approver::query()->create([
            'name'  => 'Pending Approver',
            'title' => 'Audit Coordinator',
            'email' => 'pending.approver@example.com',
            'phone' => '081234567890',
        ]);

        $approvedApprover = Approver::query()->create([
            'name'  => 'Approved Approver',
            'title' => 'Personalia',
            'email' => 'approved.approver@example.com',
            'phone' => '081211111111',
        ]);

        $request = Request::query()->create([
            'name'             => 'Deleted Approver Test',
            'email'            => 'deleted-approver@example.com',
            'form_uid'         => $formUid,
            'form_response_id' => 'resp-'.$formUid,
            'form_status'      => ExitClearanceRequestService::FORM_STATUS_PENDING,
        ]);

        $request->approvers()->sync([
            $pendingApprover->getKey()  => ['status' => ExitClearanceRequestService::APPROVAL_PENDING],
            $approvedApprover->getKey() => [
                'status'      => ExitClearanceRequestService::APPROVAL_APPROVED,
                'approved_at' => now(),
            ],
        ]);

        return [$request, $pendingApprover, $approvedApprover];
    }
}
