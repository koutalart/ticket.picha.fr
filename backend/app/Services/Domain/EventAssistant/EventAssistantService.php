<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\EventAssistant;

use Carbon\Carbon;
use Carbon\Exceptions\InvalidFormatException;
use HiEvents\DomainObjects\Enums\EventCategory;
use HiEvents\Exceptions\EventAssistantFailedException;
use HiEvents\Exceptions\EventAssistantUnavailableException;
use HiEvents\Services\Domain\EventAssistant\DTO\EventDraftDTO;
use HiEvents\Services\Infrastructure\AI\ClaudeStructuredOutputClient;
use Illuminate\Http\UploadedFile;
use Imagick;
use ImagickException;

class EventAssistantService
{
    private const POSTER_MAX_EDGE = 1568;

    private const DATE_FORMAT = 'Y-m-d\TH:i';

    private const NULLABLE_STRING = ['type' => ['string', 'null']];

    private const MAX_WEB_SEARCHES = 3;

    private const NO_DATES_IN_TEXT = 'Never write a date, a day of the week, an hour or a price in the description: they are shown elsewhere on the page and a wrong one would mislead buyers.';

    private const CALL_TO_ACTION = 'The text must sell tickets: open with what makes this event unmissable, make the reader picture themselves there, and always end with a short, direct call to book on this page, such as "Prenez vos places dès maintenant" or "Réservez vite la vôtre". For a free event, invite them to book their free place. Never invent a sold out risk, a limited stock or a deadline that the details do not give.';

    private const HUMAN_TONE = 'Write like a person from Mayotte would, warm and simple. Never use dashes (no "-", "–" or "—" as punctuation), bullet points, the "·" sign, emojis or markdown.';

    private const MAX_OCCURRENCES = 10;

    private const MAX_TICKETS = 6;

