<?php

namespace Tests\Unit\Services\Application\Handlers\Product;

use HiEvents\DomainObjects\Enums\ProductPriceType;
use HiEvents\DomainObjects\Enums\ProductType;
use HiEvents\DomainObjects\ProductCategoryDomainObject;
use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\Services\Application\Handlers\Product\CreateProductHandler;
use HiEvents\Services\Application\Handlers\Product\DTO\UpsertProductDTO;
use HiEvents\Services\Domain\CheckInList\DefaultCheckInListService;
use HiEvents\Services\Domain\Product\CreateProductService;
use HiEvents\Services\Domain\Product\DTO\ProductPriceDTO;
use HiEvents\Services\Domain\Product\ProductUnlockService;
use HiEvents\Services\Domain\ProductCategory\GetProductCategoryService;
use Illuminate\Database\DatabaseManager;
use Mockery;
use Tests\TestCase;

class CreateProductHandlerRefundProtectionTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function createdProduct(string $title, ?bool $isRefundProtection = null): ProductDomainObject
    {
        $created = null;

        $createService = Mockery::mock(CreateProductService::class);
        $createService->shouldReceive('createProduct')->once()
            ->andReturnUsing(function (ProductDomainObject $product) use (&$created) {
                $created = $product;

                return $product->setId(99);
            });

        $categories = Mockery::mock(GetProductCategoryService::class);
        $categories->shouldReceive('getCategory')->andReturn((new ProductCategoryDomainObject)->setId(3));

        $checkInLists = Mockery::mock(DefaultCheckInListService::class);
        $checkInLists->shouldReceive('addTicket')->once();

        $database = Mockery::mock(DatabaseManager::class);
        $database->shouldReceive('transaction')->andReturnUsing(fn (callable $callback) => $callback());

        $unlock = Mockery::mock(ProductUnlockService::class);
        $unlock->shouldReceive('validateUnlockRule');

        (new CreateProductHandler($createService, $categories, $checkInLists, $database, $unlock))
            ->handle(new UpsertProductDTO(
                account_id: 1,
                event_id: 7,
                product_category_id: 3,
                title: $title,
                type: ProductPriceType::PAID,
                product_type: ProductType::TICKET,
                prices: collect([new ProductPriceDTO(price: 0.49)]),
                is_refund_protection: $isRefundProtection,
            ));

        return $created;
    }

    public function test_a_serenite_option_with_accent_is_always_marked_as_refund_protection(): void
    {
        $this->assertTrue($this->createdProduct('Option sérénité')->getIsRefundProtection());
    }

    public function test_a_serenite_option_without_accent_is_marked_even_when_unchecked(): void
    {
        $this->assertTrue($this->createdProduct('OPTION SERENITE', false)->getIsRefundProtection());
    }

    public function test_a_normal_product_is_not_marked(): void
    {
        $this->assertFalse($this->createdProduct('Entrée générale')->getIsRefundProtection());
    }

    public function test_a_normal_product_keeps_the_given_flag(): void
    {
        $this->assertTrue($this->createdProduct('Assurance annulation', true)->getIsRefundProtection());
    }
}
