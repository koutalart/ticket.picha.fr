<?php

namespace Tests\Unit\Services\Domain\Payment\Stripe;

use HiEvents\Exceptions\Stripe\StripeClientConfigurationException;
use HiEvents\Exceptions\Stripe\StripePayoutsSummaryUnavailableException;
use HiEvents\Services\Domain\Payment\Stripe\DTOs\StripePayoutsSummaryDTO;
use HiEvents\Services\Domain\Payment\Stripe\StripeConnectPayoutsSummaryService;
use HiEvents\Services\Domain\Payment\Stripe\StripePayoutPlanner;
use HiEvents\Services\Domain\Payment\Stripe\StripePayoutsSummaryBuilder;
use HiEvents\Services\Infrastructure\Stripe\StripeClientFactory;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Mockery as m;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

class StripeConnectPayoutsSummaryServiceTest extends TestCase
{
    private StripeClientFactory $stripeClientFactory;

    private Repository $cache;

    private StripeConnectPayoutsSummaryService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->stripeClientFactory = m::mock(StripeClientFactory::class);
        $this->cache = new Repository(new ArrayStore);

        $this->service = new StripeConnectPayoutsSummaryService(
            $this->stripeClientFactory,
            new StripePayoutsSummaryBuilder(new StripePayoutPlanner),
            $this->cache,
            m::mock(LoggerInterface::class)->shouldIgnoreMissing(),
        );
    }

    public function test_stripe_errors_become_a_dedicated_exception_and_are_not_cached(): void
    {
        $this->stripeClientFactory->shouldReceive('createForPlatform')
            ->twice()
            ->andThrow(new StripeClientConfigurationException('No key'));

        foreach ([1, 2] as $attempt) {
            try {
                $this->service->getSummary('acct_1UkHMmROBsKvppIj', null, 'EUR');
                $this->fail('An exception was expected');
            } catch (StripePayoutsSummaryUnavailableException $exception) {
                $this->assertInstanceOf(StripeClientConfigurationException::class, $exception->getPrevious());
            }
        }
    }

    public function test_a_summary_in_cache_does_not_call_stripe(): void
    {
        $cached = new StripePayoutsSummaryDTO(status: StripePayoutsSummaryDTO::STATUS_AVAILABLE, currency: 'EUR', pending: 5580.10);
        $this->cache->put('stripe_payouts_summary:v2:acct_1UkHMmROBsKvppIj:eur', $cached, 300);

        $this->stripeClientFactory->shouldNotReceive('createForPlatform');

        $this->assertSame($cached, $this->service->getSummary('acct_1UkHMmROBsKvppIj', null, 'EUR'));
    }
}
