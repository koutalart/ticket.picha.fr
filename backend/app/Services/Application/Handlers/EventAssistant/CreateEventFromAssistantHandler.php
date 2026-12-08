<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\EventAssistant;

use HiEvents\DataTransferObjects\AddressDTO;
use HiEvents\DomainObjects\AccountStripePlatformDomainObject;
use HiEvents\DomainObjects\Enums\EventCategory;
use HiEvents\DomainObjects\Enums\ProductPriceType;
use HiEvents\DomainObjects\Enums\ProductType;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\Status\EventStatus;
use HiEvents\Exceptions\OrganizerNotFoundException;
use HiEvents\Repository\Interfaces\AccountRepositoryInterface;
use HiEvents\Repository\Interfaces\EventSettingsRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductCategoryRepositoryInterface;
use HiEvents\Services\Application\Handlers\Event\CreateEventHandler;
use HiEvents\Services\Application\Handlers\Event\DTO\CreateEventDTO;
use HiEvents\Services\Application\Handlers\EventAssistant\DTO\CreateEventFromAssistantDTO;
use HiEvents\Services\Application\Handlers\Product\CreateProductHandler;
use HiEvents\Services\Application\Handlers\Product\DTO\UpsertProductDTO;
use HiEvents\Services\Domain\Product\DTO\ProductPriceDTO;
use Illuminate\Config\Repository;
use Illuminate\Database\DatabaseManager;
use Throwable;

/**
 * The event creation assistant creates the draft event and its single ticket in one go.
 */
class CreateEventFromAssistantHandler
{
    public function __construct(
        private readonly CreateEventHandler $createEventHandler,
        private readonly CreateProductHandler $createProductHandler,
        private readonly ProductCategoryRepositoryInterface $productCategoryRepository,
        private readonly EventSettingsRepositoryInterface $eventSettingsRepository,
        private readonly DatabaseManager $databaseManager,
        private readonly AccountRepositoryInterface $accountRepository,
        private readonly Repository $config,
    ) {}

    /**
     * @throws OrganizerNotFoundException
     * @throws Throwable
     */
    public function handle(CreateEventFromAssistantDTO $dto): EventDomainObject
    {
        return $this->databaseManager->transaction(function () use ($dto) {
            $event = $this->createEventHandler->handle(new CreateEventDTO(
                title: $dto->title,
                organizer_id: $dto->organizer_id,
                account_id: $dto->account_id,
                user_id: $dto->user_id,
                start_date: $dto->start_date,
                end_date: $dto->end_date,
                description: $this->descriptionHtml($dto->description),
                category: EventCategory::tryFrom((string) $dto->category) ?? EventCategory::OTHER,
                location_details: $dto->venue ? new AddressDTO(venue_name: $dto->venue) : null,
                status: $this->canGoLive($dto) ? EventStatus::LIVE->name : EventStatus::DRAFT->name,
            ));

            if ($dto->venue) {
                $this->eventSettingsRepository->updateWhere(
                    ['location_details' => (new AddressDTO(venue_name: $dto->venue))->toArray()],
                    ['event_id' => $event->getId()],
                );
            }

            $category = $this->productCategoryRepository->findFirstWhere(['event_id' => $event->getId()]);

            if ($dto->tickets !== []) {
                foreach ($dto->tickets as $ticket) {
                    $this->createPricedTicket($dto, $event->getId(), $category->getId(), $ticket);
                }

                return $event;
            }

            $isFree = $dto->price <= 0;

            if ($dto->online_quantity !== 0) {
                $this->createTicket($dto, $event->getId(), $category->getId(), $isFree ? __('Free entry') : __('Online presale'), $dto->online_quantity, isOnline: true);
            }

            if ($dto->box_office_quantity !== 0) {
                $this->createTicket($dto, $event->getId(), $category->getId(), $isFree ? __('Free entry (box office)') : __('Box office presale'), $dto->box_office_quantity, isOnline: false);
            }

            return $event;
        });
    }

    /**
     * Published right away, even before the e-mail is confirmed (Jo, 08/12/2026). A paid event only goes
     * live once payments can be taken, otherwise buyers would hit a payment error.
     */
    private function canGoLive(CreateEventFromAssistantDTO $dto): bool
    {
        if (! $dto->publish) {
            return false;
        }

        $prices = $dto->tickets !== [] ? array_column($dto->tickets, 'price') : [$dto->price];
        if (max($prices) <= 0 || ! $this->config->get('app.saas_mode_enabled')) {
            return true;
        }

        return $this->accountRepository
            ->loadRelation(AccountStripePlatformDomainObject::class)
            ->findById($dto->account_id)
            ->isStripeSetupComplete();
    }

    /**
     * @param  array{title: string, price: float, quantity: ?int}  $ticket
     */
    private function createPricedTicket(CreateEventFromAssistantDTO $dto, int $eventId, int $categoryId, array $ticket): void
    {
        $isFree = $ticket['price'] <= 0;

        $this->createProductHandler->handle(new UpsertProductDTO(
            account_id: $dto->account_id,
            event_id: $eventId,
            product_category_id: $categoryId,
            title: $ticket['title'],
            type: $isFree ? ProductPriceType::FREE : ProductPriceType::PAID,
            product_type: ProductType::TICKET,
            is_hidden: false,
            is_visible_at_box_office: true,
            prices: collect([new ProductPriceDTO(
                price: max(0.0, $ticket['price']),
                initial_quantity_available: $ticket['quantity'],
            )]),
        ));
    }

    /**
     * Online tickets are not sold at the box office and box office tickets are hidden online, so each quota is kept apart.
     */
    private function createTicket(CreateEventFromAssistantDTO $dto, int $eventId, int $categoryId, string $title, ?int $quantity, bool $isOnline): void
    {
        $isFree = $dto->price <= 0;

        $this->createProductHandler->handle(new UpsertProductDTO(
            account_id: $dto->account_id,
            event_id: $eventId,
            product_category_id: $categoryId,
            title: $title,
            type: $isFree ? ProductPriceType::FREE : ProductPriceType::PAID,
            product_type: ProductType::TICKET,
            is_hidden: ! $isOnline,
            is_visible_at_box_office: ! $isOnline,
            prices: collect([new ProductPriceDTO(
                price: max(0.0, $dto->price),
                initial_quantity_available: $quantity,
            )]),
        ));
    }

    /**
     * The assistant collects plain text: one paragraph per block separated by a blank line.
     */
    private function descriptionHtml(?string $description): ?string
    {
        $paragraphs = array_filter(array_map('trim', preg_split('/\R{2,}/', (string) $description) ?: []));
        if ($paragraphs === []) {
            return null;
        }

        return implode('', array_map(
            static fn (string $paragraph) => '<p>'.nl2br(e($paragraph), false).'</p>',
            $paragraphs,
        ));
    }
}
