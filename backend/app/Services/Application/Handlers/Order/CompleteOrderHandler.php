<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\Order;

use Carbon\Carbon;
use Exception;
use HiEvents\DomainObjects\AttendeeDomainObject;
use HiEvents\DomainObjects\Enums\AttendeeDetailsCollectionMethod;
use HiEvents\DomainObjects\Enums\ProductType;
use HiEvents\DomainObjects\Enums\QuestionBelongsTo;
use HiEvents\DomainObjects\Enums\QuestionTypeEnum;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\Generated\AttendeeDomainObjectAbstract;
use HiEvents\DomainObjects\Generated\OrderDomainObjectAbstract;
use HiEvents\DomainObjects\Generated\ProductPriceDomainObjectAbstract;
use HiEvents\DomainObjects\Generated\QuestionDomainObjectAbstract;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\DomainObjects\OrderItemDomainObject;
use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\DomainObjects\ProductPriceDomainObject;
use HiEvents\DomainObjects\QuestionAnswerFileDomainObject;
use HiEvents\DomainObjects\QuestionDomainObject;
use HiEvents\DomainObjects\Status\AttendeeStatus;
use HiEvents\DomainObjects\Status\OrderPaymentStatus;
use HiEvents\DomainObjects\Status\OrderStatus;
use HiEvents\Events\OrderStatusChangedEvent;
use HiEvents\Exceptions\AttendeeAgeRestrictionException;
use HiEvents\Exceptions\InvalidQuestionAnswerFileException;
use HiEvents\Exceptions\ResourceConflictException;
use HiEvents\Exceptions\UnauthorizedException;
use HiEvents\Helper\IdHelper;
use HiEvents\Helper\KioskSentinelEmail;
use HiEvents\Helper\OrderPhoneNormalizer;
use HiEvents\Repository\Eloquent\Value\Relationship;
use HiEvents\Repository\Interfaces\AffiliateRepositoryInterface;
use HiEvents\Repository\Interfaces\AttendeeRepositoryInterface;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\EventSettingsRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductPriceRepositoryInterface;
use HiEvents\Repository\Interfaces\QuestionAnswerRepositoryInterface;
use HiEvents\Repository\Interfaces\QuestionRepositoryInterface;
use HiEvents\Services\Application\Handlers\Order\DTO\CompleteOrderDTO;
use HiEvents\Services\Application\Handlers\Order\DTO\CompleteOrderOrderDTO;
use HiEvents\Services\Application\Handlers\Order\DTO\CompleteOrderProductDataDTO;
use HiEvents\Services\Application\Handlers\Order\DTO\CreatedProductDataDTO;
use HiEvents\Services\Application\Handlers\Order\DTO\OrderQuestionsDTO;
use HiEvents\Services\Domain\Attendee\AttendeeAgeRestrictionService;
use HiEvents\Services\Domain\Payment\Stripe\EventHandlers\PaymentIntentSucceededHandler;
use HiEvents\Services\Domain\Product\ProductQuantityUpdateService;
use HiEvents\Services\Domain\Question\File\QuestionAnswerFileService;
use HiEvents\Services\Infrastructure\DomainEvents\DomainEventDispatcherService;
use HiEvents\Services\Infrastructure\Session\CheckoutSessionManagementService;
use HiEvents\Services\Infrastructure\DomainEvents\Enums\DomainEventType;
use HiEvents\Services\Infrastructure\DomainEvents\Events\OrderEvent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;

/**
 * @todo - Tidy this up
 */
class CompleteOrderHandler
{
    /** @var Collection<QuestionAnswerFileDomainObject> */
    private Collection $uploadedFiles;

    public function __construct(
        private readonly OrderRepositoryInterface          $orderRepository,
        private readonly AffiliateRepositoryInterface      $affiliateRepository,
        private readonly AttendeeRepositoryInterface       $attendeeRepository,
        private readonly QuestionAnswerRepositoryInterface $questionAnswersRepository,
        private readonly ProductQuantityUpdateService      $productQuantityUpdateService,
        private readonly ProductPriceRepositoryInterface   $productPriceRepository,
        private readonly DomainEventDispatcherService      $domainEventDispatcherService,
        private readonly EventSettingsRepositoryInterface  $eventSettingsRepository,
        private readonly CheckoutSessionManagementService  $sessionManagementService,
        private readonly QuestionAnswerFileService         $questionAnswerFileService,
        private readonly EventRepositoryInterface          $eventRepository,
        private readonly AttendeeAgeRestrictionService     $attendeeAgeRestrictionService,
        private readonly QuestionRepositoryInterface       $questionRepository,
    )
    {
    }

