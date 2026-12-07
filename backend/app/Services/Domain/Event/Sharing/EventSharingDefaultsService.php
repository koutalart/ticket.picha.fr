<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Event\Sharing;

use Carbon\Carbon;
use HiEvents\DomainObjects\Enums\ImageType;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\ImageDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\DomainObjects\ProductPriceDomainObject;
use HiEvents\DomainObjects\TaxAndFeesDomainObject;
use HiEvents\Repository\Eloquent\Value\Relationship;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\EventSettingsRepositoryInterface;
use HiEvents\Repository\Interfaces\ImageRepositoryInterface;
use HiEvents\Services\Domain\Image\ImageUploadService;
use HiEvents\Services\Domain\Product\ProductFilterService;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Imagick;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * When an event is created or goes live: a share image (1200x630, the cover centred on a blurred and darkened copy of
 * itself) when there is none, and the SEO title, description and keywords when the organizer left all three empty.
 * Nothing the organizer set himself is ever replaced.
 */
class EventSharingDefaultsService
{
    public const SHARE_WIDTH = 1200;

    public const SHARE_HEIGHT = 630;

    private const TITLE_MAX = 60;

    private const DESCRIPTION_MAX = 160;

    public function __construct(
        private readonly EventRepositoryInterface $eventRepository,
        private readonly EventSettingsRepositoryInterface $eventSettingsRepository,
        private readonly ImageRepositoryInterface $imageRepository,
        private readonly ImageUploadService $imageUploadService,
        private readonly ProductFilterService $productFilterService,
        private readonly FilesystemManager $filesystem,
        private readonly LoggerInterface $logger,
    ) {}

    public function prepare(int $eventId): void
    {
        $this->prepareShareImage($eventId);
        $this->prepareSeo($eventId);
    }

    public function prepareShareImage(int $eventId): ?ImageDomainObject
    {
        $images = $this->imageRepository->findWhere([
            'entity_id' => $eventId,
            'entity_type' => EventDomainObject::class,
        ]);
        if ($images->contains(fn (ImageDomainObject $image) => $image->getType() === ImageType::EVENT_SHARE_IMAGE->name)) {
            return null;
        }

        /** @var ImageDomainObject|null $cover */
        $cover = $images->first(fn (ImageDomainObject $image) => $image->getType() === ImageType::EVENT_COVER->name);
        if ($cover === null || $cover->getPath() === null) {
            return null;
        }

        $file = tempnam(sys_get_temp_dir(), 'share').'.jpg';
        try {
            $blob = $this->filesystem->disk($cover->getDisk())->get($cover->getPath());
            if ($blob === null || $blob === '') {
                return null;
            }

            file_put_contents($file, self::composeShareImage($blob));

            return $this->imageUploadService->upload(
                image: new UploadedFile($file, 'partage-'.$eventId.'.jpg', 'image/jpeg', null, true),
                entityId: $eventId,
                entityType: EventDomainObject::class,
                imageType: ImageType::EVENT_SHARE_IMAGE->name,
                accountId: (int) $cover->getAccountId(),
            );
        } catch (Throwable $exception) {
            $this->logger->warning('Event share image could not be generated', [
                'event_id' => $eventId,
                'error' => $exception->getMessage(),
            ]);

            return null;
        } finally {
            @unlink($file);
        }
    }

    /**
     * The cover fitted to the full height in the middle, on a blurred and darkened copy that fills the frame.
     */
    public static function composeShareImage(string $coverBlob): string
    {
        $background = new Imagick;
        $background->readImageBlob($coverBlob);
        $background = $background->coalesceImages()->getImage();
        $background->setImageColorspace(Imagick::COLORSPACE_SRGB);
        $foreground = clone $background;

        $background->cropThumbnailImage(self::SHARE_WIDTH, self::SHARE_HEIGHT);
        $background->blurImage(0, 24);
        $background->modulateImage(55, 100, 100);

        $foreground->thumbnailImage(0, self::SHARE_HEIGHT);
        if ($foreground->getImageWidth() > self::SHARE_WIDTH) {
            $foreground->thumbnailImage(self::SHARE_WIDTH, 0);
        }

        $background->compositeImage(
            $foreground,
            Imagick::COMPOSITE_OVER,
            intdiv(self::SHARE_WIDTH - $foreground->getImageWidth(), 2),
            intdiv(self::SHARE_HEIGHT - $foreground->getImageHeight(), 2),
        );
        $background->setImageFormat('jpeg');
        $background->setImageCompressionQuality(85);
        $background->stripImage();

        return $background->getImageBlob();
    }

    public function prepareSeo(int $eventId): bool
    {
        /** @var EventDomainObject|null $event */
        $event = $this->eventRepository
            ->loadRelation(new Relationship(EventSettingDomainObject::class))
            ->loadRelation(new Relationship(OrganizerDomainObject::class, name: 'organizer'))
            ->loadRelation(new Relationship(ProductDomainObject::class, nested: [
                new Relationship(ProductPriceDomainObject::class),
                new Relationship(TaxAndFeesDomainObject::class),
            ]))
            ->findFirst($eventId);
        $settings = $event?->getEventSettings();
        if ($event === null || $settings === null) {
            return false;
        }

        if (trim((string) $settings->getSeoTitle()) !== ''
            || trim((string) $settings->getSeoDescription()) !== ''
            || trim((string) $settings->getSeoKeywords()) !== '') {
            return false;
        }

        $title = self::shortTitle((string) $event->getTitle());
        if ($title === '') {
            return false;
        }

        $venue = self::venue($event, $settings);
        $place = $venue['city'] ?? $venue['name'];
        $organizer = trim((string) $event->getOrganizer()?->getName());
        $price = $this->lowestDisplayedPrice($event);

        $this->eventSettingsRepository->updateWhere(
            attributes: [
                'seo_title' => self::seoTitle($title, $place),
                'seo_description' => self::seoDescription($event, $venue, $price),
                'seo_keywords' => self::keywords([$title, $venue['name'], $venue['city'], $organizer, 'billets', 'billetterie']),
                'seo_updated_at' => now(),
            ],
            where: ['event_id' => $eventId],
        );

        return true;
    }

