<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Correo del proceso de admisión: un saludo, unos párrafos y, si aplica, un botón con enlace. */
class AdmissionMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param list<string> $lines */
    public function __construct(
        public string $institution,
        public string $title,
        public string $greeting,
        public array $lines,
        public ?string $actionLabel = null,
        public ?string $actionUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title.' · '.$this->institution);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.admission', text: 'emails.admission-text');
    }
}