    /**
     * @throws ResourceNotFoundException|ResourceConflictException|RuntimeException|InvalidQuestionAnswerFileException|AttendeeAgeRestrictionException
     */
    public function handle(string $orderShortId, CompleteOrderDTO $orderData): OrderDomainObject
    {
        /** @var EventSettingDomainObject $eventSettings */
        $eventSettings = $this->eventSettingsRepository->findFirstWhere([
            'event_id' => $orderData->event_id,
        ]);

        $updatedOrder = DB::transaction(function () use ($orderData, $orderShortId, $eventSettings) {
            $orderDTO = $orderData->order;

            $order = $this->getOrder($orderShortId);
            $this->validateAttendeeAges($order, $orderData->products, $eventSettings);
            $this->uploadedFiles = $this->questionAnswerFileService->getUnattachedFilesForOrder($order->getId());

            $updatedOrder = $this->updateOrder($order, $orderDTO);

            $this->createAttendees($orderData->products, $order, $orderDTO, $updatedOrder, $eventSettings);

            if ($orderData->order->questions) {
                $this->createOrderQuestions($orderDTO->questions, $order);
            }

            /**
             * If there's no payment required, immediately update the product quantities, otherwise handle
             * this in the PaymentIntentEventHandlerService
             *
             * @see PaymentIntentSucceededHandler
             */
            if (!$order->isPaymentRequired()) {
                $this->productQuantityUpdateService->updateQuantitiesFromOrder($updatedOrder);
            }

            return $updatedOrder;
        });

        event(new OrderStatusChangedEvent(
            order: $updatedOrder,
            sendEmails: true,
            createInvoice: $eventSettings->getEnableInvoicing(),
        ));

        if ($updatedOrder->isOrderCompleted()) {
            $this->domainEventDispatcherService->dispatch(
                new OrderEvent(
                    type: DomainEventType::ORDER_CREATED,
                    orderId: $updatedOrder->getId(),
                )
            );
        }

        return $updatedOrder;
    }

    /**
     * @param Collection<CompleteOrderProductDataDTO> $orderProducts
     * @throws Exception
     */
    private function createAttendees(
        Collection                $orderProducts,
        OrderDomainObject         $order,
        CompleteOrderOrderDTO     $orderDTO,
        OrderDomainObject         $updatedOrder,
        EventSettingDomainObject  $eventSettings,
    ): void
    {
        $orderEmail = $updatedOrder->getEmail() ?? $orderDTO->email;
        $isSmsOnlyOrder = KioskSentinelEmail::isSmsOnlyOrderEmail($orderEmail) && $updatedOrder->getPhone() !== null;

        $inserts = [];
        $createdProductData = collect();

        $productsPrices = $this->productPriceRepository->findWhereIn(
            field: ProductPriceDomainObjectAbstract::ID,
            values: $orderProducts->pluck('product_price_id')->toArray(),
        );

        $this->validateProductPriceIdsMatchOrder($order, $productsPrices);

        $isPerOrderCollection = $eventSettings->getAttendeeDetailsCollectionMethod() === AttendeeDetailsCollectionMethod::PER_ORDER->name;
        $this->validateTicketProductsCount($order, $orderProducts);

        foreach ($orderProducts as $attendee) {
            $productId = $productsPrices->first(
                fn(ProductPriceDomainObject $productPrice) => $productPrice->getId() === $attendee->product_price_id)
                ->getProductId();
            $productType = $this->getProductTypeFromPriceId($attendee->product_price_id, $order->getOrderItems());

            // If it's not a ticket, skip, as we only want to create attendees for tickets
            if ($productType !== ProductType::TICKET->name) {
                $createdProductData->push(new CreatedProductDataDTO(
                    productRequestData: $attendee,
                    shortId: null,
                ));

                continue;
            }

            $shortId = IdHelper::shortId(IdHelper::ATTENDEE_PREFIX);

            $inserts[] = [
                AttendeeDomainObjectAbstract::EVENT_ID => $order->getEventId(),
                AttendeeDomainObjectAbstract::PRODUCT_ID => $productId,
                AttendeeDomainObjectAbstract::PRODUCT_PRICE_ID => $attendee->product_price_id,
                AttendeeDomainObjectAbstract::STATUS => $order->isPaymentRequired()
                    ? AttendeeStatus::AWAITING_PAYMENT->name
                    : AttendeeStatus::ACTIVE->name,
                AttendeeDomainObjectAbstract::EMAIL => $isPerOrderCollection ? $orderEmail : ($attendee->email ?: $orderEmail),
                AttendeeDomainObjectAbstract::FIRST_NAME => $isPerOrderCollection ? $orderDTO->first_name : $attendee->first_name,
                AttendeeDomainObjectAbstract::LAST_NAME => ($isPerOrderCollection ? $orderDTO->last_name : $attendee->last_name) ?? '',
                AttendeeDomainObjectAbstract::ORDER_ID => $order->getId(),
                AttendeeDomainObjectAbstract::PUBLIC_ID => IdHelper::publicId(IdHelper::ATTENDEE_PREFIX),
                AttendeeDomainObjectAbstract::SHORT_ID => $shortId,
                AttendeeDomainObjectAbstract::LOCALE => $order->getLocale(),
                AttendeeDomainObjectAbstract::BIRTH_DATE => $this->attendeeAgeRestrictionService->normalizeBirthDate($attendee->birth_date),
                AttendeeDomainObjectAbstract::PHONE => $this->resolveAttendeePhone($attendee, $isPerOrderCollection, $isSmsOnlyOrder, $updatedOrder),
            ];

            $createdProductData->push(new CreatedProductDataDTO(
                productRequestData: $attendee,
                shortId: $shortId,
            ));
        }

        if (!$this->attendeeRepository->insert($inserts)) {
            throw new RuntimeException(__('Failed to create attendee'));
        }

        $this->createProductQuestions(
            createdAttendees: $createdProductData,
            order: $order,
            productPrices: $productsPrices,
        );
    }

