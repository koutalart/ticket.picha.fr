<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\Order\Public;

use HiEvents\Exceptions\ResourceConflictException;
use HiEvents\Exceptions\UnauthorizedException;
use HiEvents\Helper\KioskSentinelEmail;
use HiEvents\Helper\OrderPhoneNormalizer;
use HiEvents\Repository\Interfaces\OrderRepositoryInterface;

/**
 * Only the contact details already saved on the caller's own order are compared, never a value sent with the request:
 * testing someone else's number requires reserving and filling in a new order each time.
 */
class CheckExistingOrderPublicHandler
{
    public function __construct(
        private readonly RefundProtectionOrderLoader $orderLoader,
        private readonly OrderRepositoryInterface $orderRepository,
    ) {}

    /**
     * @throws ResourceConflictException
     * @throws UnauthorizedException
     */
    public function handle(int $eventId, string $orderShortId): bool
    {
        $order = $this->orderLoader->loadOrder($eventId, $orderShortId);

        $email = KioskSentinelEmail::isKioskSentinelEmail($order->getEmail()) ? null : trim($order->getEmail());
        $phone = OrderPhoneNormalizer::normalize($order->getPhone());

        if ($email === null && $phone === null) {
            return false;
        }

        return $this->orderRepository->hasConfirmedOrderForContact($eventId, $order->getId(), $email, $phone);
    }
}
