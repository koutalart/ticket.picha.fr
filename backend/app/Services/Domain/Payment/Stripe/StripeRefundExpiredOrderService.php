<?php

namespace HiEvents\Services\Domain\Payment\Stripe;

use Brick\Math\Exception\MathException;
use Brick\Math\Exception\NumberFormatException;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Money\Exception\UnknownCurrencyException;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\StripePaymentDomainObject;
use HiEvents\Exceptions\Stripe\StripeClientConfigurationException;
use HiEvents\Helper\KioskSentinelEmail;
use HiEvents\Services\Domain\Customer\CustomerLocaleResolver;
use HiEvents\Services\Domain\Order\OrderOrganizerShareService;
use HiEvents\Mail\Order\PaymentSuccessButOrderExpiredMail;
use HiEvents\Repository\Eloquent\Value\Relationship;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Services\Infrastructure\Stripe\StripeClientFactory;
use HiEvents\Values\MoneyValue;
use Illuminate\Contracts\Mail\Mailer;
use Psr\Log\LoggerInterface;
use Stripe\Exception\ApiErrorException;
use Stripe\PaymentIntent;

readonly class StripeRefundExpiredOrderService
{
    public function __construct(
        private StripePaymentIntentRefundService $refundService,
        private Mailer $mailer,
        private LoggerInterface $logger,
        private EventRepositoryInterface $eventRepository,
        private StripeClientFactory $stripeClientFactory,
        private CustomerLocaleResolver $customerLocaleResolver,
        private OrderOrganizerShareService $organizerShareService,
    ) {}

    /**
     * @throws ApiErrorException
     * @throws RoundingNecessaryException
     * @throws MathException
     * @throws UnknownCurrencyException
     * @throws NumberFormatException
     * @throws StripeClientConfigurationException
     */
    public function refundExpiredOrder(
        PaymentIntent $paymentIntent,
        StripePaymentDomainObject $stripePayment,
        OrderDomainObject $order,
    ): void {
        $event = $this->eventRepository
            ->loadRelation(new Relationship(EventSettingDomainObject::class))
            ->loadRelation(new Relationship(OrganizerDomainObject::class, name: 'organizer'))
            ->findById($order->getEventId());

        // Determine the correct Stripe platform for this refund
        // Use the platform that was used for the original payment
        $paymentPlatform = $stripePayment->getStripePlatformEnum();

        // Create Stripe client for the original payment's platform
        $stripeClient = $this->stripeClientFactory->createForPlatform($paymentPlatform);

        // PICHA: even here, only the ticket price is refunded; the service fees and the cancellation protection stay with the platform.
        $refundAmount = MoneyValue::fromFloat(
            min(
                $this->organizerShareService->getShare($order)->refundableToBuyer,
                MoneyValue::fromMinorUnit($paymentIntent->amount, strtoupper($paymentIntent->currency))->toFloat(),
            ),
            strtoupper($paymentIntent->currency),
        );

        if ($refundAmount->toMinorUnit() > 0) {
            $this->refundService->refundPayment(
                amount: $refundAmount,
                payment: $stripePayment,
                stripeClient: $stripeClient,
                metadata: [StripePaymentIntentRefundService::REFUND_SOURCE_KEY => StripePaymentIntentRefundService::REFUND_SOURCE_EXPIRED_ORDER],
            );
        }

        if (! KioskSentinelEmail::isKioskSentinelEmail($order->getEmail())) {
            $this->mailer
                ->to($order->getEmail())
                ->locale($this->customerLocaleResolver->forEvent($event))
                ->send(new PaymentSuccessButOrderExpiredMail(
                    order: $order,
                    event: $event,
                    eventSettings: $event->getEventSettings(),
                    organizer: $event->getOrganizer(),
                ));
        }

        $this->logger->info('Refunded expired order', [
            'order_id' => $order->getId(),
            'event_id' => $event->getId(),
            'payment_intent_id' => $paymentIntent->id,
        ]);
    }
}
