<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Mẫu email cấp tài khoản (UC-2.5 bước 13). */
class AccountCreatedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $fullName,
        public readonly string $roleLabel,
        public readonly string $loginEmail,
        public readonly string $initialPassword,
        public readonly int $validHours,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Cấp tài khoản Hệ thống quản lý bếp ăn CPC1');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.account-created');
    }
}
