<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Sms;

use HiEvents\DomainObjects\Generated\SmsOptOutDomainObjectAbstract;
use HiEvents\DomainObjects\Generated\SmsSubscriptionDomainObjectAbstract;
use HiEvents\DomainObjects\SmsOptOutDomainObject;
use HiEvents\DomainObjects\SmsSubscriptionDomainObject;
use HiEvents\Exceptions\InvalidSmsPhoneNumberException;
use HiEvents\Helper\SmsPhoneNormalizer;
use HiEvents\Repository\Interfaces\SmsOptOutRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsSubscriptionRepositoryInterface;
use HiEvents\Services\Domain\Sms\DTO\SmsCampaignImportRecipientDTO;
use HiEvents\Services\Domain\Sms\DTO\SmsSubscriptionRequestDTO;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * Public SMS mailing list of an organizer (form of a client site). A subscriber is active while not unsubscribed
 * and while their number is not on the organizer's STOP list (sms_opt_outs), which stays the single opt-out list.
 */
class SmsSubscriptionService
{
    private const E164_PATTERN = '/^\+[1-9]\d{7,14}$/';

    public function __construct(
        private readonly SmsSubscriptionRepositoryInterface $subscriptionRepository,
        private readonly SmsOptOutRepositoryInterface $optOutRepository,
    ) {}

    /**
     * Same rules as every other SMS of the platform: 0639…, 0692…, 0693…, 0262…, 0269… become +262, other French
     * numbers +33, numbers written with + or 00 keep their country code.
     */
    public static function normalizePhone(string $phone): ?string
    {
        $normalized = SmsPhoneNormalizer::normalize($phone);

        return $normalized !== null && preg_match(self::E164_PATTERN, $normalized) === 1 ? $normalized : null;
    }

    /**
     * Subscribes the number, or silently refreshes the first name, source and consent of an existing subscription
     * (which subscribes again a person who had unsubscribed).
     *
     * @throws InvalidSmsPhoneNumberException
     */
    public function subscribe(SmsSubscriptionRequestDTO $dto): SmsSubscriptionDomainObject
    {
        $phone = self::normalizePhone($dto->phone);
        if ($phone === null) {
            throw new InvalidSmsPhoneNumberException(__('Invalid phone number'));
        }

        $existing = $this->find($dto->organizerId, $phone);
        if ($existing !== null) {
            return $this->refresh($existing, $dto);
        }

        try {
            return $this->subscriptionRepository->create([
                SmsSubscriptionDomainObjectAbstract::ORGANIZER_ID => $dto->organizerId,
                SmsSubscriptionDomainObjectAbstract::PHONE => $phone,
                SmsSubscriptionDomainObjectAbstract::FIRST_NAME => $dto->firstName,
                SmsSubscriptionDomainObjectAbstract::SOURCE => $dto->source,
                SmsSubscriptionDomainObjectAbstract::CONSENTED_AT => now()->toDateTimeString(),
                SmsSubscriptionDomainObjectAbstract::UNSUBSCRIBED_AT => null,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->refresh($this->find($dto->organizerId, $phone), $dto);
        }
    }

    /**
     * STOP received from this number: every active subscription of the organizer is closed.
     */
    public function unsubscribe(int $organizerId, string $phone): int
    {
        return $this->setUnsubscribedAt($organizerId, $phone, now()->toDateTimeString(), [SmsSubscriptionDomainObjectAbstract::UNSUBSCRIBED_AT, 'null', null]);
    }

    /**
     * START received from this number: its subscriptions closed by a STOP are active again.
     */
    public function resume(int $organizerId, string $phone): int
    {
        return $this->setUnsubscribedAt($organizerId, $phone, null, [SmsSubscriptionDomainObjectAbstract::UNSUBSCRIBED_AT, 'not null', null]);
    }

    /**
     * Subscribers who can receive a campaign: not unsubscribed and not on the STOP list, oldest first.
     *
     * @return Collection<int, SmsSubscriptionDomainObject>
     */
    public function activeRecipients(int $organizerId): Collection
    {
        $optedOut = $this->optOutRepository
            ->findWhere([SmsOptOutDomainObjectAbstract::ORGANIZER_ID => $organizerId])
            ->mapWithKeys(fn (SmsOptOutDomainObject $optOut) => [SmsPhoneNormalizer::overseasFromFrench($optOut->getPhone()) => true])
            ->all();

        return $this->subscriptionRepository
            ->findWhere([
                SmsSubscriptionDomainObjectAbstract::ORGANIZER_ID => $organizerId,
                [SmsSubscriptionDomainObjectAbstract::UNSUBSCRIBED_AT, 'null', null],
            ])
            ->reject(fn (SmsSubscriptionDomainObject $subscription) => isset($optedOut[$subscription->getPhone()]))
            ->sortBy(fn (SmsSubscriptionDomainObject $subscription) => $subscription->getId())
            ->values();
    }

    /**
     * @return SmsCampaignImportRecipientDTO[]
     */
    public function campaignRecipients(int $organizerId): array
    {
        return $this->activeRecipients($organizerId)
            ->map(fn (SmsSubscriptionDomainObject $subscription) => new SmsCampaignImportRecipientDTO(
                phone: $subscription->getPhone(),
                contactName: $subscription->getFirstName(),
            ))
            ->all();
    }

    private function find(int $organizerId, string $phone): ?SmsSubscriptionDomainObject
    {
        return $this->subscriptionRepository->findFirstWhere([
            SmsSubscriptionDomainObjectAbstract::ORGANIZER_ID => $organizerId,
            SmsSubscriptionDomainObjectAbstract::PHONE => $phone,
        ]);
    }

    private function refresh(SmsSubscriptionDomainObject $existing, SmsSubscriptionRequestDTO $dto): SmsSubscriptionDomainObject
    {
        return $this->subscriptionRepository->updateFromArray($existing->getId(), [
            SmsSubscriptionDomainObjectAbstract::FIRST_NAME => $dto->firstName,
            SmsSubscriptionDomainObjectAbstract::SOURCE => $dto->source ?? $existing->getSource(),
            SmsSubscriptionDomainObjectAbstract::CONSENTED_AT => now()->toDateTimeString(),
            SmsSubscriptionDomainObjectAbstract::UNSUBSCRIBED_AT => null,
        ]);
    }

    private function setUnsubscribedAt(int $organizerId, string $phone, mixed $value, array $condition): int
    {
        $normalized = SmsPhoneNormalizer::normalize($phone);
        if ($normalized === null) {
            return 0;
        }

        return $this->subscriptionRepository->updateWhere(
            attributes: [SmsSubscriptionDomainObjectAbstract::UNSUBSCRIBED_AT => $value],
            where: [
                SmsSubscriptionDomainObjectAbstract::ORGANIZER_ID => $organizerId,
                [SmsSubscriptionDomainObjectAbstract::PHONE, 'in', SmsPhoneNormalizer::equivalents($normalized)],
                $condition,
            ],
        );
    }
}
