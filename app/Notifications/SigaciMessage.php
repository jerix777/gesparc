<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Courriel SIGACI générique : un objet, quelques lignes, un bouton vers la page concernée. */
class SigaciMessage extends Notification
{
    use Queueable;

    /** @param  string[]  $lines */
    public function __construct(
        public string $subject,
        public array $lines,
        public string $actionText,
        public string $actionUrl,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // Nom de l'application de la juridiction du destinataire (envoi hors requête : file d'attente, tâche planifiée).
        $b = \App\Models\Setting::branding($notifiable->institution ?? null);
        $mail = (new MailMessage)
            ->subject('['.$b['sigle'].'] '.$this->subject)
            ->greeting('Bonjour '.$notifiable->name.',');
        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->action($this->actionText, $this->actionUrl)
            ->salutation('— '.$b['sigle'].', '.$b['nom']."\nMessage automatique, merci de ne pas y répondre.");
    }
}
