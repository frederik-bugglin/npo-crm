<?php

namespace App\Mail;

use App\Models\Eingangsrechnung;
use App\Models\Organisation;
use App\Support\Betrag;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells the cashier that expenses came in and wait to be checked. */
class SpesenEingangMail extends Mailable
{
    public function __construct(private Organisation $organisation, private Eingangsrechnung $rechnung) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(config('mail.from.address'), $this->organisation->name),
            subject: "Neue Spesen von {$this->rechnung->lieferant}",
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.spesen-eingang', with: [
            'name' => $this->rechnung->lieferant,
            'betrag' => Betrag::mitWaehrung($this->rechnung->betrag_rappen),
            'anzahl' => count($this->rechnung->positionen ?? []),
            'link' => route('buchhaltung.rechnungen.zeigen', $this->rechnung),
            'organisation' => $this->organisation->name,
        ]);
    }
}
