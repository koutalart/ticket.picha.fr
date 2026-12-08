<?php

declare(strict_types=1);

namespace Tests\Unit\LiveChat;

use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\LiveChatMessageDomainObject;
use HiEvents\DomainObjects\ProductCategoryDomainObject;
use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\DomainObjects\ProductPriceDomainObject;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsAssistantCallRepositoryInterface;
use HiEvents\Services\Domain\Event\EventShareUrlService;
use HiEvents\Services\Domain\LiveChat\DTO\LiveChatRequestDTO;
use HiEvents\Services\Domain\LiveChat\LiveChatReplyGenerator;
use HiEvents\Services\Domain\Product\ProductFilterService;
use HiEvents\Services\Domain\Sms\DTO\SmsAssistantEventInfoDTO;
use HiEvents\Services\Domain\Sms\DTO\SmsAssistantTicketInfoDTO;
use HiEvents\Services\Domain\Sms\SmsAssistantEventCatalogService;
use HiEvents\Services\Infrastructure\AI\ClaudeStructuredOutputClient;
use HiEvents\Services\Infrastructure\AI\DTO\ClaudeStructuredAnswerDTO;
use HiEvents\Services\Infrastructure\AnickaMemory\AnickaMemoryReader;
use Illuminate\Config\Repository;
use Mockery;
use Psr\Log\NullLogger;
use Tests\TestCase;

class LiveChatBookingContextTest extends TestCase
{
    public function test_no_booking_button_when_the_chat_window_does_not_show_it(): void
    {
        [$system, $context] = $this->prompt(bookingButtonShown: false);

        $this->assertStringContainsString('Bouton « Réserver » en haut de la fenêtre : non', $context);
        $this->assertStringNotContainsString('Bouton « Réserver » en haut de la fenêtre : oui', $context);
        $this->assertStringContainsString("Ne parle jamais d'un bouton que les données ne disent pas affiché", $system);
    }

    public function test_booking_button_when_the_chat_window_shows_it(): void
    {
        [, $context] = $this->prompt(bookingButtonShown: true);

        $this->assertStringContainsString("Bouton « Réserver » en haut de la fenêtre : oui, pour l'événement de la page consultée", $context);
    }

    public function test_no_booking_button_when_the_current_event_is_not_listed(): void
    {
        [, $context] = $this->prompt(bookingButtonShown: true, currentEventId: 99);

        $this->assertStringContainsString('Bouton « Réserver » en haut de la fenêtre : non', $context);
    }

    public function test_a_visitor_on_the_event_page_is_pointed_to_the_form_not_to_the_link(): void
    {
        [$system, $context] = $this->prompt(bookingButtonShown: false, bookingFormOnPage: true);

        $this->assertStringContainsString("Visiteur déjà sur la page de l'événement, formulaire de réservation sur la page : oui", $context);
        $this->assertStringContainsString("sous la présentation et la description de l'événement", $system);
        $this->assertStringContainsString("le bouton « Acheter » en bas de l'écran", $system);
        $this->assertStringContainsString("n'envoie jamais le lien de cet événement", $system);
    }

    public function test_a_visitor_elsewhere_is_not_said_to_be_on_the_event_page(): void
    {
        [, $context] = $this->prompt(bookingButtonShown: false, bookingFormOnPage: false);

        $this->assertStringContainsString("Visiteur déjà sur la page de l'événement, formulaire de réservation sur la page : non", $context);
    }

