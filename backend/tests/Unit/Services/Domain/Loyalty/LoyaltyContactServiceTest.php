<?php

namespace Tests\Unit\Services\Domain\Loyalty;

use HiEvents\DomainObjects\ContactDomainObject;
use HiEvents\DomainObjects\ContactTagAssignmentDomainObject;
use HiEvents\DomainObjects\ContactTagDomainObject;
use HiEvents\DomainObjects\LoyaltyCardDomainObject;
use HiEvents\Repository\Interfaces\ContactRepositoryInterface;
use HiEvents\Repository\Interfaces\ContactTagAssignmentRepositoryInterface;
use HiEvents\Repository\Interfaces\ContactTagRepositoryInterface;
use HiEvents\Repository\Interfaces\LoyaltyCardRepositoryInterface;
use HiEvents\Services\Domain\Loyalty\LoyaltyContactService;
use Mockery as m;
use Tests\TestCase;

class LoyaltyContactServiceTest extends TestCase
{
    private ContactRepositoryInterface $contactRepository;

    private ContactTagRepositoryInterface $tagRepository;

    private ContactTagAssignmentRepositoryInterface $assignmentRepository;

    private LoyaltyCardRepositoryInterface $cardRepository;

    private LoyaltyContactService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->contactRepository = m::mock(ContactRepositoryInterface::class);
        $this->tagRepository = m::mock(ContactTagRepositoryInterface::class);
        $this->assignmentRepository = m::mock(ContactTagAssignmentRepositoryInterface::class);
        $this->cardRepository = m::mock(LoyaltyCardRepositoryInterface::class);

        $this->tagRepository->shouldReceive('findFirstWhere')
            ->with(['organizer_id' => 24, 'name' => 'Fidélité'])
            ->andReturn((new ContactTagDomainObject)->setId(7));

        $this->service = new LoyaltyContactService($this->contactRepository, $this->tagRepository, $this->assignmentRepository, $this->cardRepository);
    }

    public function test_creates_a_tagged_contact_without_consent_for_a_new_customer(): void
    {
        $this->contactRepository->shouldReceive('findFirstWhere')->andReturnNull();
        $this->contactRepository->shouldReceive('create')->once()->with(m::on(fn (array $a) => $a['organizer_id'] === 24
            && $a['phone'] === '+262639780773'
            && $a['email'] === null
            && $a['first_name'] === 'Awa'
            && $a['source'] === 'LOYALTY_CARD'
            && ! array_key_exists('sms_consent_at', $a)))
            ->andReturn((new ContactDomainObject)->setId(40)->setOrganizerId(24));
        $this->assignmentRepository->shouldReceive('findFirstWhere')->andReturnNull();
        $this->assignmentRepository->shouldReceive('create')->once()->with(['contact_id' => 40, 'contact_tag_id' => 7]);
        $this->cardRepository->shouldReceive('updateFromArray')->once()->with(5, ['contact_id' => 40])
            ->andReturn($this->card()->setContactId(40));

        $card = $this->service->link($this->card());

        $this->assertSame(40, $card->getContactId());
    }

    public function test_reuses_the_contact_of_a_known_buyer_and_fills_the_phone(): void
    {
        $buyer = (new ContactDomainObject)->setId(12)->setOrganizerId(24)->setEmail('awa@example.com')->setFirstName('Awa');

        $this->contactRepository->shouldReceive('findFirstWhere')
            ->with(m::on(fn (array $w) => ($w['email'] ?? null) === 'awa@example.com'))->andReturn($buyer);
        $this->contactRepository->shouldNotReceive('create');
        $this->contactRepository->shouldReceive('updateFromArray')->once()->with(12, ['phone' => '+262639780773'])
            ->andReturnUsing(fn () => (clone $buyer)->setPhone('+262639780773'));
        $this->assignmentRepository->shouldReceive('findFirstWhere')->andReturn(new ContactTagAssignmentDomainObject);
        $this->assignmentRepository->shouldNotReceive('create');
        $this->cardRepository->shouldReceive('updateFromArray')->once()->with(5, ['contact_id' => 12])
            ->andReturn($this->card()->setContactId(12));

        $this->service->link($this->card()->setEmail('Awa@Example.com'));
    }

    public function test_records_sms_consent_when_the_customer_ticked_the_box(): void
    {
        $contact = (new ContactDomainObject)->setId(40)->setOrganizerId(24)->setPhone('+262639780773')->setFirstName('Awa');

        $this->contactRepository->shouldReceive('findFirstWhere')
            ->with(m::on(fn (array $w) => ($w['phone'] ?? null) === '+262639780773'))->andReturn($contact);
        $this->contactRepository->shouldReceive('updateFromArray')->once()->with(40, m::on(fn (array $a) => $a['sms_consent_source'] === 'LOYALTY_CARD'
            && $a['sms_consent_at'] !== null
            && $a['sms_unsubscribed_at'] === null))
            ->andReturnUsing(fn () => (clone $contact)->setSmsConsentAt('2026-11-29 10:00:00'));
        $this->assignmentRepository->shouldReceive('findFirstWhere')->andReturn(new ContactTagAssignmentDomainObject);
        $this->cardRepository->shouldReceive('updateFromArray')->once()->with(5, ['contact_id' => 40])
            ->andReturn($this->card()->setContactId(40));

        $this->service->link($this->card(), true);
    }

    public function test_keeps_an_existing_sms_consent_untouched(): void
    {
        $contact = (new ContactDomainObject)->setId(40)->setOrganizerId(24)->setPhone('+262639780773')->setFirstName('Awa')
            ->setSmsConsentAt('2026-10-01 08:00:00')->setSmsConsentSource('CHECKOUT');

        $this->contactRepository->shouldReceive('findFirstWhere')
            ->with(m::on(fn (array $w) => ($w['phone'] ?? null) === '+262639780773'))->andReturn($contact);
        $this->contactRepository->shouldNotReceive('updateFromArray');
        $this->assignmentRepository->shouldReceive('findFirstWhere')->andReturn(new ContactTagAssignmentDomainObject);
        $this->cardRepository->shouldReceive('updateFromArray')->once()->andReturn($this->card()->setContactId(40));

        $this->service->link($this->card(), true);
    }

    private function card(): LoyaltyCardDomainObject
    {
        return (new LoyaltyCardDomainObject)
            ->setId(5)
            ->setOrganizerId(24)
            ->setFirstName('Awa')
            ->setPhone('+262639780773');
    }
}
