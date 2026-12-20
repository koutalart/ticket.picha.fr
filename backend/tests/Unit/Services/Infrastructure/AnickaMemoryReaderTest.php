<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Infrastructure;

use HiEvents\Services\Infrastructure\AnickaMemory\AnickaMemoryReader;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AnickaMemoryReaderTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().'/anicka-memoire-'.uniqid();
        File::makeDirectory($this->root.'/clients/innocent-event', 0755, true);
        File::put($this->root.'/clients/index.json', json_encode([
            'innocent-event' => ['nom' => 'Innocent Event', 'organisateurs' => [4]],
            '../secret' => ['nom' => 'Piège', 'organisateurs' => [5]],
        ]));
        File::put($this->root.'/clients/innocent-event/public.md', "Finale le 12/12, portes à 12h.\n");
        File::put($this->root.'/clients/innocent-event/faits.md', 'Facture 0033 : 450 €');
        File::makeDirectory($this->root.'/anicka', 0755, true);
        File::put($this->root.'/anicka/personnalite.md', "Je suis Anicka, brève et chaleureuse.\nJo : jo@example.com, +262 639 00 00 00.\nJe ne dis jamais « l'équipe ».\n");
        File::put($this->root.'/anicka/ecriture.md', "Pas de tirets.\n");
        File::makeDirectory($this->root.'/picha', 0755, true);
        File::put($this->root.'/picha/public.md', "Billetterie gratuite pour l'organisateur.\nContact : jo@example.com\n");
        config(['services.anicka_memory.path' => $this->root]);
    }

    public function test_the_voice_is_read_without_private_lines(): void
    {
        $voice = $this->app->make(AnickaMemoryReader::class)->voice();

        $this->assertStringContainsString('Je suis Anicka, brève et chaleureuse.', $voice);
        $this->assertStringContainsString("Je ne dis jamais « l'équipe ».", $voice);
        $this->assertStringContainsString('Pas de tirets.', $voice);
        $this->assertStringNotContainsString('example.com', $voice);
        $this->assertStringNotContainsString('639', $voice);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_only_the_public_notes_of_the_organizer_are_read(): void
    {
        $reader = $this->app->make(AnickaMemoryReader::class);

        $this->assertSame('Finale le 12/12, portes à 12h.', $reader->publicNotesForOrganizer(4));
        $this->assertNull($reader->publicNotesForOrganizer(5));
        $this->assertNull($reader->publicNotesForOrganizer(99));
    }

    public function test_the_picha_offer_is_read_without_private_lines(): void
    {
        $picha = $this->app->make(AnickaMemoryReader::class)->pichaPublic();

        $this->assertSame("Billetterie gratuite pour l'organisateur.", $picha);
    }

    public function test_nothing_without_the_memory(): void
    {
        config(['services.anicka_memory.path' => $this->root.'/absent']);

        $this->assertNull($this->app->make(AnickaMemoryReader::class)->publicNotesForOrganizer(4));
        $this->assertNull($this->app->make(AnickaMemoryReader::class)->voice());
    }
}
