<?php

namespace Cesa\ExitClearance\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RequestDeletedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array{uid: string|null, name: string|null, department: string|null, position: string|null, deleted_by: string|null}  $details
     */
    public function __construct(
        protected array $details,
        protected ?string $approverName,
        protected ?string $approverTitle,
    ) {
        $this->onQueue(config('exit-clearance.notifications.queue', 'notifications'));
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $prefix = config('exit-clearance.notifications.mail.subject_prefix', '[Exit Clearance]');
        $subject = trim(sprintf('%s Exit Clearance %s Dihapus', $prefix, $this->details['uid'] ?? ''));

        return (new MailMessage)
            ->subject($subject)
            ->view('exit-clearance::mail.request-deleted', [
                'details'       => $this->details,
                'approverName'  => $this->approverName,
                'approverTitle' => $this->approverTitle,
            ]);
    }
}
