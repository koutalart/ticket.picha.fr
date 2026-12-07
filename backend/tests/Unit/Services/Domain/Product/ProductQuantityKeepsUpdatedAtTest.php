<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Domain\Product;

use HiEvents\Services\Domain\Product\ProductQuantityUpdateService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\BoxOfficeTestFixtures;
use Tests\TestCase;

class ProductQuantityKeepsUpdatedAtTest extends TestCase
{
    use BoxOfficeTestFixtures;
    use DatabaseTransactions;

    public function test_a_sale_does_not_date_a_change_of_the_ticket(): void
    {
        [, , $price] = $this->createEventWithProduct();
        DB::table('product_prices')->where('id', $price->id)->update(['updated_at' => '2026-11-01 10:00:00']);
        $service = $this->app->make(ProductQuantityUpdateService::class);

        $service->increaseQuantitySold($price->id, 2);
        $service->decreaseQuantitySold($price->id);

        $row = DB::table('product_prices')->where('id', $price->id)->first();
        $this->assertSame(1, (int) $row->quantity_sold);
        $this->assertSame('2026-11-01 10:00:00', substr((string) $row->updated_at, 0, 19));
    }
}