    public function test_the_mandatory_serenite_option_is_given_with_the_total_price(): void
    {
        [$system, $context] = $this->prompt(bookingButtonShown: true, tickets: [
            new SmsAssistantTicketInfoDTO(name: 'VIP', price: 20.49, currency: 'EUR', availability: SmsAssistantTicketInfoDTO::ON_SALE, mandatoryRefundProtection: 0.99),
            new SmsAssistantTicketInfoDTO(name: 'Prévente', price: 10.0, currency: 'EUR', availability: SmsAssistantTicketInfoDTO::ON_SALE),
        ]);

        $this->assertStringContainsString('"prix": 20.49', $context);
        $this->assertStringContainsString('"option_serenite_obligatoire": 0.99', $context);
        $this->assertStringContainsString('"prix_option_serenite_comprise": 21.48', $context);
        $this->assertSame(1, substr_count($context, 'option_serenite_obligatoire'));
        $this->assertStringContainsString('« 21,48 €, option sérénité comprise »', $system);
        $this->assertStringContainsString("N'arrondis jamais un prix", $system);
    }

    public function test_remaining_places_question_on_the_finale_is_answered_first_with_the_booking_button(): void
    {
        [$system, $context] = $this->prompt(bookingButtonShown: true, bookingFormOnPage: true, tickets: [
            new SmsAssistantTicketInfoDTO(name: 'Place gradin', price: 10.0, currency: 'EUR', availability: SmsAssistantTicketInfoDTO::ON_SALE),
            new SmsAssistantTicketInfoDTO(name: 'Place VIP', price: 20.49, currency: 'EUR', availability: SmsAssistantTicketInfoDTO::ON_SALE, mandatoryRefundProtection: 0.99),
        ]);

        $this->assertStringContainsString("Bouton « Réserver » en haut de la fenêtre : oui", $context);
        $this->assertStringContainsString('« Il reste des places ? »', $system);
        $this->assertStringContainsString('oui ou non en une phrase', $system);
        $this->assertStringContainsString('jamais avec le formulaire de la page ni le bouton « Acheter », même si la consigne ou ta mémoire disent le contraire', $system);
        $this->assertStringContainsString('Option sérénité facultative (billet sans "option_serenite_obligatoire") : n\'en parle jamais', $system);
        $this->assertStringContainsString("Frais de service : n'en parle jamais", $system);
        $this->assertStringNotContainsString('frais_en_plus', $context);
        $this->assertStringContainsString('est ignorée sur ces sujets', $system);
        $this->assertStringContainsString('"messages" contient une bulle courte, deux au plus', $system);
        $this->assertSame(1, substr_count($context, 'option_serenite_obligatoire'));
    }

    public function test_service_fees_are_never_mentioned(): void
    {
        $this->assertSame([
            'Oui, il reste des places en ligne.',
            'Tu peux réserver direct avec le bouton Réserver en haut.',
        ], LiveChatReplyGenerator::withoutFees([
            'Oui, il reste des places en ligne.',
            'Des frais de service de 0,99 euro par billet s\'ajoutent au paiement. Tu peux réserver direct avec le bouton Réserver en haut.',
        ]));
        $this->assertSame(['Dès 10 €.'], LiveChatReplyGenerator::withoutFees(['Dès 10 €.', 'Frais en plus au paiement.']));
    }

    public function test_a_direct_question_on_fees_gets_one_sentence(): void
    {
        $this->assertSame(
            ['Les frais sont détaillés avant le paiement.'],
            LiveChatReplyGenerator::withoutFees(['Les frais de service sont de 0,99 € par billet. Ces frais couvrent le paiement.'], true),
        );
    }

