<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

class OperationalEventMail extends Mailable
{
    public const TITLES = [
        'quote_prepared' => 'Orçamento disponível para aprovação',
        'quote_approved' => 'Confirmação de aprovação do orçamento',
        'quote_rejected' => 'Confirmação de recusa do orçamento',
        'ready_for_delivery' => 'Equipamento pronto para retirada',
        'assigned' => 'Nova ordem de serviço atribuída',
        'order_overdue' => 'Ordem de serviço com prazo vencido',
    ];

    public function __construct(public string $deliveryId, public string $eventType, public string $systemUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: self::TITLES[$this->eventType].' | Controle de Serviços');
    }

    public function headers(): Headers
    {
        return new Headers(messageId: 'operational-'.$this->deliveryId.'@'.parse_url($this->systemUrl, PHP_URL_HOST));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.operational.event', text: 'emails.operational.event-text', with: ['eventTitle' => self::TITLES[$this->eventType]]);
    }
}
