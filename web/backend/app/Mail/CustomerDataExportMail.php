<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Email gửi CHỦ SHOP dữ liệu app đang lưu về một khách (customers/data_request).
 * Shopify quy định: gửi cho chủ shop (họ chuyển cho khách), KHÔNG gửi cho Shopify hay trực tiếp cho khách.
 */
class CustomerDataExportMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $shopName,
        public readonly string $customerId,
        public readonly ?string $dataRequestId,
        public readonly bool $hasData,
        private readonly string $json,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "[{$this->shopName}] Dữ liệu khách hàng theo yêu cầu GDPR #".($this->dataRequestId ?? $this->customerId));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.customer-data-export');
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->json, "customer-{$this->customerId}-data.json")
                ->withMime('application/json'),
        ];
    }
}
