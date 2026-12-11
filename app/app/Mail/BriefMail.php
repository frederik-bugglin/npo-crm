<?php

namespace App\Mail;

use App\Models\Organisation;
use App\Models\Vorlage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A letter as e-mail: the text in the body, the letter with payment part as PDF attachment (an invitation carries its documents). */
class BriefMail extends Mailable
{
    // Private on purpose: public properties go into the view and would override the data passed there.
    public function __construct(private Organisation $organisation, private array $brief, private string $pdf, private string $art) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(config('mail.from.address'), $this->organisation->name),
            replyTo: $this->organisation->email ? [new Address($this->organisation->email, $this->organisation->name)] : [],
            subject: $this->brief['betreff'],
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.brief', with: [
            'absaetze' => $this->brief['mail_absaetze'] ?? $this->brief['absaetze'],
            'zusatz' => Vorlage::absaetze($this->brief['mail_zusatz'] ?? ''),
            'unterschriften' => $this->brief['unterschriften'] ?? [],
            'organisation' => $this->organisation->name,
        ]);
    }

    public function attachments(): array
    {
        // These mails already say everything; a PDF of the letter would add nothing.
        if (in_array($this->art, ['selbstpflege', 'rundschreiben', 'abstimmung'], true)) {
            return [];
        }
        // An invitation stands in the mail itself; it carries the meeting documents instead.
        if ($this->art === 'einladung') {
            return array_map(fn (array $a) => Attachment::fromStorageDisk('local', $a['pfad'])->as($a['dateiname'])->withMime($a['mime']), $this->brief['anhaenge'] ?? []);
        }

        return [Attachment::fromData(fn () => $this->pdf, str($this->brief['betreff'])->slug().'.pdf')->withMime('application/pdf')];
    }
}
