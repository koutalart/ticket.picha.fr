<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Loyalty;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use HiEvents\DomainObjects\LoyaltyCardDomainObject;
use HiEvents\Services\Infrastructure\Wallet\LoyaltyWalletPassService;
use Imagick;
use ImagickDraw;
use ImagickPixel;

class LoyaltyCardQrRenderer
{
    private const MODULE_SIZE = 12;

    private const QUIET_ZONE = 4;

    public function png(LoyaltyCardDomainObject $card): string
    {
        $matrix = Encoder::encode(LoyaltyWalletPassService::barcodeMessage($card), ErrorCorrectionLevel::Q())->getMatrix();
        $size = ($matrix->getWidth() + self::QUIET_ZONE * 2) * self::MODULE_SIZE;

        $canvas = new Imagick;
        $canvas->newImage($size, $size, new ImagickPixel('white'));
        $canvas->setImageFormat('png');

        $draw = new ImagickDraw;
        $draw->setFillColor(new ImagickPixel('black'));
        for ($row = 0; $row < $matrix->getHeight(); $row++) {
            for ($column = 0; $column < $matrix->getWidth(); $column++) {
                if ($matrix->get($column, $row) === 1) {
                    $left = ($column + self::QUIET_ZONE) * self::MODULE_SIZE;
                    $top = ($row + self::QUIET_ZONE) * self::MODULE_SIZE;
                    $draw->rectangle($left, $top, $left + self::MODULE_SIZE - 1, $top + self::MODULE_SIZE - 1);
                }
            }
        }

        $canvas->drawImage($draw);
        $png = $canvas->getImageBlob();
        $canvas->clear();

        return $png;
    }
}