    private const TICKETS_SCHEMA = [
        'type' => 'array',
        'items' => [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string'],
                'price' => ['type' => 'number'],
            ],
            'required' => ['title', 'price'],
            'additionalProperties' => false,
        ],
    ];

    public function __construct(
        private readonly ClaudeStructuredOutputClient $claude,
    ) {}

    public function isAvailable(): bool
    {
        return $this->claude->isConfigured();
    }

    /**
     * @throws EventAssistantUnavailableException
     * @throws EventAssistantFailedException
     */
    public function readPoster(UploadedFile $poster, string $timezone): EventDraftDTO
    {
        $today = Carbon::now($timezone);

        $answer = $this->claude->ask(
            system: implode("\n", [
                'You read event posters for a French ticketing platform and fill in the event creation form.',
                'Only report what is written on the poster. Leave a field null when the poster does not say it; never guess.',
                sprintf('Today is %s (%s, timezone %s). When the poster gives no year, use the next occurrence of that date.', $today->format('Y-m-d'), $today->locale('fr')->isoFormat('dddd'), $timezone),
                'Dates are local times in the format YYYY-MM-DDTHH:MM. If the poster shows a start hour, use it; otherwise use 00:00 only if a date is given.',
                'If the weekday written on the poster does not match the date, trust the date and do not repeat the weekday anywhere.',
                'price is the cheapest regular entry price in euros as a number, 0 when the poster says free entry, null when it says nothing.',
                'tickets lists every price written on the poster, each with a short French label as written (for example "Prévente", "Sur place", "VIP") and its price in euros. One entry with price 0 and the label "Entrée gratuite" when entry is free, an empty list when the poster shows no price. When the prices differ from one date to another, list the prices of the first date.',
                'occurrences lists every date of the event when the poster announces several dates (a tour, several nights in different places): one entry per date, with its own start date, its own venue (place and town as written, for example "Ocean Bambo, Bandrélé") and its own tickets (the prices written for that date, same format as tickets). Never merge several venues into one. For a single date, one entry. start_date and venue are the first occurrence.',
                'capacity is the number of places only when the poster states it, otherwise null.',
                'category is the type of event that fits best, among the allowed values.',
                'facts: every other useful detail written on the poster (artists, DJs, programme, organisers, partners), in a few words, or null.',
                'description: two or three short sentences in French presenting the event, based only on the poster. '.self::NO_DATES_IN_TEXT.' '.self::CALL_TO_ACTION.' '.self::HUMAN_TONE,
            ]),
            content: [
                [
                    'type' => 'image',
                    'source' => ['type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => base64_encode($this->posterJpeg($poster))],
                ],
                ['type' => 'text', 'text' => 'Fill in the form from this poster.'],
            ],
            schema: [
                'type' => 'object',
                'properties' => [
                    'title' => self::NULLABLE_STRING,
                    'start_date' => self::NULLABLE_STRING,
                    'end_date' => self::NULLABLE_STRING,
                    'venue' => self::NULLABLE_STRING,
                    'description' => self::NULLABLE_STRING,
                    'price' => ['type' => ['number', 'null']],
                    'capacity' => ['type' => ['integer', 'null']],
                    'category' => ['anyOf' => [['type' => 'string', 'enum' => array_values(EventCategory::valuesArray())], ['type' => 'null']]],
                    'facts' => self::NULLABLE_STRING,
                    'occurrences' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'start_date' => ['type' => 'string'],
                                'end_date' => self::NULLABLE_STRING,
                                'venue' => self::NULLABLE_STRING,
                                'tickets' => self::TICKETS_SCHEMA,
                            ],
                            'required' => ['start_date', 'end_date', 'venue', 'tickets'],
                            'additionalProperties' => false,
                        ],
                    ],
                    'tickets' => self::TICKETS_SCHEMA,
                ],
                'required' => ['title', 'start_date', 'end_date', 'venue', 'description', 'price', 'capacity', 'category', 'facts', 'occurrences', 'tickets'],
                'additionalProperties' => false,
            ],
        );

        $start = $this->localDate($answer['start_date'] ?? null);
        $end = $this->localDate($answer['end_date'] ?? null);
        if ($start === null || ($end !== null && $end <= $start)) {
            $end = null;
        }
        $price = is_numeric($answer['price'] ?? null) && (float) $answer['price'] >= 0 ? round((float) $answer['price'], 2) : null;
        $capacity = is_int($answer['capacity'] ?? null) && $answer['capacity'] > 0 ? $answer['capacity'] : null;
        $category = in_array($answer['category'] ?? null, EventCategory::valuesArray(), true) ? $answer['category'] : null;
        $occurrences = $this->occurrences($answer['occurrences'] ?? null);
        $tickets = $this->tickets($answer['tickets'] ?? null);

        if ($occurrences !== []) {
            $start = $this->localDate($occurrences[0]['start_date']);
            $end = $this->localDate($occurrences[0]['end_date']);
        }
        if ($tickets === [] && $occurrences !== []) {
            $tickets = $occurrences[0]['tickets'];
        }
        if ($price === null && $tickets !== []) {
            $price = min(array_column($tickets, 'price'));
        }
        if ($tickets === [] && $price !== null) {
            $tickets = [['title' => $price > 0 ? 'Prévente' : 'Entrée gratuite', 'price' => $price]];
        }
        $venue = $occurrences[0]['venue'] ?? $this->text($answer['venue'] ?? null, 255);

        return new EventDraftDTO(
            title: $this->text($answer['title'] ?? null, 150),
            start_date: $start?->format(self::DATE_FORMAT),
            end_date: $end?->format(self::DATE_FORMAT),
            venue: $venue,
            description: $this->withoutDashes($this->text($answer['description'] ?? null, 2000)),
            price: $price,
            category: $category,
            quantity: $capacity,
            facts: $this->text($answer['facts'] ?? null, 1000),
            occurrences: $occurrences,
            tickets: $tickets,
        );
    }

    /**
     * @return array<int, array{start_date: string, end_date: ?string, venue: ?string, tickets: array<int, array{title: string, price: float}>}>
     */
    private function occurrences(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $occurrences = [];
        foreach ($value as $item) {
            $start = $this->localDate($item['start_date'] ?? null);
            if ($start === null) {
                continue;
            }
            $end = $this->localDate($item['end_date'] ?? null);
            $occurrences[$start->format(self::DATE_FORMAT)] = [
                'start_date' => $start->format(self::DATE_FORMAT),
                'end_date' => $end !== null && $end > $start ? $end->format(self::DATE_FORMAT) : null,
                'venue' => $this->text($item['venue'] ?? null, 255),
                'tickets' => $this->tickets($item['tickets'] ?? null),
            ];
        }
        ksort($occurrences);

        return array_slice(array_values($occurrences), 0, self::MAX_OCCURRENCES);
    }

    /**
     * @return array<int, array{title: string, price: float}>
     */
    private function tickets(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $tickets = [];
        foreach ($value as $item) {
            $title = $this->text($item['title'] ?? null, 100);
            $price = $item['price'] ?? null;
            if ($title === null || ! is_numeric($price) || (float) $price < 0) {
                continue;
            }
            $tickets[] = ['title' => $title, 'price' => round((float) $price, 2)];
        }

        return array_slice($tickets, 0, self::MAX_TICKETS);
    }

    private function withoutDashes(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $text = preg_replace('/^[ \t]*[–—•·-][ \t]*/mu', '', $text);
        $text = preg_replace('/[ \t]*[–—·•][ \t]*/u', ', ', $text);

        return preg_replace('/[ \t]+-[ \t]+/u', ', ', $text);
    }

    /**
     * Writes the event description from what the poster says, completed by a short web search
     * (artists, venue, recurring event).
     *
     * @throws EventAssistantUnavailableException
     * @throws EventAssistantFailedException
     */
    public function researchDescription(string $title, ?string $venue, ?string $category, ?string $facts, ?string $draft): string
    {
        $answer = $this->claude->ask(
            system: implode("\n", [
                'You write the description of an event page for a French ticketing platform based in Mayotte.',
                'Use the web search tool, at most a few times, to learn about the artists, the venue or the event itself. Only keep facts you are sure of and that match this event.',
                'Write in French, addressing the reader with "vous", in two or three short paragraphs separated by a blank line, plain text without markdown or links.',
                'Make people want to come, stay factual, invent nothing. If the search finds nothing useful, write from the details you were given.',
                self::NO_DATES_IN_TEXT,
                self::CALL_TO_ACTION,
                self::HUMAN_TONE,
            ]),
            content: [[
                'type' => 'text',
                'text' => implode("\n", array_filter([
                    'Event title: '.$title,
                    $category ? 'Type of event: '.$category : null,
                    $venue ? 'Venue: '.$venue : null,
                    $facts ? 'Read on the poster: '.$facts : null,
                    $draft ? 'Draft written so far: '.$draft : null,
                ])),
            ]],
            schema: [
                'type' => 'object',
                'properties' => ['description' => ['type' => 'string']],
                'required' => ['description'],
                'additionalProperties' => false,
            ],
            tools: [['type' => 'web_search_20260209', 'name' => 'web_search', 'maxUses' => self::MAX_WEB_SEARCHES]],
        );

        $text = $this->withoutDashes($this->text($answer['description'] ?? null, 5000));
        if ($text === null) {
            throw new EventAssistantFailedException(__('The assistant could not answer. Please try again or fill in the form yourself.'));
        }

        return $text;
    }

    /**
     * @throws EventAssistantUnavailableException
     * @throws EventAssistantFailedException
     */
    public function improveDescription(string $description, ?string $title, ?string $venue): string
    {
        $answer = $this->claude->ask(
            system: implode("\n", [
                'You rewrite event descriptions for a French ticketing platform.',
                'Write in French, addressing the reader with "vous", in two or three short paragraphs separated by a blank line, plain text without markdown.',
                'Make it clear, warm and good for search engines (name the event and the place naturally), but keep every fact from the original and invent nothing.',
                'When several venues are given, the event happens on several dates and the same text is shown for each of them: present the tour as a whole and never single out one venue as "here".',
                self::NO_DATES_IN_TEXT,
                self::CALL_TO_ACTION,
                self::HUMAN_TONE,
            ]),
            content: [[
                'type' => 'text',
                'text' => implode("\n", array_filter([
                    $title ? 'Event title: '.$title : null,
                    $venue ? 'Venue: '.$venue : null,
                    'Description to rewrite:',
                    $description,
                ])),
            ]],
            schema: [
                'type' => 'object',
                'properties' => ['description' => ['type' => 'string']],
                'required' => ['description'],
                'additionalProperties' => false,
            ],
        );

        $text = $this->withoutDashes($this->text($answer['description'] ?? null, 5000));
        if ($text === null) {
            throw new EventAssistantFailedException(__('The assistant could not answer. Please try again or fill in the form yourself.'));
        }

        return $text;
    }

    /**
     * Claude reads images up to ~1568 px on the long edge: send no more than that.
     *
     * @throws EventAssistantFailedException
     */
    private function posterJpeg(UploadedFile $poster): string
    {
        try {
            $image = new Imagick($poster->getRealPath());
            $image->autoOrient();
            if (max($image->getImageWidth(), $image->getImageHeight()) > self::POSTER_MAX_EDGE) {
                $image->thumbnailImage(self::POSTER_MAX_EDGE, self::POSTER_MAX_EDGE, true);
            }
            $image->setImageBackgroundColor('white');
            $image = $image->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
            $image->setImageFormat('jpeg');
            $image->setImageCompressionQuality(85);
            $image->stripImage();

            return $image->getImageBlob();
        } catch (ImagickException) {
            throw new EventAssistantFailedException(__('The image could not be read. Use a JPG, PNG, WebP or HEIC photo (8 MB maximum).'));
        }
    }

    private function localDate(mixed $value): ?Carbon
    {
        if (! is_string($value)) {
            return null;
        }

        try {
            $date = Carbon::createFromFormat(self::DATE_FORMAT, trim($value));
        } catch (InvalidFormatException) {
            return null;
        }

        return $date !== null && $date->format(self::DATE_FORMAT) === trim($value) ? $date : null;
    }

    private function text(mixed $value, int $maxLength): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = trim(strip_tags($value));

        return $text === '' ? null : mb_substr($text, 0, $maxLength);
    }
}
