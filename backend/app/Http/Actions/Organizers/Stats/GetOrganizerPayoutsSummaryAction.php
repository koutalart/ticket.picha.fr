<?php

declare(strict_types=1);

namespace HiEvents\Http\Actions\Organizers\Stats;

use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\Exceptions\Stripe\StripePayoutsSummaryUnavailableException;
use HiEvents\Http\Actions\BaseAction;
use HiEvents\Services\Application\Handlers\Organizer\DTO\GetOrganizerPayoutsSummaryDTO;
use HiEvents\Services\Application\Handlers\Organizer\GetOrganizerPayoutsSummaryHandler;
use HiEvents\Services\Domain\Payment\Stripe\DTOs\StripePayoutsSummaryDTO;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GetOrganizerPayoutsSummaryAction extends BaseAction
{
    public function __construct(
        private readonly GetOrganizerPayoutsSummaryHandler $handler,
    ) {}

    public function __invoke(Request $request, int $organizerId): JsonResponse
    {
        $this->isActionAuthorized($organizerId, OrganizerDomainObject::class);

        try {
            $summary = $this->handler->handle(new GetOrganizerPayoutsSummaryDTO(
                organizerId: $organizerId,
                accountId: $this->getAuthenticatedAccountId(),
                currencyCode: $request->get('currency_code'),
            ));
        } catch (StripePayoutsSummaryUnavailableException) {
            $summary = StripePayoutsSummaryDTO::unavailable();
        }

        return $this->jsonResponse(
            data: $summary,
            wrapInData: true,
        );
    }
}
