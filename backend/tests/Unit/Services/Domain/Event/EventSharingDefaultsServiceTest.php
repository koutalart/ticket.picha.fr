<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Domain\Event;

use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\Services\Domain\Event\Sharing\EventSharingDefaultsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Imagick;
use ImagickPixel;
use Tests\Support\BoxOfficeTestFixtures;
use Tests\TestCase;

class EventSharingDefaultsServiceTest extends TestCase
{
    use BoxOfficeTestFixtures;
    use DatabaseTransactions;

    public function test_seo_is_filled_only_when_the_organizer_left_it_empty(): void
    {
        [$event] = $this->createEventWithProduct(price: 20.00);
        DB::table('events')->where('id', $event->id)->update([
            'title' => 'Finale basket',
            'start_date' => '2026-12-12 10:00:00',
            'timezone' => 'Indian/Mayotte',
            'currency' => 'EUR',
            'location_details' => json_encode(['venue_name' => 'Gymnase Mamina Cicile', 'city' => 'Labattoir']),
        ]);
        $service = $this->app->make(EventSharingDefaultsService::class);

        $this->assertTrue($service->prepareSeo($event->id));
        $settings = DB::table('event_settings')->where('event_id', $event->id)->first();
        $this->assertSame('Finale basket à Labattoir | Billets', $settings->seo_title);
        $this->assertStringContainsString('samedi 12 décembre 2026 à 13h00, Gymnase Mamina Cicile, Labattoir. Billets dès 20 €', $settings->seo_description);
        $this->assertStringContainsString('Test Organizer', $settings->seo_keywords);
        $this->assertNotNull($settings->seo_updated_at);

        DB::table('event_settings')->where('event_id', $event->id)->update(['seo_title' => 'Mon titre', 'seo_description' => null]);
        $this->assertFalse($service->prepareSeo($event->id));
        $this->assertSame('Mon titre', DB::table('event_settings')->where('event_id', $event->id)->value('seo_title'));
    }

    public function test_share_image_is_1200_by_630_with_the_cover_centred(): void
    {
        $poster = new Imagick;
        $poster->newImage(800, 1200, new ImagickPixel('#ff0000'));
        $poster->setImageFormat('png');

        $share = new Imagick;
        $share->readImageBlob(EventSharingDefaultsService::composeShareImage($poster->getImageBlob()));

        $this->assertSame([1200, 630], [$share->getImageWidth(), $share->getImageHeight()]);
        $this->assertSame('JPEG', $share->getImageFormat());
        $centre = $share->getImagePixelColor(600, 315)->getColor();
        $this->assertGreaterThan(200, $centre['r']);
        $edge = $share->getImagePixelColor(10, 315)->getColor();
        $this->assertLessThan(170, $edge['r']);
    }

    public function test_seo_texts(): void
    {
        $this->assertSame('Finale basket à Labattoir | Billets', EventSharingDefaultsService::seoTitle('Finale basket', 'Labattoir'));
        $this->assertSame(
            'Finale Zone Océan Indien Coupe',
            EventSharingDefaultsService::shortTitle('Finale Zone Océan Indien Coupe de France de basket 2026'),
        );

        $event = (new EventDomainObject)
            ->setTitle('Finale basket')
            ->setStartDate('2026-12-12 10:00:00')
            ->setTimezone('Indian/Mayotte')
            ->setCurrency('EUR');
        $this->assertSame(
            'Finale basket samedi 12 décembre 2026 à 13h00, Gymnase Mamina Cicile, Labattoir. Billets dès 15,49 € en ligne.',
            EventSharingDefaultsService::seoDescription($event, ['name' => 'Gymnase Mamina Cicile', 'city' => 'Labattoir'], 15.49),
        );
        $this->assertSame('Finale basket, Labattoir, Innocent Event, billets', EventSharingDefaultsService::keywords(['Finale basket', 'Labattoir', null, 'Innocent Event', 'billets', 'Billets']));
        $this->assertSame('20 €', EventSharingDefaultsService::money(20.0, 'EUR'));
    }
}
