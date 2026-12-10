<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** E-mails automatiques des candidatures point relais (accusé, bienvenue, refus, précision, relance). */
class RelaisMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<string, mixed> $donnees */
    public function __construct(public string $vue, public string $sujet, public array $donnees = [])
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->sujet,
            replyTo: [new Address('contact@swapiles.com', "Swap'Îles")],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.relais.' . $this->vue, with: $this->donnees);
    }
}
