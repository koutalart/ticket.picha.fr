<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Loyalty;

use HiEvents\DomainObjects\ContactDomainObject;
use HiEvents\DomainObjects\Enums\ContactConsentSource;
use HiEvents\DomainObjects\Enums\ContactSource;
use HiEvents\DomainObjects\Generated\ContactDomainObjectAbstract;
use HiEvents\DomainObjects\Generated\ContactTagAssignmentDomainObjectAbstract;
use HiEvents\DomainObjects\Generated\ContactTagDomainObjectAbstract;
use HiEvents\DomainObjects\LoyaltyCardDomainObject;
use HiEvents\Helper\PhoneNumberNormalizer;
use HiEvents\Repository\Interfaces\ContactRepositoryInterface;
use HiEvents\Repository\Interfaces\ContactTagAssignmentRepositoryInterface;
use HiEvents\Repository\Interfaces\ContactTagRepositoryInterface;
use HiEvents\Repository\Interfaces\LoyaltyCardRepositoryInterface;
use HiEvents\Services\Domain\Contact\ContactSyncService;
use Illuminate\Support\Carbon;

/**
 * Links a loyalty card to the organizer's contact (found by email, then phone, created when unknown)
 * and tags it « Fidélité ». SMS consent is recorded only when the customer ticked the box and gave a phone.
 */
class LoyaltyContactService
{
    public const TAG_NAME = 'Fidélité';

    public function __construct(
        private readonly ContactRepositoryInterface $contactRepository,
        private readonly ContactTagRepositoryInterface $tagRepository,
        private readonly ContactTagAssignmentRepositoryInterface $tagAssignmentRepository,
        private readonly LoyaltyCardRepositoryInterface $cardRepository,
    ) {}

    public function link(LoyaltyCardDomainObject $card, bool $smsConsent = false): LoyaltyCardDomainObject
    {
        $email = ContactSyncService::normalizeEmail($card->getEmail());
        $phone = PhoneNumberNormalizer::normalize($card->getPhone());

        $contact = $this->findByEmail($card->getOrganizerId(), $email)
            ?? $this->findByPhone($card->getOrganizerId(), $phone);

        $contact = $contact === null
            ? $this->create($card, $email, $phone)
            : $this->fillMissing($contact, $card, $email, $phone);

        if ($smsConsent) {
            $contact = $this->recordSmsConsent($contact);
        }

        $this->tag($contact);

        if ($card->getContactId() === $contact->getId()) {
            return $card;
        }

        /** @var LoyaltyCardDomainObject $updated */
        $updated = $this->cardRepository->updateFromArray($card->getId(), ['contact_id' => $contact->getId()]);

        return $updated;
    }

    private function findByEmail(int $organizerId, ?string $email): ?ContactDomainObject
    {
        if ($email === null) {
            return null;
        }

        /** @var ContactDomainObject|null $contact */
        $contact = $this->contactRepository->findFirstWhere([
            ContactDomainObjectAbstract::ORGANIZER_ID => $organizerId,
            ContactDomainObjectAbstract::EMAIL => $email,
            [ContactDomainObjectAbstract::MERGED_INTO_CONTACT_ID, 'null', null],
        ]);

        return $contact;
    }

    private function findByPhone(int $organizerId, ?string $phone): ?ContactDomainObject
    {
        if ($phone === null) {
            return null;
        }

        /** @var ContactDomainObject|null $contact */
        $contact = $this->contactRepository->findFirstWhere([
            ContactDomainObjectAbstract::ORGANIZER_ID => $organizerId,
            ContactDomainObjectAbstract::PHONE => $phone,
            [ContactDomainObjectAbstract::MERGED_INTO_CONTACT_ID, 'null', null],
        ]);

        return $contact;
    }

    private function create(LoyaltyCardDomainObject $card, ?string $email, ?string $phone): ContactDomainObject
    {
        /** @var ContactDomainObject $contact */
        $contact = $this->contactRepository->create([
            ContactDomainObjectAbstract::ORGANIZER_ID => $card->getOrganizerId(),
            ContactDomainObjectAbstract::EMAIL => $email,
            ContactDomainObjectAbstract::PHONE => $phone,
            ContactDomainObjectAbstract::FIRST_NAME => $card->getFirstName(),
            ContactDomainObjectAbstract::SOURCE => ContactSource::LOYALTY_CARD->name,
        ]);

        return $contact;
    }

    private function fillMissing(ContactDomainObject $contact, LoyaltyCardDomainObject $card, ?string $email, ?string $phone): ContactDomainObject
    {
        $missing = array_filter([
            ContactDomainObjectAbstract::FIRST_NAME => $contact->getFirstName() === null ? $card->getFirstName() : null,
            ContactDomainObjectAbstract::PHONE => $contact->getPhone() === null ? $phone : null,
            ContactDomainObjectAbstract::EMAIL => $contact->getEmail() === null && $this->findByEmail($card->getOrganizerId(), $email) === null
                ? $email
                : null,
        ]);

        if ($missing === []) {
            return $contact;
        }

        /** @var ContactDomainObject $updated */
        $updated = $this->contactRepository->updateFromArray($contact->getId(), $missing);

        return $updated;
    }

    private function recordSmsConsent(ContactDomainObject $contact): ContactDomainObject
    {
        if ($contact->getPhone() === null
            || ($contact->getSmsConsentAt() !== null && $contact->getSmsUnsubscribedAt() === null)) {
            return $contact;
        }

        /** @var ContactDomainObject $updated */
        $updated = $this->contactRepository->updateFromArray($contact->getId(), [
            ContactDomainObjectAbstract::SMS_CONSENT_AT => Carbon::now('UTC')->toDateTimeString(),
            ContactDomainObjectAbstract::SMS_CONSENT_SOURCE => ContactConsentSource::LOYALTY_CARD->name,
            ContactDomainObjectAbstract::SMS_UNSUBSCRIBED_AT => null,
        ]);

        return $updated;
    }

    private function tag(ContactDomainObject $contact): void
    {
        $tag = $this->tagRepository->findFirstWhere([
            ContactTagDomainObjectAbstract::ORGANIZER_ID => $contact->getOrganizerId(),
            ContactTagDomainObjectAbstract::NAME => self::TAG_NAME,
        ]);

        $tag ??= $this->tagRepository->create([
            ContactTagDomainObjectAbstract::ORGANIZER_ID => $contact->getOrganizerId(),
            ContactTagDomainObjectAbstract::NAME => self::TAG_NAME,
        ]);

        $assignment = [
            ContactTagAssignmentDomainObjectAbstract::CONTACT_ID => $contact->getId(),
            ContactTagAssignmentDomainObjectAbstract::CONTACT_TAG_ID => $tag->getId(),
        ];

        if ($this->tagAssignmentRepository->findFirstWhere($assignment) === null) {
            $this->tagAssignmentRepository->create($assignment);
        }
    }
}
