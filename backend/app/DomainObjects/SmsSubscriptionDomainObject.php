<?php

namespace HiEvents\DomainObjects;

class SmsSubscriptionDomainObject extends Generated\SmsSubscriptionDomainObjectAbstract
{
    private bool $optedOut = false;

    public function getOptedOut(): bool
    {
        return $this->optedOut;
    }

    public function setOptedOut(mixed $optedOut): self
    {
        $this->optedOut = (bool) $optedOut;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->getUnsubscribedAt() === null && ! $this->optedOut;
    }
}