    /**
     * Without an e-mail, the buyer's phone receives the tickets that have no contact of their own, like the buyer's e-mail would.
     */
    private function resolveAttendeePhone(
        CompleteOrderProductDataDTO $attendee,
        bool                        $isPerOrderCollection,
        bool                        $isSmsOnlyOrder,
        OrderDomainObject           $updatedOrder,
    ): ?string
    {
        $ownPhone = $isPerOrderCollection ? null : OrderPhoneNormalizer::normalize($attendee->phone);
        if ($ownPhone !== null || !$isSmsOnlyOrder) {
            return $ownPhone;
        }

        $hasOwnEmail = !$isPerOrderCollection && $attendee->email !== null && trim($attendee->email) !== '';

        return $hasOwnEmail ? null : $updatedOrder->getPhone();
    }

    private function createOrderQuestions(Collection $questions, OrderDomainObject $order): void
    {
        $questions->each(function (OrderQuestionsDTO $orderQuestionsDTO) use ($order) {
            if (empty($orderQuestionsDTO->response)) {
                return;
            }

            $this->createQuestionAnswer(
                questionId: (int)$orderQuestionsDTO->question_id,
                answer: $orderQuestionsDTO->response['answer'] ?? $orderQuestionsDTO->response,
                order: $order,
            );
        });
    }

    /**
     * @throws InvalidQuestionAnswerFileException
     */
    private function createQuestionAnswer(
        int               $questionId,
        mixed             $answer,
        OrderDomainObject $order,
        ?int              $productId = null,
        ?int              $attendeeId = null,
    ): void
    {
        $file = null;

        if ($this->uploadedFiles->contains(fn(QuestionAnswerFileDomainObject $file) => $file->getQuestionId() === $questionId)) {
            if (empty($answer)) {
                return;
            }

            $file = $this->questionAnswerFileService->getUnattachedFileForAnswer($order->getId(), $questionId, $answer);
            $answer = $this->questionAnswerFileService->buildAnswer($file);
        }

        $attributes = [
            'question_id' => $questionId,
            'answer' => $answer,
            'order_id' => $order->getId(),
        ];

        if ($productId !== null) {
            $attributes['product_id'] = $productId;
            $attributes['attendee_id'] = $attendeeId;
        }

        $questionAnswer = $this->questionAnswersRepository->create($attributes);

        if ($file !== null) {
            $this->questionAnswerFileService->attachToAnswer($file->getId(), $questionAnswer->getId());
        }
    }

