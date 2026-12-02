<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Mail de avisos (uno por evento o un digest diario). Para no dejar datos
 * personales en el log de mails, solo incluye tipo, fecha y número de contrato.
 */
class EventAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param  array<int, array{event: \App\Models\ContractEvent, days_left: int, late: bool}>  $items */
    public function __construct(public User $user, public array $items, public bool $digest)
    {
    }

    public function build(): static
    {
        $subject = $this->digest
            ? 'Resumen diario: '.count($this->items).' '.(count($this->items) === 1 ? 'aviso' : 'avisos').' de contratos'
            : 'Aviso: '.\App\Services\EventGenerator::typeLabel($this->items[0]['event']->type).' del contrato #'.$this->items[0]['event']->contract_id;

        return $this->subject($subject)->view('mail.event-alert', [
            'items' => $this->items,
            'frontend' => rtrim(config('contracts.frontend_url'), '/'),
        ]);
    }
}
