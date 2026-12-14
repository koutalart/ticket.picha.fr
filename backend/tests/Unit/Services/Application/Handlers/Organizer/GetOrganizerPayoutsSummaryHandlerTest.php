<?php

namespace Tests\Unit\Services\Application\Handlers\Organizer;

use HiEvents\DomainObjects\AccountDomainObject;
use HiEvents\DomainObjects\AccountStripePlatformDomainObject;
use HiEvents\DomainObjects\Enums\StripePlatform;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\Repository\Interfaces\AccountRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Services\Application\Handlers\Organizer\DTO\GetOrganizerPayoutsSummaryDTO;
use HiEvents\Services\Application\Handlers\Organizer\GetOrganizerPayoutsSummaryHandler;
use HiEvents\Services\Domain\Payment\Stripe\DTOs\StripePayoutsSummaryDTO;
use HiEvents\Services\Domain\Payment\Stripe\StripeConnectPayoutsSummaryService;
use Mockery as m;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Tests\TestCase;

class GetOrganizerPayoutsSummaryHandlerTest extends TestCase
{
    private OrganizerRepositoryInterface $organizerRepository;

    private AccountRepositoryInterface $accountRepository;

    private StripeConnectPayoutsSummaryService $payoutsSummaryService;

    private GetOrganizerPayoutsSummaryHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organizerRepository = m::mock(OrganizerRepositoryInterface::class);
        $this->accountRepository = m::mock(AccountRepositoryInterface::class);
        $this->payoutsSummaryService = m::mock(StripeConnectPayoutsSummaryService::class);

        $this->handler = new GetOrganizerPayoutsSummaryHandler(
            $this->organizerRepository,
            $this->accountRepository,
            $this->payoutsSummaryService,
        );
    }

    public function test_reads_the_connected_account_of_the_organizer(): void
    {
        $this->givenOrganizer();
        $this->givenAccount(stripeAccountId: 'acct_1UkHMmROBsKvppIj', platform: StripePlatform::IRELAND);

        $summary = new StripePayoutsSummaryDTO(status: StripePayoutsSummaryDTO::STATUS_AVAILABLE, currency: 'EUR');
        $this->payoutsSummaryService->shouldReceive('getSummary')
            ->once()
            ->with('acct_1UkHMmROBsKvppIj', StripePlatform::IRELAND, 'EUR')
            ->andReturn($summary);

        $this->assertSame($summary, $this->handler->handle(new GetOrganizerPayoutsSummaryDTO(organizerId: 9, accountId: 6)));
    }

    public function test_without_connected_account_nothing_is_asked_to_stripe(): void
    {
        $this->givenOrganizer();
        $this->givenAccount(stripeAccountId: null, platform: null);

        $this->payoutsSummaryService->shouldNotReceive('getSummary');

        $summary = $this->handler->handle(new GetOrganizerPayoutsSummaryDTO(organizerId: 9, accountId: 6));

        $this->assertSame(StripePayoutsSummaryDTO::STATUS_NOT_CONNECTED, $summary->status);
    }

    public function test_an_organizer_of_another_account_is_rejected(): void
    {
        $this->organizerRepository->shouldReceive('findFirstWhere')
            ->once()
            ->with(['id' => 9, 'account_id' => 7])
            ->andReturnNull();

        $this->expectException(ResourceNotFoundException::class);

        $this->handler->handle(new GetOrganizerPayoutsSummaryDTO(organizerId: 9, accountId: 7));
    }

    private function givenOrganizer(): void
    {
        $organizer = m::mock(OrganizerDomainObject::class);
        $organizer->shouldReceive('getCurrency')->andReturn('EUR');

        $this->organizerRepository->shouldReceive('findFirstWhere')
            ->once()
            ->with(['id' => 9, 'account_id' => 6])
            ->andReturn($organizer);
    }

    private function givenAccount(?string $stripeAccountId, ?StripePlatform $platform): void
    {
        $account = m::mock(AccountDomainObject::class);
        $account->shouldReceive('getActiveStripeAccountId')->andReturn($stripeAccountId);
        $account->shouldReceive('getActiveStripePlatform')->andReturn($platform);

        $this->accountRepository->shouldReceive('loadRelation')
            ->once()
            ->with(AccountStripePlatformDomainObject::class)
            ->andReturnSelf();
        $this->accountRepository->shouldReceive('findById')
            ->once()
            ->with(6)
            ->andReturn($account);
    }
}
