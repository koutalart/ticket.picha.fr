<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Domain\EventAssistant;

use HiEvents\Exceptions\EventAssistantFailedException;
use HiEvents\Services\Domain\EventAssistant\EventAssistantService;
use HiEvents\Services\Infrastructure\AI\ClaudeStructuredOutputClient;
use Illuminate\Http\UploadedFile;
use Imagick;
use Mockery;
use Tests\TestCase;

class EventAssistantServiceTest extends TestCase
{
    private function poster(int $width = 3000, int $height = 4000): UploadedFile
    {
        $image = new Imagick;
        $image->newImage($width, $height, 'white');
        $image->setImageFormat('png');
        $path = tempnam(sys_get_temp_dir(), 'poster').'.png';
        file_put_contents($path, $image->getImageBlob());

        return new UploadedFile($path, 'affiche.png', 'image/png', null, true);
    }

    private function service(array $answer, ?array &$sent = null): EventAssistantService
    {
        $claude = Mockery::mock(ClaudeStructuredOutputClient::class);
        $claude->shouldReceive('ask')->once()->andReturnUsing(function (string $system, array $content, array $schema, array $tools = []) use ($answer, &$sent) {
            $sent = ['system' => $system, 'content' => $content, 'schema' => $schema, 'tools' => $tools];

            return $answer;
        });

        return new EventAssistantService($claude);
    }

    public function test_poster_answer_is_cleaned_before_reaching_the_form(): void
    {
        $draft = $this->service([
            'title' => '  <b>Journée portes ouvertes</b> ',
            'start_date' => '2026-10-18T10:00',
            'end_date' => '2026-10-18T16:00',
            'venue' => 'Mayotte la 1ère, Pamandzi',
            'description' => 'Venez découvrir les coulisses.',
            'price' => 0,
            'capacity' => 500,
            'category' => 'OPEN_HOUSE',
            'facts' => 'Organisé par Mayotte la 1ère pour ses 40 ans',
        ], $sent)->readPoster($this->poster(), 'Indian/Mayotte');

        self::assertSame('Journée portes ouvertes', $draft->title);
        self::assertSame('2026-10-18T10:00', $draft->start_date);
        self::assertSame('2026-10-18T16:00', $draft->end_date);
        self::assertSame(0.0, $draft->price);
        self::assertSame(500, $draft->quantity);
        self::assertSame('OPEN_HOUSE', $draft->category);
        self::assertSame('Organisé par Mayotte la 1ère pour ses 40 ans', $draft->facts);

        $image = new Imagick;
        $image->readImageBlob(base64_decode($sent['content'][0]['source']['data']));
        self::assertSame('image/jpeg', $sent['content'][0]['source']['mediaType']);
        self::assertLessThanOrEqual(1568, max($image->getImageWidth(), $image->getImageHeight()), 'the poster is downsized before being sent');
        self::assertStringContainsString('never guess', $sent['system']);
        self::assertStringContainsString('Never write a date', $sent['system']);
    }

    public function test_invalid_values_are_dropped_instead_of_guessed(): void
    {
        $draft = $this->service([
            'title' => null,
            'start_date' => 'samedi 10 octobre',
            'end_date' => '2026-10-10T09:00',
            'venue' => '',
            'description' => null,
            'price' => -5,
            'capacity' => 0,
            'category' => 'NOT_A_CATEGORY',
            'facts' => null,
        ])->readPoster($this->poster(800, 600), 'Indian/Mayotte');

        self::assertNull($draft->title);
        self::assertNull($draft->start_date);
        self::assertNull($draft->end_date, 'no end date without a valid start date');
        self::assertNull($draft->venue);
        self::assertNull($draft->price);
        self::assertNull($draft->quantity);
        self::assertNull($draft->category);
    }

    public function test_end_date_before_start_is_dropped(): void
    {
        $draft = $this->service([
            'title' => 'Concert', 'start_date' => '2026-10-11T18:00', 'end_date' => '2026-10-11T17:00',
            'venue' => null, 'description' => null, 'price' => 45, 'capacity' => null, 'category' => 'MUSIC', 'facts' => null,
        ])->readPoster($this->poster(800, 600), 'Indian/Mayotte');

        self::assertSame('2026-10-11T18:00', $draft->start_date);
        self::assertNull($draft->end_date);
        self::assertSame(45.0, $draft->price);
    }

    public function test_improved_description_must_not_be_empty(): void
    {
        $this->expectException(EventAssistantFailedException::class);

        $this->service(['description' => '   '])->improveDescription('Une soirée au 5/5 avec des DJ.', 'Triangle', null);
    }