    /**
     * @param Collection<CreatedProductDataDTO> $createdAttendees
     * @param Collection<ProductPriceDomainObject> $productPrices
     * @throws ResourceConflictException|Exception
     */
    private function createProductQuestions(
        Collection        $createdAttendees,
        OrderDomainObject $order,
        Collection        $productPrices
    ): void
    {
        $newAttendees = $this->attendeeRepository->findWhereIn(
            field: AttendeeDomainObjectAbstract::SHORT_ID,
            values: $createdAttendees->pluck('shortId')->toArray(),
        );

        foreach ($createdAttendees as $createdAttendee) {
            $productRequestData = $createdAttendee->productRequestData;

            if ($productRequestData->questions === null) {
                continue;
            }

            $productId = $productPrices->first(
                fn(ProductPriceDomainObject $productPrice) => $productPrice->getId() === $productRequestData->product_price_id
            )->getProductId();

            // This will be null for non-ticket products
            $insertedAttendee = $newAttendees->first(
                fn(AttendeeDomainObject $attendee) => $attendee->getShortId() === $createdAttendee->shortId,
            );

            foreach ($productRequestData->questions as $question) {
                if (empty($question->response)) {
                    continue;
                }

                $this->createQuestionAnswer(
                    questionId: (int)$question->question_id,
                    answer: $question->response['answer'] ?? $question->response,
                    order: $order,
                    productId: $productId,
                    attendeeId: $insertedAttendee?->getId(),
                );
            }
        }
    }

    /**
     * @throws ResourceConflictException
     */
    private function validateOrder(OrderDomainObject $order): void
    {
        if ($order->getEmail() !== null) {
            throw new ResourceConflictException(__('This order has already been processed'));
        }

        if (Carbon::createFromTimeString($order->getReservedUntil())->isPast()) {
            throw new ResourceConflictException(__('This order has expired'));
        }

        if ($order->getStatus() !== OrderStatus::RESERVED->name) {
            throw new ResourceConflictException(__('This order has already been processed'));
        }
    }

    /**
     * @throws ResourceConflictException
     */
    private function getOrder(string $orderShortId): OrderDomainObject
    {
        $order = $this->orderRepository
            ->loadRelation(
                new Relationship(
                    domainObject: OrderItemDomainObject::class,
                    nested: [new Relationship(ProductDomainObject::class, name: 'product')]
                ))
            ->findByShortId($orderShortId);

        if ($order === null) {
            throw new ResourceNotFoundException(__('Order not found'));
        }

        if ($order->getSessionId() === null
            || !$this->sessionManagementService->verifySession($order->getSessionId())) {
            throw new UnauthorizedException(
                __('Sorry, we could not verify your session. Please restart your order.')
            );
        }

        $this->validateOrder($order);

        return $order;
    }

    private function updateOrder(OrderDomainObject $order, CompleteOrderOrderDTO $orderDTO): OrderDomainObject
    {
        $updatedOrder = $this->orderRepository
            ->loadRelation(OrderItemDomainObject::class)
            ->updateFromArray(
                $order->getId(),
                [
                    OrderDomainObjectAbstract::ADDRESS => $orderDTO->address,
                    OrderDomainObjectAbstract::FIRST_NAME => $orderDTO->first_name,
                    OrderDomainObjectAbstract::LAST_NAME => $orderDTO->last_name,
                    OrderDomainObjectAbstract::EMAIL => $this->resolveBuyerEmail($order, $orderDTO),
                    OrderDomainObjectAbstract::PHONE => $this->resolveBuyerPhone($order, $orderDTO),
                    OrderDomainObjectAbstract::PAYMENT_STATUS => $order->isPaymentRequired()
                        ? OrderPaymentStatus::AWAITING_PAYMENT->name
                        : OrderPaymentStatus::NO_PAYMENT_REQUIRED->name,
                    OrderDomainObjectAbstract::STATUS => $order->isPaymentRequired()
                        ? OrderStatus::RESERVED->name
                        : OrderStatus::COMPLETED->name,
                    OrderDomainObjectAbstract::OPTED_INTO_MARKETING_AT => $orderDTO->opted_into_marketing
                        ? Carbon::now()
                        : null,
                ]
            );

        // Update affiliate sales if this is a free order (no payment required) and has an affiliate
        if (!$order->isPaymentRequired() && $updatedOrder->getAffiliateId()) {
            $this->affiliateRepository->incrementSales(
                $updatedOrder->getAffiliateId(),
                $updatedOrder->getTotalGross()
            );
        }

        return $updatedOrder;
    }

    /**
     * A buyer who only left a phone number gets a no-mail address: e-mails skip it and the tickets go by SMS.
     */
    private function resolveBuyerEmail(OrderDomainObject $order, CompleteOrderOrderDTO $orderDTO): string
    {
        $email = $orderDTO->email !== null ? trim($orderDTO->email) : '';

        return $email !== '' ? $email : KioskSentinelEmail::forSmsOnlyOrder($order->getId());
    }

