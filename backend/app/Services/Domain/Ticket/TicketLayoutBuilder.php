<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Ticket;

use HiEvents\Services\Domain\Ticket\DTO\TicketDataDTO;
use HiEvents\Services\Domain\Ticket\DTO\ZplGraphicDTO;
use HiEvents\Services\Domain\Ticket\Layout\TicketBoxElement;
use HiEvents\Services\Domain\Ticket\Layout\TicketGraphicElement;
use HiEvents\Services\Domain\Ticket\Layout\TicketLayout;
use HiEvents\Services\Domain\Ticket\Layout\TicketQrElement;
use HiEvents\Services\Domain\Ticket\Layout\TicketTextElement;

class TicketLayoutBuilder
{
    public const SIZE = 639;

    private const FOOTER_LOGO = 'picha-logo.gfa';

    private const FOOTER_TEXT = 'ticket.picha.fr';

    private const FOOTER_Y = 540;

    private const QR_X = 400;

    private const QR_SIZE = 189;

    private const HEADER_LEFT = 30;

    private const HEADER_HALF = 279;

    private const HEADER_RIGHT = 330;

    private const QR_Y = 268;

    private const QR_MAGNIFICATION = 9;

    /** @var array<string, int> */
    private const GRAPHICS = [
        'picha-logo.gfa' => 24,
        'icon-ticket.gfa' => 6,
        'icon-date.gfa' => 5,
        'icon-time.gfa' => 5,
        'icon-venue.gfa' => 5,
        'icon-globe.gfa' => 5,
    ];

    public function __construct(
        private readonly ZplImageConverter $imageConverter,
    ) {}

    public function build(TicketDataDTO $ticket): TicketLayout
    {
        return new TicketLayout(
            width: self::SIZE,
            height: self::SIZE,
            elements: array_merge(
                $this->header($ticket),
                $this->title($ticket->eventTitle),
                $this->details($ticket),
                $this->qrCode($ticket),
                $this->footer($ticket),
            ),
        );
    }

    /**
     * @return list<TicketTextElement|TicketBoxElement|TicketGraphicElement>
     */
    private function header(TicketDataDTO $ticket): array
    {
        $sponsor = $this->convertImage($ticket->sponsorLogo, 200, 67);
        $sponsorName = $this->field($ticket->sponsorName, 40);

        if ($sponsor === null && $sponsorName === '') {
            $logo = $this->convertImage($ticket->organizerLogo, 400, 110);
            if ($logo !== null) {
                return [new TicketGraphicElement(intdiv(self::SIZE - $logo->width, 2), 26 + intdiv(110 - $logo->height, 2), $logo)];
            }

            return [new TicketTextElement(37, 52, 40, 34, $this->field($ticket->sellerName, 40), 565, 'C', 2)];
        }

        $elements = [];
        $logo = $this->convertImage($ticket->organizerLogo, 250, 100);
        $elements[] = $logo !== null
            ? new TicketGraphicElement(self::HEADER_LEFT + intdiv(self::HEADER_HALF - $logo->width, 2), 34 + intdiv(100 - $logo->height, 2), $logo)
            : new TicketTextElement(self::HEADER_LEFT, 62, 30, 26, $this->field($ticket->sellerName, 30), self::HEADER_HALF, 'C', 2);

        $elements[] = new TicketBoxElement(318, 46, 3, 84, 3);
        $elements[] = new TicketTextElement(self::HEADER_RIGHT, 30, 15, 13, $this->field(__('Sponsor'), 16), self::HEADER_HALF, 'C');
        if ($sponsor !== null) {
            $elements[] = new TicketGraphicElement(self::HEADER_RIGHT + intdiv(self::HEADER_HALF - $sponsor->width, 2), 52 + intdiv(67 - $sponsor->height, 2), $sponsor);
            if ($sponsorName !== '') {
                $elements[] = new TicketTextElement(self::HEADER_RIGHT, 124, 15, 13, $this->field($sponsorName, 26), self::HEADER_HALF, 'C');
            }
        } else {
            $elements[] = new TicketTextElement(self::HEADER_RIGHT, mb_strlen($sponsorName) > 14 ? 68 : 80, 26, 22, $this->field($sponsorName, 28), self::HEADER_HALF, 'C', 2);
        }

        return $elements;
    }

