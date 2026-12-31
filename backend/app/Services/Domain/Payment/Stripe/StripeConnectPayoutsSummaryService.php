<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\Payment\Stripe;

use HiEvents\DomainObjects\Enums\StripePlatform;
use HiEvents\Exceptions\Stripe\StripeClientConfigurationException;
use HiEvents\Exceptions\Stripe\StripePayoutsSummaryUnavailableException;
use HiEvents\Services\Domain\Payment\Stripe\DTOs\StripePayoutsSummaryDTO;
use HiEvents\Services\Infrastructure\Stripe\StripeClientFactory;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Psr\Log\LoggerInterface;
use Stripe\Exception\ApiErrorException;

/**
 * Reads, live on the organizer's Stripe Connect account, what Stripe will pay out and when.
 * Kept in cache a few minutes so the dashboard does not call Stripe on every display.
 */
class StripeConnectPayoutsSummaryService
{
    private const CACHE_TTL_SECONDS = 300;

    private const PAGE_SIZE = 100;

    public function __construct(
        private readonly StripeClientFactory $stripeClientFactory,
        private readonly StripePayoutsSummaryBuilder $summaryBuilder,
        private readonly CacheRepository $cache,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @throws StripePayoutsSummaryUnavailableException
     */
    public function getSummary(string $stripeAccountId, ?StripePlatform $platform, string $currency): StripePayoutsSummaryDTO
    {
        $cacheKey = sprintf('stripe_payouts_summary:v2:%s:%s', $stripeAccountId, strtolower($currency));

        return $this->cache->remember(
            $cacheKey,
            self::CACHE_TTL_SECONDS,
            fn () => $this->fetchSummary($stripeAccountId, $platform, $currency),
        );
    }

    /**
     * @throws StripePayoutsSummaryUnavailableException
     */
    private function fetchSummary(string $stripeAccountId, ?StripePlatform $platform, string $currency): StripePayoutsSummaryDTO
    {
        try {
            $client = $this->stripeClientFactory->createForPlatform($platform);
            $opts = ['stripe_account' => $stripeAccountId];

            $account = $client->accounts->retrieve($stripeAccountId);
            $balance = $client->balance->retrieve(null, $opts);
            $balanceTransactions = $client->balanceTransactions
                ->all(['limit' => self::PAGE_SIZE], $opts)
                ->autoPagingIterator();
            $payouts = $client->payouts
                ->all(['limit' => self::PAGE_SIZE], $opts)
                ->autoPagingIterator();

            return $this->summaryBuilder->build(
                currency: $currency,
                balance: $balance,
                balanceTransactions: $balanceTransactions,
                payouts: $payouts,
                payoutSchedule: $account->settings->payouts->schedule ?? null,
            );
        } catch (ApiErrorException|StripeClientConfigurationException $exception) {
            $this->logger->error('Failed to read the Stripe payouts summary', [
                'stripe_account_id' => $stripeAccountId,
                'platform' => $platform?->value,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            throw new StripePayoutsSummaryUnavailableException(
                __('Stripe payouts are unavailable for the moment'),
                previous: $exception,
            );
        }
    }
}
