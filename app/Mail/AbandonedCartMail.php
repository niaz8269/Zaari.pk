<?php

namespace App\Mail;

use App\Models\Cart;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/** One gentle reminder to a signed-in customer who agreed to marketing email and left items in their bag. */
class AbandonedCartMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Cart $cart, public $lines) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'You left something in your ZAARI bag');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.abandoned-cart', text: 'emails.abandoned-cart-text', with: ['unsubscribe' => URL::signedRoute('marketing.unsubscribe', ['user' => $this->cart->user_id])]);
    }
}
