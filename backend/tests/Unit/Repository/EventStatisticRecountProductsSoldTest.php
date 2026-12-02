<?php

namespace Tests\Unit\Repository;

use HiEvents\DomainObjects\Enums\ProductType;
use HiEvents\Helper\IdHelper;
use HiEvents\Models\Event;
use HiEvents\Models\Order;
use HiEvents\Models\Product;
use HiEvents\Models\ProductPrice;
use HiEvents\Repository\Interfaces\EventStatisticRepositoryInterface;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\BoxOfficeTestFixtures;
use Tests\TestCase;

class EventStatisticRecountProductsSoldTest extends TestCase
{
    use BoxOfficeTestFixtures;
    use DatabaseTransactions;

    public function test_cancellation_protection_lines_and_cancelled_orders_are_not_counted(): void
    {
        [$event, $ticket, $ticketPrice] = $this->createEventWithProduct(20.00);
        [$protection, $protectionPrice] = $this->protectionProduct($event);

        $first = $this->order($event, 'COMPLETED', '2026-12-01 10:00:00');
        $this->item($first, $ticket, $ticketPrice, 2);
        $this->item($first, $protection, $protectionPrice, 1);

        $second = $this->order($event, 'COMPLETED', '2026-12-02 09:00:00');
        $this->item($second, $ticket, $ticketPrice, 1);
        $this->item($second, $protection, $protectionPrice, 1);

        $cancelled = $this->order($event, 'CANCELLED', '2026-12-02 11:00:00');
        $this->item($cancelled, $ticket, $ticketPrice, 4);

        $this->statistics($event, 'event_statistics', ['products_sold' => 9]);
        $this->statistics($event, 'event_daily_statistics', ['products_sold' => 3, 'date' => '2026-12-01']);
        $this->statistics($event, 'event_daily_statistics', ['products_sold' => 6, 'date' => '2026-12-02']);
        $this->statistics($event, 'event_daily_statistics', ['products_sold' => 5, 'date' => '2026-12-03']);

        $total = app(EventStatisticRepositoryInterface::class)->recountProductsSold($event->id);

        $this->assertSame(3, $total);
        $this->assertSame(3, (int) DB::table('event_statistics')->where('event_id', $event->id)->value('products_sold'));
        $this->assertSame(
            ['2026-12-01' => 2, '2026-12-02' => 1, '2026-12-03' => 0],
            DB::table('event_daily_statistics')
                ->where('event_id', $event->id)
                ->orderBy('date')
                ->pluck('products_sold', 'date')
                ->map(fn ($value) => (int) $value)
                ->mapWithKeys(fn ($value, $date) => [substr((string) $date, 0, 10) => $value])
                ->all(),
        );
    }

    public function test_recount_is_idempotent(): void
    {
        [$event, $ticket, $ticketPrice] = $this->createEventWithProduct(20.00);
        $order = $this->order($event, 'COMPLETED', '2026-12-01 10:00:00');
        $this->item($order, $ticket, $ticketPrice, 2);
        $this->statistics($event, 'event_statistics', ['products_sold' => 7]);

        $repository = app(EventStatisticRepositoryInterface::class);
        $repository->recountProductsSold($event->id);

        $this->assertSame(2, $repository->recountProductsSold($event->id));
    }

    private function protectionProduct(Event $event): array
    {
        $product = Product::create([
            'event_id' => $event->id,
            'title' => 'Option sérénité / commande',
            'product_type' => ProductType::GENERAL->name,
            'type' => 'PAID',
            'order' => 2,
            'is_refund_protection' => true,
        ]);

        $price = ProductPrice::create([
            'product_id' => $product->id,
            'price' => 0.49,
            'initial_quantity_available' => null,
            'quantity_sold' => 0,
            'order' => 1,
        ]);

        return [$product, $price];
    }

    private function order(Event $event, string $status, string $createdAt): Order
    {
        $order = Order::create([
            'event_id' => $event->id,
            'total_gross' => 20,
            'currency' => 'EUR',
            'status' => $status,
            'payment_status' => 'PAYMENT_RECEIVED',
            'first_name' => 'Test',
            'last_name' => 'Client',
            'email' => 'client@example.test',
            'locale' => 'fr',
            'short_id' => IdHelper::shortId(IdHelper::ORDER_PREFIX),
            'public_id' => IdHelper::publicId(IdHelper::ORDER_PREFIX),
        ]);
        Order::whereKey($order->id)->update(['created_at' => $createdAt]);

        return $order;
    }

    private function item(Order $order, Product $product, ProductPrice $price, int $quantity): void
    {
        DB::table('order_items')->insert([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_price_id' => $price->id,
            'product_type' => $product->product_type,
            'item_name' => $product->title,
            'quantity' => $quantity,
            'price' => $price->price,
            'total_before_additions' => $price->price * $quantity,
            'total_gross' => $price->price * $quantity,
        ]);
    }

    private function statistics(Event $event, string $table, array $values): void
    {
        DB::table($table)->insert(array_merge([
            'event_id' => $event->id,
            'created_at' => now(),
            'updated_at' => now(),
        ], $values));
    }
}
