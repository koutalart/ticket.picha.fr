<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\Organizer;

use HiEvents\DomainObjects\AccountStripePlatformDomainObject;
use HiEvents\Exceptions\Stripe\StripePayoutsSummaryUnavailableException;
use HiEvents\Repository\Interfaces\AccountRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Services\Application\Handlers\Organizer\DTO\GetOrganizerPayoutsSummaryDTO;
use HiEvents\Services\Domain\Payment\Stripe\DTOs\StripePayoutsSummaryDTO;
use HiEvents\Services\Domain\Payment\Stripe\StripeConnectPayoutsSummaryService;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;

class GetOrganizerPayoutsSummaryHandler
{
    public function __construct(
        private readonly OrganizerRepositoryInterface $organizerRepository,
        private readonly AccountRepositoryInterface $accountRepository,
        private readonly StripeConnectPayoutsSummaryService $payoutsSummaryService,
    ) {}

    /**
     * @throws StripePayoutsSummaryUnavailableException
     */
    public function handle(GetOrganizerPayoutsSummaryDTO $dto): StripePayoutsSummaryDTO
    {
        $organizer = $this->organizerRepository->findFirstWhere([
            'id' => $dto->organizerId,
            'account_id' => $dto->accountId,
        ]);

        if ($organizer === null) {
            throw new ResourceNotFoundException(__('Organizer not found'));
        }

        $account = $this->accountRepository
            ->loadRelation(AccountStripePlatformDomainObject::class)
            ->findById($dto->accountId);

        $stripeAccountId = $account->getActiveStripeAccountId();

        if ($stripeAccountId === null) {
            return StripePayoutsSummaryDTO::notConnected();
        }

        return $this->payoutsSummaryService->getSummary(
            stripeAccountId: $stripeAccountId,
            platform: $account->getActiveStripePlatform(),
            currency: $dto->currencyCode ?? $organizer->getCurrency(),
        );
    }
}
