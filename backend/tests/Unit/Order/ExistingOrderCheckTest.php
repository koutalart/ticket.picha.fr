<?php

declare(strict_types=1);

namespace Tests\Unit\Order;

use HiEvents\Helper\IdHelper;
use HiEvents\Models\Event;
use HiEvents\Models\Order;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\BoxOfficeTestFixtures;
use Tests\TestCase;

class ExistingOrderCheckTest extends TestCase
{
    use BoxOfficeTestFixtures;
    use DatabaseTransactions;

    private const SESSION = 'session-existing-order-buyer';

    private Event $event;

    private int $agentId;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->event, , , $agent] = $this->createEventWithProduct();
        $this->agentId = $agent->id;
    }

    public function test_no_warning_for_a_first_order(): void
    {
        $this->existingOrder(['email' => 'someone@example.test', 'phone' => '+262639999999']);

        $this->assertExistingOrder(false);
    }

    public function test_a_paid_order_with_the_same_email_is_found_whatever_the_case(): void
    {
        $this->existingOrder(['email' => 'Buyer@Example.test', 'phone' => null]);

        $this->assertExistingOrder(true);
    }

    public function test_an_open_reservation_with_the_same_phone_is_found(): void
    {
        $this->existingOrder(['status' => 'AWAITING_OFFLINE_PAYMENT', 'payment_status' => 'AWAITING_OFFLINE_PAYMENT']);

        $this->assertExistingOrder(true);
    }

    public function test_a_phone_saved_with_the_french_calling_code_is_found(): void
    {
        $this->existingOrder(['phone' => '+33639123456']);

        $this->assertExistingOrder(true);
    }

    public function test_a_phone_saved_only_as_a_question_answer_is_found(): void
    {
        $order = $this->existingOrder(['phone' => null]);
        $questionId = DB::table('questions')->insertGetId([
            'event_id' => $this->event->id,
            'title' => 'Téléphone',
            'type' => 'PHONE',
            'belongs_to' => 'ORDER',
            'required' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('question_answers')->insert([
            'question_id' => $questionId,
            'order_id' => $order->id,
            'answer' => json_encode('0639 12 34 56'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertExistingOrder(true);
    }

    public function test_a_phone_saved_only_on_the_box_office_sale_is_found(): void
    {
        $order = $this->existingOrder(['phone' => null, 'email' => null]);
        DB::table('box_office_sales')->insert([
            'idempotency_key' => uniqid('test-', true),
            'event_id' => $this->event->id,
            'agent_user_id' => $this->agentId,
            'order_id' => $order->id,
            'phone' => '+262639123456',
            'status' => 'COMPLETED',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertExistingOrder(true);
    }

    public function test_orders_that_give_no_ticket_are_ignored(): void
    {
        $this->existingOrder(['status' => 'RESERVED']);
        $this->existingOrder(['status' => 'CANCELLED']);
        $this->existingOrder(['status' => 'ABANDONED']);
        $this->existingOrder(['refund_status' => 'REFUNDED']);

        $this->assertExistingOrder(false);
    }

    public function test_a_partially_refunded_order_is_found(): void
    {
        $this->existingOrder(['refund_status' => 'PARTIALLY_REFUNDED']);

        $this->assertExistingOrder(true);
    }

    public function test_orders_of_another_event_are_ignored(): void
    {
        [$otherEvent] = $this->createEventWithProduct();
        $this->existingOrder(['event_id' => $otherEvent->id, 'email' => 'buyer@example.test']);

        $this->assertExistingOrder(false);
    }

    public function test_an_order_without_contact_details_yet_gets_no_warning(): void
    {
        $this->existingOrder(['email' => null, 'phone' => null]);

        $this->check($this->currentOrder(['email' => null, 'phone' => null]))
            ->assertOk()
            ->assertExactJson(['data' => ['has_existing_order' => false]]);
    }

    public function test_the_answer_says_nothing_about_the_existing_order_and_ignores_contact_details_sent_by_the_caller(): void
    {
        $this->existingOrder(['email' => 'victim@example.test', 'phone' => '+262639999999']);

        $this->getJson($this->url($this->currentOrder()).'&email=victim@example.test&phone=%2B262639999999')
            ->assertOk()
            ->assertExactJson(['data' => ['has_existing_order' => false]]);
    }

    public function test_another_session_cannot_ask(): void
    {
        $this->existingOrder();

        $this->getJson($this->url($this->currentOrder(), 'another-session'))->assertStatus(401);
    }

    public function test_an_order_already_paid_or_expired_cannot_ask(): void
    {
        $this->check($this->currentOrder(['status' => 'COMPLETED']))->assertStatus(409);
        $this->check($this->currentOrder(['reserved_until' => now()->subMinute()]))->assertStatus(409);
    }

    public function test_repeated_checks_of_one_order_are_limited(): void
    {
        $order = $this->currentOrder();

        foreach (range(1, 10) as $ignored) {
            $this->check($order)->assertOk();
        }

        $this->check($order)->assertStatus(429);
        $this->check($this->currentOrder())->assertOk();
    }

    public function test_checks_from_one_address_are_limited_across_orders(): void
    {
        foreach (range(1, 6) as $ignored) {
            $order = $this->currentOrder();
            foreach (range(1, 10) as $alsoIgnored) {
                $this->check($order)->assertOk();
            }
        }

        $this->check($this->currentOrder())->assertStatus(429);
    }

    private function assertExistingOrder(bool $expected): void
    {
        $this->check($this->currentOrder())
            ->assertOk()
            ->assertExactJson(['data' => ['has_existing_order' => $expected]]);
    }

    private function check(Order $order): TestResponse
    {
        return $this->getJson($this->url($order));
    }

    private function url(Order $order, string $session = self::SESSION): string
    {
        return "/public/events/{$this->event->id}/order/{$order->short_id}/existing-order?session_identifier={$session}";
    }

    private function currentOrder(array $attributes = []): Order
    {
        return $this->order([
            'status' => 'RESERVED',
            'payment_status' => 'AWAITING_PAYMENT',
            'session_id' => self::SESSION,
            'reserved_until' => now()->addMinutes(15),
            'email' => 'buyer@example.test',
            'phone' => '+262639123456',
            ...$attributes,
        ]);
    }

    private function existingOrder(array $attributes = []): Order
    {
        return $this->order([
            'status' => 'COMPLETED',
            'payment_status' => 'PAYMENT_RECEIVED',
            'email' => 'other@example.test',
            'phone' => '+262639123456',
            ...$attributes,
        ]);
    }

    private function order(array $attributes): Order
    {
        $order = new Order;
        $order->forceFill([
            'event_id' => $this->event->id,
            'total_gross' => 10,
            'currency' => 'EUR',
            'first_name' => 'Test',
            'last_name' => 'Buyer',
            'locale' => 'fr',
            'short_id' => IdHelper::shortId(IdHelper::ORDER_PREFIX),
            'public_id' => IdHelper::publicId(IdHelper::ORDER_PREFIX),
            ...$attributes,
        ])->save();

        return $order;
    }
}