    private function resolveBuyerPhone(OrderDomainObject $order, CompleteOrderOrderDTO $orderDTO): ?string
    {
        $phone = OrderPhoneNormalizer::normalize($orderDTO->phone);
        if ($phone !== null || $orderDTO->questions === null || $orderDTO->questions->isEmpty()) {
            return $phone;
        }

        $phoneQuestionIds = $this->questionRepository
            ->findWhere([
                QuestionDomainObjectAbstract::EVENT_ID => $order->getEventId(),
                QuestionDomainObjectAbstract::TYPE => QuestionTypeEnum::PHONE->name,
                QuestionDomainObjectAbstract::BELONGS_TO => QuestionBelongsTo::ORDER->name,
            ])
            ->map(fn (QuestionDomainObject $question) => $question->getId())
            ->all();

        foreach ($orderDTO->questions as $question) {
            /** @var OrderQuestionsDTO $question */
            $answer = $question->response['answer'] ?? null;
            if (in_array((int) $question->question_id, $phoneQuestionIds, true) && is_string($answer)) {
                $phone = OrderPhoneNormalizer::normalize($answer);
                if ($phone !== null) {
                    return $phone;
                }
            }
        }

        return null;
    }

    /**
     * Check if the passed product price IDs match what exist in the order_items table
     *
     * @throws ResourceConflictException
     */
    private function validateProductPriceIdsMatchOrder(OrderDomainObject $order, Collection $productsPrices): void
    {
        $orderProductPriceIds = $order->getOrderItems()
            ?->map(fn(OrderItemDomainObject $orderItem) => $orderItem->getProductPriceId())->toArray();

        $productsPricesIds = $productsPrices->map(fn(ProductPriceDomainObject $productPrice) => $productPrice->getId());

        if ($productsPricesIds->diff($orderProductPriceIds)->isNotEmpty()) {
            throw new ResourceConflictException(__('There is an unexpected product price ID in the order'));
        }
    }

    /**
     * @throws ResourceConflictException
     */
    private function validateTicketProductsCount(OrderDomainObject $order, Collection $attendees): void
    {
        $orderAttendeeCount = $order->getOrderItems()
            ?->filter(fn(OrderItemDomainObject $orderItem) => $orderItem->getProductType() === ProductType::TICKET->name)
            ?->sum(fn(OrderItemDomainObject $orderItem) => $orderItem->getQuantity());

        $ticketAttendeeCount = $attendees
            ->filter(
                fn(CompleteOrderProductDataDTO $attendee) => $this->getProductTypeFromPriceId(
                        $attendee->product_price_id,
                        $order->getOrderItems()
                    ) === ProductType::TICKET->name)
            ->count();

        if ($orderAttendeeCount !== $ticketAttendeeCount) {
            throw new ResourceConflictException(
                __('The number of attendees does not match the number of tickets in the order')
            );
        }
    }

    /**
     * @param Collection<CompleteOrderProductDataDTO> $orderProducts
     * @throws AttendeeAgeRestrictionException
     */
    private function validateAttendeeAges(
        OrderDomainObject        $order,
        Collection               $orderProducts,
        EventSettingDomainObject $eventSettings,
    ): void
    {
        if (!$this->attendeeAgeRestrictionService->isEnabled($eventSettings)) {
            return;
        }

        $birthDates = [];

        foreach ($orderProducts as $index => $productData) {
            $orderItem = $order->getOrderItems()?->first(
                fn(OrderItemDomainObject $orderItem) => $orderItem->getProductPriceId() === $productData->product_price_id
            );

            if ($orderItem?->getProductType() !== ProductType::TICKET->name) {
                continue;
            }

            $birthDates[$index] = $productData->birth_date;
        }

        $this->attendeeAgeRestrictionService->validate(
            settings: $eventSettings,
            referenceDate: $this->attendeeAgeRestrictionService->getReferenceDate(
                $this->eventRepository->findById($order->getEventId())
            ),
            birthDatesByProductIndex: $birthDates,
        );
    }

    private function getProductTypeFromPriceId(int $priceId, Collection $orderItems): string
    {
        return $orderItems->first(fn(OrderItemDomainObject $orderItem) => $orderItem->getProductPriceId() === $priceId)
            ->getProductType();
    }
}
