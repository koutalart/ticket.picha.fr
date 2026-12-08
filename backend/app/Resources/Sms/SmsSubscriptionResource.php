<?php

declare(strict_types=1);

namespace HiEvents\Resources\Sms;

use HiEvents\DomainObjects\SmsSubscriptionDomainObject;
use HiEvents\Resources\BaseResource;

/**
 * @mixin SmsSubscriptionDomainObject
 */
class SmsSubscriptionResource extends BaseResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->getId(),
            'first_name' => $this->getFirstName(),
            'phone' => $this->getPhone(),
            'source' => $this->getSource(),
            'consented_at' => $this->getConsentedAt(),
            'unsubscribed_at' => $this->getUnsubscribedAt(),
            'opted_out' => $this->getOptedOut(),
            'is_active' => $this->isActive(),
        ];
    }
}
