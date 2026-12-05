<?php

namespace App\Notifications;

use App\Models\SecurityEvent;
use App\Services\Security\IpLocation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Something serious on the Security page. Sent through TeamNotifier at most
 * once per kind of event every half hour (SecurityMonitor::alert()).
 */
class SecurityAlertNotification extends Notification
{
    use Queueable;

    public function __construct(public SecurityEvent $event) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Security alert: '.$this->event->label())
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->event->summary)
            ->line('Address: '.($this->event->ip_address ?? 'unknown').' · '.$this->event->created_at?->timezone('Africa/Lagos')->format('j M Y, g:ia'));

        if ($this->event->device) {
            $mail->line('Device: '.$this->event->device);
        }

        if ($this->event->location) {
            $credit = IpLocation::attribution();
            $mail->line('Roughly where: '.$this->event->location.($credit ? " ({$credit['text']}, {$credit['url']})" : ''));
        }

        if ($this->event->path) {
            $mail->line('Page: '.$this->event->path);
        }

        return $mail
            ->line('Anything more of the same kind in the next half hour is on the Security page rather than in another email.')
            ->action('Open the Security page', route('super-admin.security.index'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Security alert: '.$this->event->label(),
            'body' => $this->event->summary,
            'url' => route('super-admin.security.index'),
        ];
    }
}