    public static function shortTitle(string $title): string
    {
        $title = trim(preg_replace('/\s+/u', ' ', strip_tags($title)) ?? '');
        if (mb_strlen($title) <= 40) {
            return $title;
        }

        $cut = mb_substr($title, 0, 40);
        $space = mb_strrpos($cut, ' ');

        $short = rtrim($space !== false && $space > 20 ? mb_substr($cut, 0, $space) : $cut, ' ,;:.');

        return preg_replace('/(\s+(de|du|des|la|le|les|et|à|au|aux|en|d\'|l\'))+$/iu', '', $short) ?? $short;
    }

    public static function seoTitle(string $title, ?string $place): string
    {
        $withPlace = $place !== null ? "{$title} à {$place} | Billets" : "{$title} | Billets";

        return mb_strlen($withPlace) <= self::TITLE_MAX ? $withPlace : "{$title} | Billets";
    }

    /**
     * @param  array{name: ?string, city: ?string}  $venue
     */
    public static function seoDescription(EventDomainObject $event, array $venue, ?float $price): string
    {
        $parts = [trim((string) $event->getTitle())];
        if ($event->getStartDate() !== null) {
            $start = Carbon::parse($event->getStartDate(), 'UTC')->setTimezone($event->getTimezone() ?? 'UTC')->locale('fr');
            $parts[0] .= ' '.$start->isoFormat('dddd D MMMM YYYY').' à '.$start->format('H\hi');
        }

        $where = implode(', ', array_values(array_unique(array_filter([$venue['name'], $venue['city']]))));
        $sentence = $parts[0].($where !== '' ? ', '.$where : '').'.';
        $offer = match (true) {
            $price === null => 'Billets en ligne.',
            $price <= 0 => 'Entrée gratuite, réservation en ligne.',
            default => 'Billets dès '.self::money($price, (string) $event->getCurrency()).' en ligne.',
        };

        $description = $sentence.' '.$offer;
        if (mb_strlen($description) > self::DESCRIPTION_MAX) {
            $description = mb_substr($sentence, 0, self::DESCRIPTION_MAX - mb_strlen($offer) - 2).'… '.$offer;
        }

        return $description;
    }

    /**
     * @param  list<?string>  $words
     */
    public static function keywords(array $words): string
    {
        $seen = [];
        foreach ($words as $word) {
            $word = trim((string) $word);
            if ($word !== '' && ! isset($seen[Str::lower($word)])) {
                $seen[Str::lower($word)] = $word;
            }
        }

        return mb_substr(implode(', ', $seen), 0, 255);
    }

    public static function money(float $amount, string $currency): string
    {
        $text = number_format($amount, 2, ',', ' ');
        $text = str_ends_with($text, ',00') ? substr($text, 0, -3) : $text;

        return $text.' '.match (strtoupper($currency)) {
            'EUR', '' => '€',
            default => strtoupper($currency),
        };
    }

    /**
     * @return array{name: ?string, city: ?string}
     */
    private static function venue(EventDomainObject $event, EventSettingDomainObject $settings): array
    {
        foreach ([$event->getLocationDetails(), $settings->getLocationDetails()] as $details) {
            $details = is_string($details) ? json_decode($details, true) : $details;
            if (! is_array($details)) {
                continue;
            }

            $name = trim((string) ($details['venue_name'] ?? '')) ?: null;
            $city = trim((string) ($details['city'] ?? '')) ?: null;
            if ($name !== null || $city !== null) {
                return ['name' => $name, 'city' => $city];
            }
        }

        return ['name' => null, 'city' => null];
    }

    /**
     * The lowest ticket price shown on the event page: without the service fees, with the refund protection when
     * it is mandatory for that ticket.
     */
    private function lowestDisplayedPrice(EventDomainObject $event): ?float
    {
        $products = $event->getProducts();
        if ($products === null || $products->isEmpty()) {
            return null;
        }

        $prices = $this->productFilterService->filterProductList($products, hideSoldOutProducts: false)
            ->filter(fn (ProductDomainObject $product) => $product->getIsRefundProtection() !== true && ! $product->getIsHidden())
            ->flatMap(fn (ProductDomainObject $product) => ($product->getProductPrices() ?? collect())
                ->reject(fn (ProductPriceDomainObject $price) => (bool) $price->getIsHidden())
                ->map(fn (ProductPriceDomainObject $price) => $product->isFreeType()
                    ? 0.0
                    : round((float) $price->getPrice() + (float) ($price->getRefundProtectionIncluded() ?? 0), 2)));

        return $prices->isEmpty() ? null : (float) $prices->min();
    }
}
