<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LowStockMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public \App\Models\ProductVariant $variant) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Low stock: '.$this->variant->product->name.' ('.$this->variant->label.')');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.low-stock');
    }
}
