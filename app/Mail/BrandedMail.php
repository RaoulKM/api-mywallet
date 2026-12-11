<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Every MyWallet e-mail: one branded HTML layout (resources/views/mail/layout.blade.php)
 * plus a plain-text part. $template is a view under resources/views/mail/ and also the
 * key of its strings in lang/{en,fr}/mail.php. Sent in the locale of the current request.
 */
class BrandedMail extends Mailable
{
    use Queueable;

    public function __construct(public string $template, public array $data = [])
    {
        $this->locale(app()->getLocale());
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.'.$this->template.'.subject', $this->data));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.'.$this->template,
            text: 'mail.text',
            with: ['t' => $this->template, 'd' => $this->data],
        );
    }
}
