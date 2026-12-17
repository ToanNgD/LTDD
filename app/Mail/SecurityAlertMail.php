<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Email cảnh báo bảo mật sau khi đổi/đặt lại mật khẩu (TKH10, TKH12). */
class SecurityAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $fullName, public readonly string $event, public readonly string $occurredAt) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Cảnh báo bảo mật tài khoản QLBA CPC1');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.security-alert');
    }
}