    public function test_description_is_researched_on_the_web_from_the_poster_details(): void
    {
        $text = $this->service(['description' => "Une soirée au 5/5.\n\nDJ et live."], $sent)
            ->researchDescription('Triangle des Bermudes', 'Le 5/5, Mamoudzou', 'NIGHTLIFE', 'DJ Kaz, live band', null);

        self::assertSame("Une soirée au 5/5.\n\nDJ et live.", $text);
        self::assertSame('web_search_20260209', $sent['tools'][0]['type']);
        self::assertSame(3, $sent['tools'][0]['maxUses']);
        self::assertStringContainsString('DJ Kaz, live band', $sent['content'][0]['text']);
        self::assertStringContainsString('Never write a date', $sent['system']);
    }

    public function test_tour_poster_gives_one_occurrence_per_date_and_every_price(): void
    {
        $draft = $this->service([
            'title' => 'Happy Birthday Wawa',
            'start_date' => '2026-12-11T20:00',
            'end_date' => null,
            'venue' => '5/5, Mamoudzou, Ocean Bambo, Bandrélé',
            'description' => 'Wawa fête son anniversaire — trois soirs, trois villes.',
            'price' => null,
            'capacity' => null,
            'category' => 'CONCERT',
            'facts' => 'Wawa, Terrell, Harena',
            'occurrences' => [
                ['start_date' => '2026-12-13T20:00', 'end_date' => null, 'venue' => 'La Marine, Acoua', 'tickets' => [['title' => 'Prévente', 'price' => 20], ['title' => 'Sur place', 'price' => 25]]],
                ['start_date' => '2026-12-11T20:00', 'end_date' => '2026-12-11T19:00', 'venue' => '5/5, Mamoudzou', 'tickets' => [['title' => 'Prévente', 'price' => 25], ['title' => 'Sur place', 'price' => 30]]],
                ['start_date' => '2026-12-12T20:00', 'end_date' => null, 'venue' => 'Ocean Bambo, Bandrélé', 'tickets' => [['title' => 'Prévente', 'price' => 25], ['title' => 'Sur place', 'price' => 30], ['title' => 'VIP', 'price' => 300]]],
                ['start_date' => 'samedi', 'end_date' => null, 'venue' => 'Nulle part', 'tickets' => []],
            ],
            'tickets' => [
                ['title' => 'Prévente', 'price' => 25],
                ['title' => 'Sur place', 'price' => 30],
                ['title' => 'VIP', 'price' => -1],
            ],
        ], $sent)->readPoster($this->poster(800, 600), 'Indian/Mayotte');

        self::assertSame(['2026-12-11T20:00', '2026-12-12T20:00', '2026-12-13T20:00'], array_column($draft->occurrences, 'start_date'));
        self::assertSame(['5/5, Mamoudzou', 'Ocean Bambo, Bandrélé', 'La Marine, Acoua'], array_column($draft->occurrences, 'venue'));
        self::assertNull($draft->occurrences[0]['end_date'], 'an end before the start is dropped');
        self::assertSame('5/5, Mamoudzou', $draft->venue, 'venues are never merged');
        self::assertSame('2026-12-11T20:00', $draft->start_date);
        self::assertSame([['title' => 'Prévente', 'price' => 25.0], ['title' => 'Sur place', 'price' => 30.0]], $draft->tickets);
        self::assertSame(25.0, $draft->price);
        self::assertSame(['Prévente', 'Sur place', 'VIP'], array_column($draft->occurrences[1]['tickets'], 'title'));
        self::assertSame([20.0, 25.0], array_column($draft->occurrences[2]['tickets'], 'price'));
        self::assertSame('Wawa fête son anniversaire, trois soirs, trois villes.', $draft->description);
        self::assertStringContainsString('Never use dashes', $sent['system']);
        self::assertContains('occurrences', $sent['schema']['required']);
    }

    public function test_a_single_price_becomes_a_ticket(): void
    {
        $draft = $this->service([
            'title' => 'Soirée', 'start_date' => '2026-12-20T21:00', 'end_date' => null, 'venue' => null,
            'description' => null, 'price' => 0, 'capacity' => null, 'category' => null, 'facts' => null,
            'occurrences' => [], 'tickets' => [],
        ])->readPoster($this->poster(800, 600), 'Indian/Mayotte');

        self::assertSame([['title' => 'Entrée gratuite', 'price' => 0.0]], $draft->tickets);
        self::assertSame([], $draft->occurrences);
    }

    public function test_improved_description_loses_its_dashes(): void
    {
        $text = $this->service(['description' => "- Une soirée au 5/5 – avec DJ Kaz · à Mamoudzou.\n— Venez nombreux."], $sent)
            ->improveDescription('Une soirée au 5/5 avec des DJ.', 'Triangle', null);

        self::assertSame("Une soirée au 5/5, avec DJ Kaz, à Mamoudzou.\nVenez nombreux.", $text);
        self::assertStringContainsString('Never use dashes', $sent['system']);
    }
}
