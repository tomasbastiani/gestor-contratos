<?php

namespace App\Notifications;

use App\Models\ContractEvent;
use App\Services\EventGenerator;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Notificación interna (campana) de un evento próximo. */
class EventAlert extends Notification
{
    use Queueable;

    public function __construct(public ContractEvent $event, public int $daysLeft, public bool $late)
    {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return [
            'event_id' => $this->event->id,
            'contract_id' => $this->event->contract_id,
            'type' => $this->event->type,
            'type_label' => EventGenerator::typeLabel($this->event->type),
            'title' => $this->event->title,
            'due_date' => $this->event->due_date->toDateString(),
            'days_left' => $this->daysLeft,
            'late' => $this->late,
        ];
    }
}
