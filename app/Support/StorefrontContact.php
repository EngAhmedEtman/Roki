<?php

namespace App\Support;

class StorefrontContact
{
    public readonly string $number;

    public readonly string $message;

    private readonly string $fallbackUrl;

    public function __construct(array $settings)
    {
        $this->number = preg_replace('/\D/', '', $settings['whatsapp_number'] ?? '');
        $this->message = $settings['whatsapp_message'] ?? 'مرحباً، أريد طلب تصميم مخصص';
        $this->fallbackUrl = ($settings['contact_page_url'] ?? null) ?: '#contact';
    }

    public function url(?string $message = null): string
    {
        return $this->number !== ''
            ? 'https://wa.me/'.$this->number.'?text='.rawurlencode($message ?? $this->message)
            : $this->fallbackUrl;
    }
}
