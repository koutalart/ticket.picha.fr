<?php

declare(strict_types=1);

namespace HiEvents\Http\Actions\Sms;

use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\Http\Actions\BaseAction;
use HiEvents\Services\Application\Handlers\Sms\GetSmsSubscriptionsHandler;
use Illuminate\Http\Response;

class ExportSmsSubscriptionsAction extends BaseAction
{
    public function __construct(
        private readonly GetSmsSubscriptionsHandler $handler,
    ) {}

    public function __invoke(int $organizerId): Response
    {
        $this->isActionAuthorized($organizerId, OrganizerDomainObject::class);

        return $this->csvResponse($this->handler->exportCsv($organizerId), sprintf('inscrits-sms-%d.csv', $organizerId));
    }
}
