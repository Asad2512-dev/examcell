<?php

namespace App\Notifications;

use App\Services\Demo\DemoDataset;
use App\Services\RecoveryMail;
use App\Services\Settings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WorkflowNotice extends Notification
{
    public function __construct(public string $title, public string $message, public string $url = '/') {}

    public function via($notifiable)
    {
        if (! Settings::noticeEnabled($this->title)) {
            return [];
        }
        $channels = ['database'];
        if (! DemoDataset::user($notifiable) && config('automation.email') && app(RecoveryMail::class)->ready()) {
            $notifiable->notify((new WorkflowEmail($this->title, $this->message, $this->url))->afterCommit());
        }

        return $channels;
    }

    public function toMail($notifiable)
    {
        $mail = app(RecoveryMail::class);
        $sender = $mail->sender();

        return (new MailMessage)->mailer($mail->prepare())->from($sender['address'], $sender['name'])->subject($this->title)->line($this->message)->action('Open ExamCell', url($this->url));
    }

    public function toArray($notifiable)
    {
        return ['title' => $this->title, 'message' => $this->message, 'url' => $this->url];
    }
}
