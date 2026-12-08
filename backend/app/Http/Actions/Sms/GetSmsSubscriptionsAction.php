<?php

declare(strict_types=1);

namespace HiEvents\Http\Actions\Sms;

use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\Http\Actions\BaseAction;
use HiEvents\Resources\Sms\SmsSubscriptionResource;
use HiEvents\Services\Application\Handlers\Sms\GetSmsSubscriptionsHandler;
use HiEvents\Services\Domain\Sms\DTO\SmsSubscriptionSearchDTO;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GetSmsSubscriptionsAction extends BaseAction
{
    public function __construct(
        private readonly GetSmsSubscriptionsHandler $handler,
    ) {}

    public function __invoke(Request $request, int $organizerId): JsonResponse
    {
        $this->isActionAuthorized($organizerId, OrganizerDomainObject::class);

        return $this->resourceResponse(
            resource: SmsSubscriptionResource::class,
            data: $this->handler->handle($organizerId, new SmsSubscriptionSearchDTO(
                query: mb_substr((string) $request->query('query', ''), 0, 100),
                page: max(1, (int) $request->query('page', 1)),
                perPage: min(100, max(1, (int) $request->query('per_page', 25))),
            )),
            meta: ['active_count' => $this->handler->activeCount($organizerId)],
        );
    }
}