    /**
     * @return list<TicketTextElement|TicketBoxElement>
     */
    private function title(string $eventTitle): array
    {
        $title = $this->field($eventTitle, 76);
        $length = mb_strlen($title);
        [$y, $height, $width] = match (true) {
            $length <= 22 => [168, 66, 58],
            $length <= 30 => [178, 52, 44],
            $length <= 38 => [186, 40, 32],
            default => [172, 30, 25],
        };

        return [
            new TicketTextElement(37, 150, 15, 15, $this->spaced(mb_strtoupper(__('Event'))), 565, 'C'),
            $length <= 38
                ? new TicketTextElement(37, $y, $height, $width, $title, 565, 'C')
                : new TicketTextElement(37, $y, $height, $width, $title, 565, 'C', 2),
            new TicketBoxElement(intdiv(self::SIZE - 100, 2), 236, 100, 6, 3, 1),
        ];
    }

    /**
     * @return list<TicketTextElement|TicketGraphicElement>
     */
    private function details(TicketDataDTO $ticket): array
    {
        $rows = [
            ['icon-ticket.gfa', $ticket->productTitle],
            ['icon-date.gfa', $ticket->eventDate],
            ['icon-time.gfa', $ticket->eventTime],
            ['icon-venue.gfa', $ticket->venue],
        ];

        $elements = [];
        $y = 268;
        foreach ($rows as [$icon, $value]) {
            $value = $this->field($value, 48);
            if ($value !== '') {
                $graphic = $this->asset($icon);
                if ($graphic !== null) {
                    $elements[] = new TicketGraphicElement(47, $y + 6, $graphic);
                }
                $length = mb_strlen($value);
                $elements[] = match (true) {
                    $length <= 15 => new TicketTextElement(99, $y + 16, 29, 24, $value),
                    $length <= 20 => new TicketTextElement(99, $y + 16, 27, 21, $value),
                    $length <= 26 => new TicketTextElement(99, $y + 16, 24, 19, $value),
                    default => new TicketTextElement(99, $y + 6, 22, 18, $value, 255, 'L', 2),
                };
            }
            $y += 56;
        }

        return $elements;
    }

    /**
     * @return list<TicketTextElement|TicketBoxElement|TicketQrElement>
     */
    private function qrCode(TicketDataDTO $ticket): array
    {
        $publicId = $this->field($ticket->publicId, 48);
        $elements = [];

        $seller = $ticket->showSeller ? $this->field($ticket->sellerName, 30) : '';
        if ($seller !== '') {
            $elements[] = new TicketTextElement(self::QR_X + intdiv(self::QR_SIZE, 2) - 136, 254, 17, 15, $this->field(__('Seller: :name', ['name' => $seller]), 40), 272, 'C');
        }

        if ($ticket->status !== TicketDataDTO::STATUS_VALID) {
            $label = $ticket->status === TicketDataDTO::STATUS_CANCELLED
                ? __('Cancelled')
                : __('Awaiting payment');
            $elements[] = new TicketBoxElement(self::QR_X, self::QR_Y + 10, self::QR_SIZE, self::QR_SIZE, 4);
            $elements[] = new TicketTextElement(self::QR_X, self::QR_Y + 82, 30, 25, $this->field(mb_strtoupper($label), 40), self::QR_SIZE, 'C', 2);

            return $elements;
        }

        $elements[] = new TicketQrElement(self::QR_X, self::QR_Y, self::QR_MAGNIFICATION, $publicId);
        $elements[] = new TicketTextElement(self::QR_X + intdiv(self::QR_SIZE, 2) - 116, 484, 24, 22, $this->spaced($this->shortCode($publicId)), 232, 'C');

        $name = $this->field($ticket->attendeeName, 28);
        if ($name !== '') {
            $elements[] = new TicketTextElement(self::QR_X + intdiv(self::QR_SIZE, 2) - 116, 512, 17, 15, $name, 232, 'C');
        }

        return $elements;
    }

