<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\Sms;

use HiEvents\DomainObjects\Generated\OrganizerDomainObjectAbstract;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\Status\OrganizerStatus;
use HiEvents\Exceptions\InvalidSmsPhoneNumberException;
use HiEvents\Exceptions\ResourceNotFoundException;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Services\Application\Handlers\Sms\DTO\SubscribeToSmsListDTO;
use HiEvents\Services\Domain\Sms\DTO\SmsSubscriptionRequestDTO;
use HiEvents\Services\Domain\Sms\SmsSubscriptionService;
use HiEvents\Services\Infrastructure\HtmlPurifier\HtmlPurifierService;

class SubscribeToSmsListHandler
{
    public function __construct(
        private readonly OrganizerRepositoryInterface $organizerRepository,
        private readonly SmsSubscriptionService $subscriptionService,
        private readonly HtmlPurifierService $purifier,
    ) {}

    /**
     * @return bool false when the honeypot field was filled: nothing is stored, the caller answers as for a success
     *
     * @throws ResourceNotFoundException
     * @throws InvalidSmsPhoneNumberException
     */
    public function handle(SubscribeToSmsListDTO $dto): bool
    {
        if (trim((string) $dto->website) !== '') {
            return false;
        }

        /** @var OrganizerDomainObject|null $organizer */
        $organizer = $this->organizerRepository->findFirstWhere([OrganizerDomainObjectAbstract::ID => $dto->organizer_id]);
        if ($organizer === null || $organizer->getStatus() === OrganizerStatus::ARCHIVED->name) {
            throw new ResourceNotFoundException(__('Organizer not found'));
        }

        $source = $this->clean($dto->source);

        $this->subscriptionService->subscribe(new SmsSubscriptionRequestDTO(
            organizerId: $dto->organizer_id,
            firstName: mb_substr($this->clean($dto->first_name), 0, 100),
            phone: $dto->phone,
            source: $source !== '' ? mb_substr($source, 0, 100) : null,
        ));

        return true;
    }

    private function clean(?string $value): string
    {
        return trim(strip_tags((string) $this->purifier->purify($value ?? '')));
    }
}
