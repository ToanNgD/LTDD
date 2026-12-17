<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OtpCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $code, public readonly string $purposeLabel, public readonly int $ttlMinutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Mã OTP '.$this->purposeLabel.' – QLBA CPC1');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.otp-code');
    }
}
