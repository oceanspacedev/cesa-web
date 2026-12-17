<?php

namespace Cesa\ExitClearance\Tests\Feature;

use App\Models\User;
use Cesa\ExitClearance\Jobs\SendWhatsAppNotification;
use Cesa\ExitClearance\Livewire\PublicExitClearanceApprovalPage;
use Cesa\ExitClearance\Models\Approver;
use Cesa\ExitClearance\Models\Request;
use Cesa\ExitClearance\Notifications\RequestDeletedNotification;
use Cesa\ExitClearance\Services\ExitClearanceRequestService;
use Cesa\ExitClearance\Tests\ExitClearanceTestCase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

class DeletedRequestNotificationTest extends ExitClearanceTestCase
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

        config()->set('exit-clearance.notifications.mail.enabled', true);
        config()->set('exit-clearance.notifications.mail.throttle.enabled', false);
        config()->set('exit-clearance.notifications.whatsapp.enabled', true);
        config()->set('exit-clearance.notifications.whatsapp.endpoint', 'https://example.com/whatsapp');
        config()->set('exit-clearance.notifications.whatsapp.api_key', 'test-api-key');
        config()->set('exit-clearance.notifications.whatsapp.throttle.enabled', false);
    }

    public function test_deleting_a_pending_request_notifies_only_approvers_who_are_still_pending(): void
    {
        [$request, $pendingApprover] = $this->createPendingRequestWithApprovers('EXC-DEL-01');

        $deleter = User::factory()->create(['name' => 'Rina Penghapus']);

        $this->actingAs($deleter);

        $request->delete();

        expect($request->fresh()->deleted_by_id)->toBe($deleter->getKey());

        Notification::assertSentOnDemandTimes(RequestDeletedNotification::class, 1);

        Notification::assertSentOnDemand(RequestDeletedNotification::class, function (
            RequestDeletedNotification $notification,
            array $channels,
            object $notifiable,
        ) use ($pendingApprover): bool {
            $mail = $notification->toMail($notifiable);

            return ($notifiable->routes['mail'] ?? null) === $pendingApprover->email
                && str_contains($mail->subject, 'EXC-DEL-01')
                && str_contains((string) $mail->render(), 'sudah dihapus oleh Rina Penghapus');
        });

        Queue::assertPushed(SendWhatsAppNotification::class, 1);
    }

    public function test_deleting_a_finished_request_does_not_notify_approvers(): void
    {
        [$request] = $this->createPendingRequestWithApprovers('EXC-DEL-02');

        $request->update(['form_status' => ExitClearanceRequestService::FORM_STATUS_REJECTED]);

        $request->delete();

        Notification::assertNothingSent();
        Queue::assertNotPushed(SendWhatsAppNotification::class);
    }

    public function test_force_deleting_an_already_deleted_request_does_not_notify_again(): void
    {
        [$request] = $this->createPendingRequestWithApprovers('EXC-DEL-03');

        $request->delete();
        $request->forceDelete();

        Notification::assertSentOnDemandTimes(RequestDeletedNotification::class, 1);
        Queue::assertPushed(SendWhatsAppNotification::class, 1);
    }

    public function test_approval_link_of_a_deleted_request_shows_deleted_notice_instead_of_not_found(): void
    {
        [$request, $pendingApprover] = $this->createPendingRequestWithApprovers('EXC-DEL-04');

        $this->actingAs(User::factory()->create(['name' => 'Rina Penghapus']));

        $request->delete();

        auth()->logout();

        $this->withoutVite();

        $this->get(URL::signedRoute('exit-clearance.public.approval', [
            'request'  => $request->getKey(),
            'approver' => $pendingApprover->getKey(),
        ]))
            ->assertOk()
            ->assertSee('data-testid="approval-request-deleted"', false)
            ->assertSee(__('exit-clearance::livewire/public-exit-clearance-approval-page.deleted_title'))
            ->assertSee('EXC-DEL-04')
            ->assertSee('Rina Penghapus')
            ->assertDontSee('data-testid="approval-action-buttons"', false);
    }

    public function test_approver_cannot_approve_a_request_deleted_while_the_page_was_open(): void
    {
        [$request, $pendingApprover] = $this->createPendingRequestWithApprovers('EXC-DEL-05');

        $component = Livewire::test(PublicExitClearanceApprovalPage::class, [
            'request'  => $request->getKey(),
            'approver' => $pendingApprover->getKey(),
        ])->assertSet('requestDeleted', false);

        $request->delete();

        $component->call('approve');

        $pivotStatus = Request::query()
            ->withTrashed()
            ->findOrFail($request->getKey())
            ->approvers
            ->firstWhere('id', $pendingApprover->getKey())
            ->pivot
            ->status;

        expect($pivotStatus)->toBe(ExitClearanceRequestService::APPROVAL_PENDING);
    }

    /**
     * @return array{0: Request, 1: Approver}
     */
    private function createPendingRequestWithApprovers(string $formUid): array
    {
        $pendingApprover = Approver::query()->create([
            'name'  => 'Pending Approver',
            'title' => 'Personalia',
            'email' => 'pending.approver@example.com',
            'phone' => '081234567890',
        ]);

        $approvedApprover = Approver::query()->create([
            'name'  => 'Approved Approver',
            'title' => 'IT Manager',
            'email' => 'approved.approver@example.com',
            'phone' => '081211111111',
        ]);

        $request = Request::query()->create([
            'name'             => 'Deleted Request Test',
            'email'            => 'deleted-request@example.com',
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

        return [$request, $pendingApprover];
    }
}