    /**
     * @return list<TicketTextElement|TicketBoxElement|TicketGraphicElement>
     */
    private function footer(TicketDataDTO $ticket): array
    {
        $y = self::FOOTER_Y;
        $elements = [new TicketBoxElement(36, $y, 567, 2, 2)];
        $domain = $ticket->footerDomain !== null ? $this->field($ticket->footerDomain, 30) : '';

        if ($domain === '') {
            if ($logo = $this->asset(self::FOOTER_LOGO)) {
                $elements[] = new TicketGraphicElement(44, $y + 9, $logo);
            }
        } elseif ($logo = $this->convertImage($ticket->footerLogo, 200, 78)) {
            $elements[] = new TicketGraphicElement(44 + intdiv(214 - $logo->width, 2), $y + 12 + intdiv(78 - $logo->height, 2), $logo);
        } else {
            $elements[] = new TicketTextElement(44, $y + 30, 22, 19, $this->field($ticket->sellerName, 40), 214, 'C', 2);
        }
        $elements[] = new TicketBoxElement(266, $y + 12, 2, 78, 2);
        $label = $domain === '' ? __('Event management platform') : __('Official ticketing');
        $elements[] = new TicketTextElement(292, $y + 18, 20, 17, $this->field($label, 40));
        if ($globe = $this->asset('icon-globe.gfa')) {
            $elements[] = new TicketGraphicElement(292, $y + 52, $globe);
        }
        $elements[] = $domain === ''
            ? new TicketTextElement(334, $y + 48, 41, 34, self::FOOTER_TEXT)
            : $this->footerDomainText($domain, $y);

        return $elements;
    }

    private function footerDomainText(string $domain, int $y): TicketTextElement
    {
        $length = mb_strlen($domain);

        return match (true) {
            $length <= 15 => new TicketTextElement(334, $y + 48, 41, 34, $domain),
            $length <= 19 => new TicketTextElement(334, $y + 52, 34, 28, $domain),
            default => new TicketTextElement(334, $y + 56, 26, 21, $domain),
        };
    }

    private function convertImage(?string $imageData, int $maxWidth, int $maxHeight): ?ZplGraphicDTO
    {
        if ($imageData === null || $imageData === '') {
            return null;
        }

        return $this->imageConverter->convert($imageData, $maxWidth, $maxHeight);
    }

    private function asset(string $filename): ?ZplGraphicDTO
    {
        $bytesPerRow = self::GRAPHICS[$filename] ?? 0;
        $path = base_path('resources/zpl/'.$filename);
        if ($bytesPerRow < 1 || ! is_readable($path)) {
            return null;
        }

        $hex = strtoupper(preg_replace('/\s+/', '', (string) file_get_contents($path)) ?? '');
        if ($hex === '') {
            return null;
        }

        return new ZplGraphicDTO(
            width: $bytesPerRow * 8,
            height: intdiv(strlen($hex), 2 * $bytesPerRow),
            bytesPerRow: $bytesPerRow,
            hex: $hex,
        );
    }

    private function shortCode(string $publicId): string
    {
        $parts = explode('-', $publicId, 2);

        return strtoupper($parts[1] ?? $parts[0]);
    }

    private function spaced(string $value): string
    {
        return implode(' ', mb_str_split($value));
    }

    private function field(string $value, int $maxLength): string
    {
        $clean = str_replace(['^', '~', '\\'], ' ', $value);
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? $clean);

        if (mb_strlen($clean) <= $maxLength) {
            return $clean;
        }

        return mb_substr($clean, 0, $maxLength);
    }
}
