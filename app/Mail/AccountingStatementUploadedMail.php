<?php

namespace App\Mail;

use App\Models\AccountingStatement;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccountingStatementUploadedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public AccountingStatement $statement,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Estado de cuenta de {$this->statement->periodLabel()} pendiente de aprobación",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.accounting.uploaded',
        );
    }
}
