<?php

namespace HiEvents\DomainObjects;

use Carbon\Carbon;
use HiEvents\DomainObjects\Interfaces\IsFilterable;
use HiEvents\DomainObjects\Interfaces\IsSortable;
use HiEvents\DomainObjects\SortingAndFiltering\AllowedSorts;
use HiEvents\DomainObjects\Status\EventLifecycleStatus;
use HiEvents\DomainObjects\Status\EventStatus;
use HiEvents\Helper\StringHelper;
use HiEvents\Helper\Url;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class EventDomainObject extends Generated\EventDomainObjectAbstract implements IsSortable, IsFilterable
{
    private ?Collection $products = null;

    private ?Collection $productCategories = null;

    private ?Collection $questions = null;

    private ?Collection $images = null;

    private ?Collection $promoCodes = null;

    private ?bool $smsAvailable = null;

    private ?Collection $checkInLists = null;

    private ?Collection $webhooks = null;

    private ?Collection $capacityAssignments = null;

    private ?Collection $affiliates = null;

    private ?EventSettingDomainObject $settings = null;

    private ?OrganizerDomainObject $organizer = null;

    private ?EventStatisticDomainObject $eventStatistics = null;

    private ?AccountDomainObject $account = null;

    public static function getAllowedFilterFields(): array
    {
        return [
            self::TITLE,
            self::START_DATE,
            self::END_DATE,
            self::CREATED_AT,
            self::UPDATED_AT,
            self::STATUS,
            self::ORGANIZER_ID,
        ];
    }

    public static function getAllowedSorts(): AllowedSorts
    {
        return new AllowedSorts(
            [
                self::START_DATE => [
                    'asc' => __('Closest start date'),
                    'desc' => __('Furthest start date'),
                ],
                self::END_DATE => [
                    'asc' => __('Closest end date'),
                    'desc' => __('Furthest end date'),
                ],
                self::CREATED_AT => [
                    'desc' => __('Newest first'),
                    'asc' => __('Oldest first'),
                ],
                self::UPDATED_AT => [
                    'desc' => __('Recently Updated'),
                    'asc' => __('Least Recently Updated'),
                ],
            ]
        );
    }

    public static function getDefaultSort(): string
    {
        return self::START_DATE;
    }

    public static function getDefaultSortDirection(): string
    {
        return 'asc';
    }

    public function setProducts(Collection $products): self
    {
        $this->products = $products;

        return $this;
    }

    public function getProducts(): ?Collection
    {
        return $this->products;
    }

    public function setQuestions(?Collection $questions): EventDomainObject
    {
        $this->questions = $questions;
        return $this;
    }

    public function getQuestions(): ?Collection
    {
        return $this->questions;
    }

    public function getSlug(): string
    {
        return Str::slug($this->getTitle());
    }

    public function setImages(?Collection $images): EventDomainObject
    {
        $this->images = $images;
        return $this;
    }

    public function getImages(): ?Collection
    {
        return $this->images;
    }

    public function getEventSettings(): ?EventSettingDomainObject
    {
        return $this->settings;
    }

    public function setEventSettings(?EventSettingDomainObject $settings): EventDomainObject
    {
        $this->settings = $settings;
        return $this;
    }

    public function getOrganizer(): ?OrganizerDomainObject
    {
        return $this->organizer;
    }

    public function setOrganizer(?OrganizerDomainObject $organizer): self
    {
        $this->organizer = $organizer;

        return $this;
    }

    public function getAccount(): ?AccountDomainObject
    {
        return $this->account;
    }

    public function setAccount(?AccountDomainObject $account): self
    {
        $this->account = $account;
        return $this;
    }

    public function getEventUrl(): string
    {
        return sprintf(
            Url::getPublicFrontEndUrlFromConfig(Url::EVENT_HOMEPAGE, $this),
            $this->getId(),
            $this->getSlug()
        );
    }

    public function getDescriptionPreview(): string
    {
        if ($this->getDescription() === null) {
            return '';
        }

        return StringHelper::previewFromHtml($this->getDescription());
    }

    public const ENDED_WITHOUT_END_DATE_AFTER_HOURS = 12;

    private const ARRIVAL_MESSAGES_HOURS_BEFORE_START = 6;

    private const ARRIVAL_MESSAGES_HOURS_AFTER_END = 3;

    /**
     * A hand-written SEO text is outdated once the event or one of its tickets changed after it: the page then
     * describes itself from its own title and description.
     */
    public function isManualSeoOutdated(): bool
    {
        $settings = $this->getEventSettings();
        if ($settings === null || ($settings->getSeoTitle() === null && $settings->getSeoDescription() === null && $settings->getSeoKeywords() === null)) {
            return false;
        }

        if ($settings->getSeoUpdatedAt() === null) {
            return true;
        }

        $seoUpdatedAt = Carbon::parse($settings->getSeoUpdatedAt());
        $changes = collect([$this->getUpdatedAt()]);

        foreach ($this->getProductCategories() ?? [] as $category) {
            foreach ($category->getProducts() ?? [] as $product) {
                $changes->push($product->getUpdatedAt());
                foreach ($product->getProductPrices() ?? [] as $price) {
                    $changes->push($price->getUpdatedAt());
                }
            }
        }

        return $changes
            ->filter()
            ->contains(fn (string $changedAt) => Carbon::parse($changedAt)->gt($seoUpdatedAt));
    }

    public function getEffectiveEndDate(): ?Carbon
    {
        if ($this->getEndDate() !== null) {
            return Carbon::parse($this->getEndDate())->setTimezone($this->getTimezone() ?: 'UTC');
        }

        if ($this->getStartDate() === null) {
            return null;
        }

        return Carbon::parse($this->getStartDate())
            ->setTimezone($this->getTimezone() ?: 'UTC')
            ->addHours(self::ENDED_WITHOUT_END_DATE_AFTER_HOURS);
    }

    public function isEventInPast(): bool
    {
        return $this->getEffectiveEndDate()?->isPast() ?? false;
    }

    /**
     * Automatic messages (reminders, reports, scheduled e-mails, waitlist offers) only leave for a live event that is not over.
     */
    public function canReceiveAutomatedMessages(): bool
    {
        return $this->getStatus() === EventStatus::LIVE->name && ! $this->isEventInPast();
    }

    /**
     * True only around the event itself, so a ticket scanned on another date never triggers an arrival message.
     */
    public function canReceiveArrivalMessages(): bool
    {
        $endDate = $this->getEffectiveEndDate();
        if ($this->getStatus() !== EventStatus::LIVE->name || $this->getStartDate() === null || $endDate === null) {
            return false;
        }

        return Carbon::now()->between(
            Carbon::parse($this->getStartDate())->subHours(self::ARRIVAL_MESSAGES_HOURS_BEFORE_START),
            $endDate->copy()->addHours(self::ARRIVAL_MESSAGES_HOURS_AFTER_END),
        );
    }

    public function isEventInFuture(): bool
    {
        if ($this->getStartDate() === null) {
            return false;
        }
        $startDate = Carbon::parse($this->getStartDate());
        $startDate->setTimezone($this->getTimezone());

        return $startDate->isFuture();
    }

    public function isEventOngoing(): bool
    {
        if ($this->getStartDate() === null) {
            return ! $this->isEventInPast();
        }

        $startDate = Carbon::parse($this->getStartDate());
        $startDate->setTimezone($this->getTimezone());

        return $startDate->isPast() && ! $this->isEventInPast();
    }

    public function getLifecycleStatus(): string
    {
        if ($this->isEventInPast()) {
            return EventLifecycleStatus::ENDED->name;
        }

        if ($this->isEventInFuture()) {
            return EventLifecycleStatus::UPCOMING->name;
        }

        if ($this->isEventOngoing()) {
            return EventLifecycleStatus::ONGOING->name;
        }

        return EventLifecycleStatus::ENDED->name;
    }

    public function getPromoCodes(): ?Collection
    {
        return $this->promoCodes;
    }

    public function setPromoCodes(?Collection $promoCodes): self
    {
        $this->promoCodes = $promoCodes;

        return $this;
    }

    public function getCheckInLists(): ?Collection
    {
        return $this->checkInLists;
    }

    public function setCheckInLists(?Collection $checkInLists): self
    {
        $this->checkInLists = $checkInLists;

        return $this;
    }

    public function getCapacityAssignments(): ?Collection
    {
        return $this->capacityAssignments;
    }

    public function setCapacityAssignments(?Collection $capacityAssignments): self
    {
        $this->capacityAssignments = $capacityAssignments;

        return $this;
    }

    public function getEventStatistics(): ?EventStatisticDomainObject
    {
        return $this->eventStatistics;
    }

    public function setEventStatistics(?EventStatisticDomainObject $eventStatistics): self
    {
        $this->eventStatistics = $eventStatistics;
        return $this;
    }

    public function setProductCategories(?Collection $productCategories): EventDomainObject
    {
        $this->productCategories = $productCategories;
        return $this;
    }

    public function getProductCategories(): ?Collection
    {
        return $this->productCategories;
    }

    public function getWebhooks(): ?Collection
    {
        return $this->webhooks;
    }

    public function setWebhooks(?Collection $webhooks): EventDomainObject
    {
        $this->webhooks = $webhooks;
        return $this;
    }

    public function getAffiliates(): ?Collection
    {
        return $this->affiliates;
    }

    public function setAffiliates(?Collection $affiliates): EventDomainObject
    {
        $this->affiliates = $affiliates;
        return $this;
    }

    public function getPublicPromoCodeKind(): ?string
    {
        if ($this->promoCodes === null) {
            return null;
        }

        $activeCodes = $this->promoCodes->filter(fn(PromoCodeDomainObject $code) => $code->isValid());

        if ($activeCodes->isEmpty()) {
            return 'NONE';
        }

        return $activeCodes->every(fn(PromoCodeDomainObject $code) => $code->isNoDiscountCode())
            ? 'INVITATION'
            : 'DISCOUNT';
    }

    public function getSmsAvailable(): ?bool
    {
        return $this->smsAvailable;
    }

    public function setSmsAvailable(?bool $smsAvailable): self
    {
        $this->smsAvailable = $smsAvailable;

        return $this;
    }
}
