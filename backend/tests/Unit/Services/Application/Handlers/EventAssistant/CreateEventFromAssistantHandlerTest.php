<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Application\Handlers\EventAssistant;

use HiEvents\DomainObjects\AccountDomainObject;
use HiEvents\DomainObjects\AccountStripePlatformDomainObject;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\ProductCategoryDomainObject;
use HiEvents\DomainObjects\Status\EventStatus;
use HiEvents\Repository\Interfaces\AccountRepositoryInterface;
use HiEvents\Repository\Interfaces\EventSettingsRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductCategoryRepositoryInterface;
use HiEvents\Services\Application\Handlers\Event\CreateEventHandler;
use HiEvents\Services\Application\Handlers\Event\DTO\CreateEventDTO;
use HiEvents\Services\Application\Handlers\EventAssistant\CreateEventFromAssistantHandler;
use HiEvents\Services\Application\Handlers\EventAssistant\DTO\CreateEventFromAssistantDTO;
use HiEvents\Services\Application\Handlers\Product\CreateProductHandler;
use HiEvents\Services\Application\Handlers\Product\DTO\UpsertProductDTO;
use Illuminate\Config\Repository;
use Illuminate\Database\DatabaseManager;
use Mockery;
use Tests\TestCase;

class CreateEventFromAssistantHandlerTest extends TestCase
{
    private ?CreateEventDTO $createdEvent = null;

    /** @var UpsertProductDTO[] */
    private array $createdProducts = [];

    private function handler(bool $saasMode, bool $stripeConnected = false): CreateEventFromAssistantHandler
    {
        $createEvent = Mockery::mock(CreateEventHandler::class);
        $createEvent->shouldReceive('handle')->andReturnUsing(function (CreateEventDTO $dto) {
            $this->createdEvent = $dto;

            return (new EventDomainObject)->setId(42);
        });

        $createProduct = Mockery::mock(CreateProductHandler::class);
        $createProduct->shouldReceive('handle')->andReturnUsing(function (UpsertProductDTO $dto) {
            $this->createdProducts[] = $dto;

            return Mockery::mock(\HiEvents\DomainObjects\ProductDomainObject::class);
        });

        $categories = Mockery::mock(ProductCategoryRepositoryInterface::class);
        $categories->shouldReceive('findFirstWhere')->andReturn((new ProductCategoryDomainObject)->setId(7));

        $settings = Mockery::mock(EventSettingsRepositoryInterface::class);
        $settings->shouldReceive('updateWhere');

        $database = Mockery::mock(DatabaseManager::class);
        $database->shouldReceive('transaction')->andReturnUsing(fn (callable $callback) => $callback());

        $account = Mockery::mock(AccountDomainObject::class);
        $account->shouldReceive('isStripeSetupComplete')->andReturn($stripeConnected);
        $accounts = Mockery::mock(AccountRepositoryInterface::class);
        $accounts->shouldReceive('loadRelation')->with(AccountStripePlatformDomainObject::class)->andReturnSelf();
        $accounts->shouldReceive('findById')->andReturn($account);

        return new CreateEventFromAssistantHandler(
            $createEvent,
            $createProduct,
            $categories,
            $settings,
            $database,
            $accounts,
            new Repository(['app' => ['saas_mode_enabled' => $saasMode]]),
        );
    }

    private function dto(array $tickets, bool $publish = true): CreateEventFromAssistantDTO
    {
        return new CreateEventFromAssistantDTO(
            account_id: 1,
            user_id: 2,
            organizer_id: 3,
            title: 'Happy Birthday Wawa',
            start_date: '2026-12-11 20:00',
            end_date: null,
            venue: '5/5, Mamoudzou',
            description: 'Trois soirs, trois villes.',
            price: 0,
            online_quantity: null,
            box_office_quantity: null,
            tickets: $tickets,
            publish: $publish,
        );
    }

    public function test_free_event_goes_live_right_away_even_without_stripe(): void
    {
        $this->handler(saasMode: true)->handle($this->dto([['title' => 'Entrée gratuite', 'price' => 0.0, 'quantity' => 200]]));

        self::assertSame(EventStatus::LIVE->name, $this->createdEvent->status);
        self::assertCount(1, $this->createdProducts);
        self::assertSame(200, $this->createdProducts[0]->prices->first()->initial_quantity_available);
    }

    public function test_paid_event_without_stripe_stays_a_draft(): void
    {
        $this->handler(saasMode: true)->handle($this->dto([['title' => 'Prévente', 'price' => 25.0, 'quantity' => null]]));

        self::assertSame(EventStatus::DRAFT->name, $this->createdEvent->status);
    }

    public function test_paid_event_with_stripe_goes_live(): void
    {
        $this->handler(saasMode: true, stripeConnected: true)->handle($this->dto([['title' => 'Prévente', 'price' => 25.0, 'quantity' => null]]));

        self::assertSame(EventStatus::LIVE->name, $this->createdEvent->status);
    }

    public function test_every_rate_becomes_its_own_ticket(): void
    {
        $this->handler(saasMode: false)->handle($this->dto([
            ['title' => 'Prévente', 'price' => 25.0, 'quantity' => 100],
            ['title' => 'Sur place', 'price' => 30.0, 'quantity' => null],
            ['title' => 'VIP', 'price' => 300.0, 'quantity' => 20],
        ]));

        self::assertSame(EventStatus::LIVE->name, $this->createdEvent->status);
        self::assertSame(['Prévente', 'Sur place', 'VIP'], array_map(fn (UpsertProductDTO $dto) => $dto->title, $this->createdProducts));
        self::assertSame([25.0, 30.0, 300.0], array_map(fn (UpsertProductDTO $dto) => $dto->prices->first()->price, $this->createdProducts));
        foreach ($this->createdProducts as $product) {
            self::assertFalse($product->is_hidden);
            self::assertTrue($product->is_visible_at_box_office);
        }
    }

    public function test_without_publish_the_event_stays_a_draft(): void
    {
        $this->handler(saasMode: false)->handle($this->dto([['title' => 'Entrée gratuite', 'price' => 0.0, 'quantity' => null]], publish: false));

        self::assertSame(EventStatus::DRAFT->name, $this->createdEvent->status);
    }
}