    public function test_the_catalog_gives_the_mandatory_serenite_option_of_a_paid_ticket(): void
    {
        $vip = (new ProductDomainObject)->setId(1)->setTitle('VIP')->setType('PAID')->setProductPrices(collect([
            (new ProductPriceDomainObject)->setId(1)->setPrice(20.49)->setIsAvailable(true)->setRefundProtectionIncluded(0.99),
        ]));
        $cheap = (new ProductDomainObject)->setId(2)->setTitle('Prévente')->setType('PAID')->setProductPrices(collect([
            (new ProductPriceDomainObject)->setId(2)->setPrice(10.0)->setIsAvailable(true),
        ]));
        $category = (new ProductCategoryDomainObject)->setId(1);
        $category->setProducts(collect([$vip, $cheap]));
        $event = (new EventDomainObject)->setId(33)->setTitle('Gala')->setCurrency('EUR')->setTimezone('Indian/Mayotte')
            ->setStartDate(now()->addDays(10)->toDateTimeString())
            ->setProductCategories(collect([$category]));

        $events = Mockery::mock(EventRepositoryInterface::class);
        $events->shouldReceive('loadRelation')->andReturnSelf();
        $events->shouldReceive('findWhere')->andReturn(collect([$event]));
        $filter = Mockery::mock(ProductFilterService::class);
        $filter->shouldReceive('filter')->andReturn(collect([$category]));
        $urls = Mockery::mock(EventShareUrlService::class);
        $urls->shouldReceive('forEvent')->andReturn('https://ticket.picha.fr/e/33');

        $tickets = (new SmsAssistantEventCatalogService($events, $filter, $urls))->getUpcomingEvents(4)->first()->tickets;

        $this->assertSame(0.99, $tickets[0]->mandatoryRefundProtection);
        $this->assertNull($tickets[1]->mandatoryRefundProtection);
    }

    /**
     * @param  list<SmsAssistantTicketInfoDTO>|null  $tickets
     * @return array{0: string, 1: string}
     */
    private function prompt(bool $bookingButtonShown, bool $bookingFormOnPage = false, int $currentEventId = 33, ?array $tickets = null): array
    {
        $captured = [];
        $claude = Mockery::mock(ClaudeStructuredOutputClient::class);
        $claude->shouldReceive('isConfigured')->andReturn(true);
        $claude->shouldReceive('askWithUsage')
            ->once()
            ->withArgs(function (string $system, array $content) use (&$captured) {
                $captured = [$system, $content[0]['text']];

                return true;
            })
            ->andReturn(new ClaudeStructuredAnswerDTO(
                data: ['messages' => ['20,49 euros.'], 'needs_follow_up' => false, 'ask_contact' => false, 'reason' => null, 'intent' => 'none', 'question_for_organizer' => null],
                model: 'claude-haiku-5-5',
                inputTokens: 10,
                outputTokens: 5,
            ));
        $calls = Mockery::mock(SmsAssistantCallRepositoryInterface::class);
        $calls->shouldReceive('countWhere')->andReturn(0);
        $calls->shouldReceive('create');

        $generator = new LiveChatReplyGenerator(
            $claude,
            $calls,
            new Repository(['services' => ['live_chat' => ['daily_limit' => 300, 'model' => 'claude-haiku-5-5']]]),
            new NullLogger,
            new AnickaMemoryReader(new Repository([]), new NullLogger),
        );

        $generator->generate(new LiveChatRequestDTO(
            organizerId: 4,
            sessionId: 1,
            smsConversationId: null,
            organizerName: 'CCI Mayotte',
            timezone: 'Indian/Mayotte',
            instructions: null,
            tutoiement: true,
            contactKnown: false,
            currentEventId: $currentEventId,
            thread: collect([(new LiveChatMessageDomainObject)->setAuthorType('VISITOR')->setContent("c'est combien le VIP ?")]),
            events: collect([new SmsAssistantEventInfoDTO(
                title: 'Gala',
                startsAt: '2026-12-20 20:00',
                endsAt: null,
                venue: 'Mamoudzou',
                url: 'https://ticket.picha.fr/e/33',
                tickets: $tickets ?? [new SmsAssistantTicketInfoDTO(name: 'Prévente', price: 15.0, currency: 'EUR', availability: SmsAssistantTicketInfoDTO::ON_SALE)],
                id: 33,
            )]),
            visitorMessageNumber: 1,
            bookingButtonShown: $bookingButtonShown,
            bookingFormOnPage: $bookingFormOnPage,
        ));

        return $captured;
    }
}
