<?php

declare(strict_types=1);

namespace HiEvents\Mail\Loyalty;

use HiEvents\DomainObjects\LoyaltyCardDomainObject;
use HiEvents\DomainObjects\LoyaltyProgramDomainObject;
use HiEvents\Mail\BaseMail;
use HiEvents\Services\Domain\Loyalty\LoyaltyCardQrRenderer;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * @uses /backend/resources/views/emails/loyalty/loyalty-card.blade.php
 */
class LoyaltyCardMail extends BaseMail
{
    public function __construct(
        private readonly LoyaltyProgramDomainObject $program,
        private readonly LoyaltyCardDomainObject $card,
        private readonly string $organizerName,
    ) {
        parent::__construct();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: $this->organizerSender($this->program->getOrganizerId()),
            subject: __('Your loyalty card :name', ['name' => $this->program->getName()]),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.loyalty.loyalty-card',
            with: [
                'firstName' => $this->card->getFirstName(),
                'programName' => $this->program->getName(),
                'rewardDescription' => $this->program->getRewardDescription(),
                'stampsRequired' => $this->program->getStampsRequired(),
                'organizerName' => $this->organizerName,
                'qrPng' => $this->qrPng(),
                'cardCode' => strtoupper(substr($this->card->getPublicId(), 0, 8)),
            ],
        );
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->qrPng(), 'carte-fidelite.png')->withMime('image/png'),
        ];
    }

    private function qrPng(): string
    {
        return app(LoyaltyCardQrRenderer::class)->png($this->card);
    }
}
