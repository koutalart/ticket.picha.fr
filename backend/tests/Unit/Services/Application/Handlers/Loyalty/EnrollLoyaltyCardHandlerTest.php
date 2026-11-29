<?php

namespace Tests\Unit\Services\Application\Handlers\Loyalty;

use HiEvents\DomainObjects\LoyaltyCardDomainObject;
use HiEvents\DomainObjects\LoyaltyProgramDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\Exceptions\LoyaltyCardException;
use HiEvents\Exceptions\ResourceNotFoundException;
use HiEvents\Mail\Loyalty\LoyaltyCardMail;
use HiEvents\Repository\Interfaces\LoyaltyCardRepositoryInterface;
use HiEvents\Repository\Interfaces\LoyaltyProgramRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Services\Application\Handlers\Loyalty\DTO\EnrollLoyaltyCardDTO;
use HiEvents\Services\Application\Handlers\Loyalty\EnrollLoyaltyCardHandler;
use HiEvents\Services\Domain\Loyalty\LoyaltyContactService;
use HiEvents\Services\Infrastructure\HtmlPurifier\HtmlPurifierService;
use Illuminate\Contracts\Mail\Mailer;
use Mockery as m;
use Psr\Log\NullLogger;
use Tests\TestCase;

class EnrollLoyaltyCardHandlerTest extends TestCase
{
    private LoyaltyProgramRepositoryInterface $programRepository;

    private LoyaltyCardRepositoryInterface $cardRepository;

    private Mailer $mailer;

    private EnrollLoyaltyCardHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->programRepository = m::mock(LoyaltyProgramRepositoryInterface::class);
        $this->cardRepository = m::mock(LoyaltyCardRepositoryInterface::class);
        $purifier = m::mock(HtmlPurifierService::class);
        $purifier->shouldReceive('purify')->andReturnUsing(fn (?string $value) => $value);

        $contactService = m::mock(LoyaltyContactService::class);
        $contactService->shouldReceive('link')->andReturnUsing(fn (LoyaltyCardDomainObject $card) => $card);

        $this->mailer = m::mock(Mailer::class);
        $organizerRepository = m::mock(OrganizerRepositoryInterface::class);
        $organizerRepository->shouldReceive('findById')->with(24)->andReturn((new OrganizerDomainObject)->setName('La Terrasse de la Barge'));

        $this->handler = new EnrollLoyaltyCardHandler($this->programRepository, $this->cardRepository, $purifier, $contactService, new NullLogger, $this->mailer, $organizerRepository);
    }

    public function test_refuses_an_inactive_program(): void
    {
        $this->programRepository->shouldReceive('findFirstWhere')
            ->with(['organizer_id' => 24, 'is_active' => true])->andReturnNull();
        $this->expectException(ResourceNotFoundException::class);

        $this->handler->handle(new EnrollLoyaltyCardDTO(organizer_id: 24, first_name: 'Awa', email: 'awa@example.com'));
    }

    public function test_requires_an_email_or_a_phone(): void
    {
        $this->programRepository->shouldReceive('findFirstWhere')->andReturn($this->program());
        $this->expectException(LoyaltyCardException::class);

        $this->handler->handle(new EnrollLoyaltyCardDTO(organizer_id: 24, first_name: 'Awa'));
    }

    public function test_creates_a_card_with_a_normalized_phone(): void
    {
        $this->programRepository->shouldReceive('findFirstWhere')->andReturn($this->program());
        $this->cardRepository->shouldReceive('findFirstWhere')
            ->with(['loyalty_program_id' => 3, 'phone' => '+262639780773'])->andReturnNull();
        $this->cardRepository->shouldReceive('create')->once()->with(m::on(fn (array $a) => $a['phone'] === '+262639780773'
            && $a['email'] === null
            && $a['first_name'] === 'Awa'
            && $a['loyalty_program_id'] === 3
            && strlen($a['public_id']) === 32))->andReturn(new LoyaltyCardDomainObject);
        $this->mailer->shouldNotReceive('to');

        $this->handler->handle(new EnrollLoyaltyCardDTO(organizer_id: 24, first_name: ' Awa ', phone: '06 39 78 07 73'));
    }

    public function test_returns_the_existing_card_for_a_known_email_and_resends_it(): void
    {
        $existing = (new LoyaltyCardDomainObject)->setId(9)->setEmail('awa@example.com')->setPhone('+262639780773');
        $this->programRepository->shouldReceive('findFirstWhere')->andReturn($this->program());
        $this->cardRepository->shouldReceive('findFirstWhere')
            ->with(['loyalty_program_id' => 3, 'email' => 'awa@example.com'])->andReturn($existing);
        $this->cardRepository->shouldNotReceive('create');
        $this->mailer->shouldReceive('to')->once()->with('awa@example.com')->andReturnSelf();
        $this->mailer->shouldReceive('locale')->andReturnSelf();
        $this->mailer->shouldReceive('queue')->once();

        $card = $this->handler->handle(new EnrollLoyaltyCardDTO(organizer_id: 24, first_name: 'Awa', email: 'AWA@example.com'));

        $this->assertSame(9, $card->getId());
    }

    public function test_sends_the_qr_code_by_email_for_a_new_card(): void
    {
        $this->programRepository->shouldReceive('findFirstWhere')->andReturn($this->program());
        $this->cardRepository->shouldReceive('findFirstWhere')->andReturnNull();
        $this->cardRepository->shouldReceive('create')->once()
            ->andReturn((new LoyaltyCardDomainObject)->setId(11)->setEmail('awa@example.com')->setPublicId(str_repeat('a', 32)));
        $this->mailer->shouldReceive('to')->once()->with('awa@example.com')->andReturnSelf();
        $this->mailer->shouldReceive('locale')->once()->with('fr')->andReturnSelf();
        $this->mailer->shouldReceive('queue')->once()->with(m::type(LoyaltyCardMail::class));

        $this->handler->handle(new EnrollLoyaltyCardDTO(organizer_id: 24, first_name: 'Awa', email: 'awa@example.com'));
    }

    private function program(): LoyaltyProgramDomainObject
    {
        return (new LoyaltyProgramDomainObject)->setId(3)->setOrganizerId(24);
    }
}
