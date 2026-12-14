<?php

namespace Tests\Unit\Services\Domain\Event\CampaignReport;

use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\QrLinkDomainObject;
use HiEvents\DomainObjects\SmsCampaignDomainObject;
use HiEvents\Exceptions\EventCampaignReportException;
use HiEvents\Repository\Interfaces\EventDailyReportRepositoryInterface;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\QrLinkRepositoryInterface;
use HiEvents\Repository\Interfaces\SmsCampaignRepositoryInterface;
use HiEvents\Services\Domain\Event\CampaignReport\EventCampaignReportService;
use HiEvents\Services\Domain\Event\DailyReport\DTO\EventActivityStatsDTO;
use HiEvents\Services\Domain\Event\DailyReport\DTO\EventRegistrationStatsDTO;
use HiEvents\Services\Domain\Sms\DTO\SmsCampaignStatsDTO;
use HiEvents\Services\Domain\Sms\Team\OrganizerTeamContactService;
use HiEvents\Services\Domain\Sms\Team\PlatformSupervisorService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class EventCampaignReportServiceTest extends TestCase
{
    private const EVENT_ID = 50;

    private const ORGANIZER_ID = 18;

    private MockInterface $events;

    private MockInterface $smsCampaigns;

    private MockInterface $qrLinks;

    private MockInterface $reports;

    private EventCampaignReportService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->events = Mockery::mock(EventRepositoryInterface::class);
        $this->smsCampaigns = Mockery::mock(SmsCampaignRepositoryInterface::class);
        $this->qrLinks = Mockery::mock(QrLinkRepositoryInterface::class);
        $this->reports = Mockery::mock(EventDailyReportRepositoryInterface::class);

        $teamContacts = Mockery::mock(OrganizerTeamContactService::class);
        $teamContacts->shouldReceive('list')->andReturn(new Collection);
        $supervisors = Mockery::mock(PlatformSupervisorService::class);
        $supervisors->shouldReceive('phones')->andReturn(['+262639780773']);

        $this->service = new EventCampaignReportService(
            $this->events,
            $this->smsCampaigns,
            $this->qrLinks,
            $this->reports,
            $teamContacts,
            $supervisors,
        );
    }

    public function test_report_adds_up_sms_e_mails_registrations_and_questions(): void
    {
        $this->givenEvent();
        $this->smsCampaigns->shouldReceive('findWhere')->andReturn(new Collection([
            (new SmsCampaignDomainObject)->setId(1),
            (new SmsCampaignDomainObject)->setId(2),
        ]));
        $this->smsCampaigns->shouldReceive('getStatsByCampaignIds')->with([1, 2])->andReturn([
            1 => new SmsCampaignStatsDTO(recipients: 300, sent: 20, delivered: 270, failed: 10, clickers: 120, orders: 80),
            2 => new SmsCampaignStatsDTO(recipients: 100, sent: 0, delivered: 95, failed: 5, clickers: 30, orders: 15),
        ]);
        $this->qrLinks->shouldReceive('findWhereIn')->with('qr_campaign_id', [7])->andReturn(new Collection([
            $this->link(11, 1),
            $this->link(12, 0),
            $this->link(13, 3),
        ]));
        $this->qrLinks->shouldReceive('getOrderTotalsByQrLinkIds')->with([11, 12, 13], Mockery::any())->andReturn([
            11 => ['orders_count' => 1, 'revenue_gross' => 0.0],
            13 => ['orders_count' => 1, 'revenue_gross' => 0.0],
        ]);
        $this->reports->shouldReceive('findRegistrationStats')->andReturn(new EventRegistrationStatsDTO(140, 0, 0.0, 0));
        $this->reports->shouldReceive('findActivity')
            ->with(self::EVENT_ID, self::ORGANIZER_ID, '2027-01-04 21:00:00', '2027-01-31 20:59:59', ['+262639780773'])
            ->andReturn(new EventActivityStatsDTO(confirmationsSent: 138, exchanges: ['Où ?', 'C\'est gratuit ?'], pendingRefunds: 0));

        $report = $this->service->build(
            self::EVENT_ID,
            Carbon::parse('2027-01-05 00:00', 'Indian/Mayotte'),
            Carbon::parse('2027-01-31 23:59:59', 'Indian/Mayotte'),
            [7],
        );

        $this->assertSame(385, $report->smsSent);
        $this->assertSame(365, $report->smsDelivered);
        $this->assertSame(150, $report->smsClickers);
        $this->assertSame(95, $report->smsRegistrations);
        $this->assertSame(3, $report->emailsSent);
        $this->assertSame(2, $report->emailOpeners);
        $this->assertSame(2, $report->emailRegistrations);
        $this->assertSame(140, $report->registrations);
        $this->assertSame(2, $report->questionsReceived);
        $this->assertSame(
            implode("\n", [
                'Forum formation, bilan de campagne du 05/01 au 31/01',
                'SMS envoyés : 385 (365 remis, 15 en échec)',
                'Liens ouverts depuis un SMS : 150 personnes',
                'E-mails envoyés : 3',
                'Liens ouverts depuis un e-mail : 2 personnes',
                'Inscrits : 140',
                'Dont 95 après un SMS, 2 après un e-mail',
                "Questions traitées par l'assistante : 2",
                "Confirmations d'inscription envoyées par SMS : 138",
                'Anicka',
            ]),
            $report->text,
        );
    }

    public function test_report_without_campaign_or_assistant_keeps_only_registrations(): void
    {
        $this->givenEvent();
        $this->smsCampaigns->shouldReceive('findWhere')->andReturn(new Collection);
        $this->smsCampaigns->shouldReceive('getStatsByCampaignIds')->with([])->andReturn([]);
        $this->qrLinks->shouldNotReceive('findWhereIn');
        $this->reports->shouldReceive('findRegistrationStats')->andReturn(new EventRegistrationStatsDTO(12, 0, 0.0, 0));
        $this->reports->shouldReceive('findActivity')->andReturn(new EventActivityStatsDTO(0, [], 0));

        $report = $this->service->build(self::EVENT_ID, Carbon::parse('2027-01-05'), Carbon::parse('2027-01-10'));

        $this->assertSame("Forum formation, bilan de campagne du 05/01 au 10/01\nInscrits : 12\nAnicka", $report->text);
    }

    public function test_links_of_another_organizer_are_refused(): void
    {
        $this->givenEvent();
        $this->smsCampaigns->shouldReceive('findWhere')->andReturn(new Collection);
        $this->smsCampaigns->shouldReceive('getStatsByCampaignIds')->andReturn([]);
        $this->qrLinks->shouldReceive('findWhereIn')->andReturn(new Collection([$this->link(11, 1, organizerId: 4)]));

        $this->expectException(EventCampaignReportException::class);

        $this->service->build(self::EVENT_ID, Carbon::parse('2027-01-05'), Carbon::parse('2027-01-10'), [7]);
    }

    public function test_unknown_event_and_reversed_period_are_refused(): void
    {
        $this->events->shouldReceive('findFirstWhere')->andReturnNull();

        try {
            $this->service->build(self::EVENT_ID, Carbon::parse('2027-01-10'), Carbon::parse('2027-01-05'));
            $this->fail('A reversed period must be refused');
        } catch (EventCampaignReportException) {
        }

        $this->expectException(EventCampaignReportException::class);
        $this->service->build(self::EVENT_ID, Carbon::parse('2027-01-05'), Carbon::parse('2027-01-10'));
    }

    private function givenEvent(): void
    {
        $this->events->shouldReceive('findFirstWhere')->andReturn(
            (new EventDomainObject)->setId(self::EVENT_ID)->setTitle(' Forum formation ')->setOrganizerId(self::ORGANIZER_ID)
        );
    }

    private function link(int $id, int $uniqueScans, int $organizerId = self::ORGANIZER_ID): QrLinkDomainObject
    {
        return (new QrLinkDomainObject)->setId($id)->setOrganizerId($organizerId)->setUniqueScansCount($uniqueScans);
    }
}
