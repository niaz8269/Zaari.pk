<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BackInStockMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public \App\Models\ProductVariant $variant) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->variant->product->name.' is back in stock');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.back-in-stock', text: 'emails.back-in-stock-text');
    }
}
