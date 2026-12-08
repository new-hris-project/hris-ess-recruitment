<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ESSEmail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param string      $body          Dynamic message text (plain text, line breaks are kept).
     * @param string|null $subjectLine   Email subject; defaults to "Employee Self Service".
     * @param string|null $recipientName Name used in the greeting ("Dear {name},").
     * @param array       $details       Optional label => value rows shown in a table,
     *                                   e.g. ['Leave Type' => 'Annual', 'Date' => '1-3 Nov 2026'].
     * @param string|null $actionUrl     Optional button link.
     * @param string|null $actionText    Optional button label (default "Open ESS").
     * @param array       $attachments   Optional files: either a path string, or
     *                                   ['path' => '...', 'name' => 'display.pdf'].
     */
    public function __construct(
        public string $body,
        public ?string $subjectLine = null,
        public ?string $recipientName = null,
        public array $details = [],
        public ?string $actionUrl = null,
        public ?string $actionText = null,
        public array $attachmentFiles = [],
    ) {
        //
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine ?: 'Employee Self Service',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.ess',
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return collect($this->attachmentFiles)->map(function ($file) {
            $path = is_array($file) ? $file['path'] : $file;
            $attachment = Attachment::fromPath($path);

            if (is_array($file) && !empty($file['name'])) {
                $attachment->as($file['name']);
            }

            return $attachment;
        })->all();
    }
}
