<?php

namespace HiEvents\Services\Application\Handlers\Organizer;

use HiEvents\Repository\DTO\Organizer\OrganizerStatsResponseDTO;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Services\Application\Handlers\Organizer\DTO\GetOrganizerStatsRequestDTO;
use HiEvents\Services\Domain\Order\OrganizerSalesChannelSplitService;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;

class GetOrganizerStatsHandler
{
    public function __construct(
        private readonly OrganizerRepositoryInterface      $repository,
        private readonly OrganizerSalesChannelSplitService $salesChannelSplitService,
    )
    {
    }

    public function handle(GetOrganizerStatsRequestDTO $statsRequestDTO): OrganizerStatsResponseDTO
    {
        $organizer = $this->repository->findFirstWhere([
            'id' => $statsRequestDTO->organizerId,
            'account_id' => $statsRequestDTO->accountId,
        ]);

        if ($organizer === null) {
            throw new ResourceNotFoundException('Organizer not found');
        }

        $currencyCode = $statsRequestDTO->currencyCode ?? $organizer->getCurrency();

        $stats = $this->repository->getOrganizerStats(
            organizerId: $statsRequestDTO->organizerId,
            accountId: $statsRequestDTO->accountId,
            currencyCode: $currencyCode,
        );

        $salesChannels = $this->salesChannelSplitService->getForOrganizer(
            organizerId: $statsRequestDTO->organizerId,
            accountId: $statsRequestDTO->accountId,
            currencyCode: $currencyCode,
        );

        $stats->online_organizer_sales = $salesChannels->onlineSales;
        $stats->onsite_organizer_sales = $salesChannels->onsiteSales;

        return $stats;
    }
}
