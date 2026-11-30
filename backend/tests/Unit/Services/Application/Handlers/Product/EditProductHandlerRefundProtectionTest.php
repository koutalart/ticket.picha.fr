<?php

namespace Tests\Unit\Services\Application\Handlers\Product;

use HiEvents\DomainObjects\Enums\ProductPriceType;
use HiEvents\DomainObjects\Enums\ProductType;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\ProductCategoryDomainObject;
use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductRepositoryInterface;
use HiEvents\Repository\Interfaces\TaxAndFeeRepositoryInterface;
use HiEvents\Services\Application\Handlers\Product\DTO\UpsertProductDTO;
use HiEvents\Services\Application\Handlers\Product\EditProductHandler;
use HiEvents\Services\Domain\Product\ProductPriceUpdateService;
use HiEvents\Services\Domain\Product\ProductUnlockService;
use HiEvents\Services\Domain\ProductCategory\GetProductCategoryService;
use HiEvents\Services\Domain\Tax\TaxAndProductAssociationService;
use HiEvents\Services\Infrastructure\DomainEvents\DomainEventDispatcherService;
use HiEvents\Services\Infrastructure\HtmlPurifier\HtmlPurifierService;
use Illuminate\Database\DatabaseManager;
use Mockery;
use Tests\TestCase;

class EditProductHandlerRefundProtectionTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function savedAttributes(string $title, ?bool $isRefundProtection = null): array
    {
        $saved = null;
        $product = (new ProductDomainObject)
            ->setId(12)
            ->setType(ProductPriceType::PAID->name)
            ->setProductPrices(collect());

        $products = Mockery::mock(ProductRepositoryInterface::class);
        $products->shouldReceive('loadRelation')->andReturnSelf();
        $products->shouldReceive('findById')->andReturn($product);
        $products->shouldReceive('findFirstWhere')->andReturn($product);
        $products->shouldReceive('updateWhere')->once()
            ->andReturnUsing(function (array $attributes) use (&$saved) {
                $saved = $attributes;

                return 1;
            });

        $events = Mockery::mock(EventRepositoryInterface::class);
        $events->shouldReceive('findById')->andReturn((new EventDomainObject)->setId(7)->setTimezone('Indian/Mayotte'));

        $products->shouldReceive('addTaxesAndFeesToProduct');
        $taxAndFees = Mockery::mock(TaxAndFeeRepositoryInterface::class);
        $taxAndFees->shouldReceive('findWhereIn')->andReturn(collect());
        $taxes = new TaxAndProductAssociationService($taxAndFees, $products);

        $database = Mockery::mock(DatabaseManager::class);
        $database->shouldReceive('transaction')->andReturnUsing(fn (callable $callback) => $callback());

        $prices = Mockery::mock(ProductPriceUpdateService::class);
        $prices->shouldReceive('updatePrices');

        $purifier = Mockery::mock(HtmlPurifierService::class);
        $purifier->shouldReceive('purify')->andReturnArg(0);

        $categories = Mockery::mock(GetProductCategoryService::class);
        $categories->shouldReceive('getCategory')->andReturn((new ProductCategoryDomainObject)->setId(3));

        $dispatcher = Mockery::mock(DomainEventDispatcherService::class);
        $dispatcher->shouldReceive('dispatch');

        $unlock = Mockery::mock(ProductUnlockService::class);
        $unlock->shouldReceive('validateUnlockRule');

        (new EditProductHandler($products, $taxes, $database, $prices, $purifier, $events, $categories, $dispatcher, $unlock))
            ->handle(new UpsertProductDTO(
                account_id: 1,
                event_id: 7,
                product_category_id: 3,
                title: $title,
                type: ProductPriceType::PAID,
                product_type: ProductType::TICKET,
                is_refund_protection: $isRefundProtection,
                product_id: 12,
            ));

        return $saved;
    }

    public function test_renaming_a_product_to_serenite_marks_it_as_refund_protection(): void
    {
        $this->assertTrue($this->savedAttributes('Option Sérénité')['is_refund_protection']);
    }

    public function test_a_serenite_option_without_accent_cannot_be_unmarked(): void
    {
        $this->assertTrue($this->savedAttributes('option serenite', false)['is_refund_protection']);
    }

    public function test_a_normal_product_without_flag_leaves_it_untouched(): void
    {
        $this->assertArrayNotHasKey('is_refund_protection', $this->savedAttributes('Entrée générale'));
    }

    public function test_a_normal_product_keeps_the_given_flag(): void
    {
        $this->assertFalse($this->savedAttributes('Entrée générale', false)['is_refund_protection']);
    }
}
