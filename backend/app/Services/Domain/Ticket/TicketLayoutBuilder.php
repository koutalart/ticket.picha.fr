<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Ticket;

use HiEvents\Helper\CustomerLocale;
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

    private const FOOTER_Y = 510;

    private const QR_X = 357;

    private const QR_Y = 201;

    private const QR_MAGNIFICATION = 11;

    private const QR_SIZE = 231;

    private const QR_CENTRE = 472;

    private const HEADER_LEFT = 30;

    private const HEADER_HALF = 279;

    private const HEADER_RIGHT = 330;

    private const SEPARATOR_X = 318;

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
        $previousLocale = app()->getLocale();
        app()->setLocale(CustomerLocale::get());

        try {
            return $this->layout($ticket);
        } finally {
            app()->setLocale($previousLocale);
        }
    }

    private function layout(TicketDataDTO $ticket): TicketLayout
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
        $partner = $this->convertImage($ticket->partnerLogo, 136, 74);
        $sponsor = $this->convertImage($ticket->sponsorLogo, $partner !== null ? 120 : 200, 70);
        $sponsorName = $this->field($ticket->sponsorName, 40);

        if ($sponsor === null && $sponsorName === '' && $partner === null) {
            $logo = $this->convertImage($ticket->organizerLogo, 400, 90);
            if ($logo !== null) {
                return [new TicketGraphicElement(intdiv(self::SIZE - $logo->width, 2), 14 + intdiv(90 - $logo->height, 2), $logo)];
            }

            return [new TicketTextElement(37, 36, 40, 34, $this->field($ticket->sellerName, 40), 565, 'C', 2)];
        }

        $elements = [];
        $logo = $this->convertImage($ticket->organizerLogo, 250, 84);
        $elements[] = $logo !== null
            ? new TicketGraphicElement(self::HEADER_LEFT + intdiv(self::HEADER_HALF - 20 - $logo->width, 2) + 10, 16 + intdiv(84 - $logo->height, 2), $logo)
            : new TicketTextElement(self::HEADER_LEFT, 40, 30, 26, $this->field($ticket->sellerName, 30), self::HEADER_HALF, 'C', 2);

        $elements[] = new TicketBoxElement(self::SEPARATOR_X, 34, 3, 60, 3);

        [$sponsorLeft, $sponsorWidth] = $partner !== null ? [self::HEADER_RIGHT, 140] : [self::HEADER_RIGHT, self::HEADER_HALF];
        if ($sponsor !== null) {
            $elements[] = new TicketGraphicElement($sponsorLeft + intdiv($sponsorWidth - $sponsor->width, 2), 12 + intdiv(70 - $sponsor->height, 2), $sponsor);
            if ($sponsorName !== '') {
                $elements[] = new TicketTextElement($sponsorLeft, 92, 15, 13, $this->field($sponsorName, 26), $sponsorWidth, 'C');
            }
        } elseif ($sponsorName !== '') {
            $elements[] = new TicketTextElement($sponsorLeft, mb_strlen($sponsorName) > 14 ? 40 : 52, 26, 22, $this->field($sponsorName, 28), $sponsorWidth, 'C', 2);
        }

        if ($partner !== null) {
            $partnerLeft = $sponsor !== null || $sponsorName !== '' ? self::HEADER_RIGHT + 140 : self::HEADER_RIGHT;
            $partnerWidth = self::SIZE - 30 - $partnerLeft;
            $elements[] = new TicketGraphicElement($partnerLeft + intdiv($partnerWidth - $partner->width, 2), 24 + intdiv(74 - $partner->height, 2), $partner);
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
            $length <= 22 => [138, 66, 58],
            $length <= 30 => [148, 52, 44],
            $length <= 38 => [156, 40, 32],
            default => [142, 30, 25],
        };

        return [
            new TicketTextElement(37, 120, 15, 15, $this->spaced(mb_strtoupper(__('Event')))),
            $length <= 38
                ? new TicketTextElement(37, $y, $height, $width, $title)
                : new TicketTextElement(37, $y, $height, $width, $title, 565, 'L', 2),
            new TicketBoxElement(37, 206, 100, 6, 3, 1),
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
        $y = 238;
        foreach ($rows as [$icon, $value]) {
            $value = $this->field($value, 48);
            if ($value !== '') {
                $graphic = $this->asset($icon);
                if ($graphic !== null) {
                    $elements[] = new TicketGraphicElement(47, $y + 6, $graphic);
                }
                array_push($elements, ...$this->detailText($value, $y, $icon === 'icon-venue.gfa'));
            }
            $y += 56;
        }

        return $elements;
    }

    /**
     * @return list<TicketTextElement>
     */
    private function detailText(string $value, int $y, bool $splitPlace): array
    {
        $comma = $splitPlace ? mb_strrpos($value, ', ') : false;
        if ($comma !== false) {
            return [
                new TicketTextElement(99, $y + 4, 22, 18, mb_substr($value, 0, $comma), 250, 'L'),
                new TicketTextElement(99, $y + 28, 22, 18, mb_substr($value, $comma + 2), 250, 'L'),
            ];
        }

        $length = mb_strlen($value);

        return [match (true) {
            $length <= 15 => new TicketTextElement(99, $y + 16, 29, 24, $value),
            $length <= 20 => new TicketTextElement(99, $y + 16, 27, 21, $value),
            $length <= 26 => new TicketTextElement(99, $y + 16, 24, 19, $value),
            default => new TicketTextElement(99, $y + 6, 22, 18, $value, 250, 'L', 2),
        }];
    }

    /**
     * @return list<TicketTextElement|TicketBoxElement|TicketQrElement>
     */
    private function qrCode(TicketDataDTO $ticket): array
    {
        $publicId = $this->field($ticket->publicId, 48);
        $elements = [];

        if ($ticket->status !== TicketDataDTO::STATUS_VALID) {
            $label = $ticket->status === TicketDataDTO::STATUS_CANCELLED
                ? __('Cancelled')
                : __('Awaiting payment');
            $elements[] = new TicketBoxElement(self::QR_X, self::QR_Y + 10, self::QR_SIZE, self::QR_SIZE, 4);
            $elements[] = new TicketTextElement(self::QR_X, self::QR_Y + 100, 30, 25, $this->field(mb_strtoupper($label), 40), self::QR_SIZE, 'C', 2);

            return $elements;
        }

        $elements[] = new TicketQrElement(self::QR_X, self::QR_Y, self::QR_MAGNIFICATION, $publicId);
        $elements[] = new TicketTextElement(self::QR_CENTRE - 116, 458, 24, 22, $this->spaced($this->shortCode($publicId)), 232, 'C');

        $name = $this->field($ticket->attendeeName, 28);
        if ($name !== '') {
            $elements[] = new TicketTextElement(self::QR_CENTRE - 116, 486, 17, 15, $name, 232, 'C');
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
