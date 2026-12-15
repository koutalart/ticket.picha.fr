<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\QrLink;

use HiEvents\DomainObjects\Generated\QrLinkDomainObjectAbstract;
use HiEvents\Exceptions\QrLinkAliasUnavailableException;
use HiEvents\Exceptions\UniqueIdGenerationFailedException;
use HiEvents\Repository\Interfaces\QrLinkRepositoryInterface;
use Illuminate\Support\Str;

/**
 * Short ids are readable words taken from the link name ("Nice réveillon" gives nice-reveillon),
 * with -2, -3... on a duplicate. Seven random characters remain the last resort.
 */
class QrLinkShortIdGenerator
{
    public const PATTERN = '[a-z0-9](?:[a-z0-9-]{1,30}[a-z0-9])';

    public const MIN_LENGTH = 3;

    public const MAX_LENGTH = 32;

    private const RANDOM_LENGTH = 7;

    private const RANDOM_ATTEMPTS = 10;

    private const SUFFIX_ATTEMPTS = 50;

    /**
     * First path segments already used by the site, the API and the public files.
     */
    public const RESERVED = [
        'accept-invitation', 'account', 'accounts', 'admin', 'affiliates', 'api', 'app', 'apple-touch-icon',
        'assets', 'attendees', 'attribution', 'auth', 'blank-slate', 'box-office', 'calendrier', 'capacity-assignments',
        'cas-clients', 'cgv', 'check-in', 'checkout', 'configurations', 'contact', 'contacts', 'dashboard', 'digit',
        'event', 'event-defaults', 'events', 'failed-jobs', 'favicon', 'festival', 'fidelite', 'forgot-password',
        'getting-started', 'health', 'help', 'homepage-designer', 'images', 'kiosk', 'lecture', 'legal', 'login',
        'logos', 'logout', 'manage', 'manifest-icons', 'mentions-legales', 'messages', 'my-tickets', 'no-event',
        'null', 'order', 'orders', 'organizer', 'organizer-homepage-designer', 'pages', 'payment', 'picha',
        'privacy', 'product', 'products', 'profile', 'promo-codes', 'public', 'publications', 'qr-codes',
        'questions', 'refund-approval', 'register', 'report', 'reports', 'reset-password', 'robots', 'select-event',
        'sell', 'settings', 'sitemap', 'sms', 'sold-out-waitlist', 'sounds', 'static', 'storage', 'subscribers',
        'support', 'taxes-and-fees', 'terms', 'ticket-designer', 'undefined', 'users', 'venue', 'webhooks',
        'welcome', 'widget', 'widget-test', 'www',
        'a-propos', 'evenements', 'partenaires', 'services',
        'emargement-numerique', 'impression-badges-evenement', 'controle-acces-qr-code',
        'logiciel-evenement-collectivites', 'location-materiel-evenementiel',
    ];

    public function __construct(
        private readonly QrLinkRepositoryInterface $qrLinkRepository,
    ) {}

    public static function isValid(string $shortId): bool
    {
        return preg_match('~^'.self::PATTERN.'$~', $shortId) === 1
            && ! str_contains($shortId, '--')
            && ! in_array($shortId, self::RESERVED, true);
    }

    public static function slugify(string $text): string
    {
        $slug = Str::slug(str_replace(["'", '’'], ' ', Str::ascii($text)), '-', 'fr');
        $slug = rtrim(Str::substr($slug, 0, self::MAX_LENGTH), '-');

        return preg_replace('~-{2,}~', '-', $slug) ?? '';
    }

    /**
     * @throws UniqueIdGenerationFailedException
     */
    public function generate(?string $name = null): string
    {
        $base = $name !== null ? self::slugify($name) : '';

        if (Str::length($base) >= self::MIN_LENGTH) {
            $shortId = $this->firstFreeFrom($base);
            if ($shortId !== null) {
                return $shortId;
            }
        }

        return $this->random();
    }

    /**
     * Links created on their own (SMS, e-mails) can be many for one event: the event word plus
     * six random characters (finale-basket-x7k2p9) keeps them readable and still hard to guess,
     * since they can lead to an order or a ticket.
     *
     * @throws UniqueIdGenerationFailedException
     */
    public function generateForAutomaticLink(string $title): string
    {
        $base = rtrim(Str::substr(self::slugify($title), 0, self::MAX_LENGTH - 7), '-');

        if (Str::length($base) >= self::MIN_LENGTH) {
            for ($attempt = 0; $attempt < self::RANDOM_ATTEMPTS; $attempt++) {
                $candidate = $base.'-'.Str::lower(Str::random(6));

                if (self::isValid($candidate) && $this->isFree($candidate)) {
                    return $candidate;
                }
            }
        }

        return $this->random();
    }

    /**
     * The word asked for, as is: refused when it is malformed, reserved or already taken.
     *
     * @throws QrLinkAliasUnavailableException
     */
    public function fromAlias(string $alias, ?int $ignoreQrLinkId = null): string
    {
        $shortId = Str::lower(trim($alias));

        if (! self::isValid($shortId)) {
            throw new QrLinkAliasUnavailableException(__('The link word must be 3 to 32 lowercase letters, digits or dashes, and cannot be a reserved word.'));
        }

        if (! $this->isFree($shortId, $ignoreQrLinkId)) {
            throw new QrLinkAliasUnavailableException(__('The link word ":word" is already used.', ['word' => $shortId]));
        }

        return $shortId;
    }

    private function firstFreeFrom(string $base): ?string
    {
        for ($n = 1; $n <= self::SUFFIX_ATTEMPTS; $n++) {
            $suffix = $n === 1 ? '' : '-'.$n;
            $candidate = rtrim(Str::substr($base, 0, self::MAX_LENGTH - Str::length($suffix)), '-').$suffix;

            if (self::isValid($candidate) && $this->isFree($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function isFree(string $shortId, ?int $ignoreQrLinkId = null): bool
    {
        $existing = $this->qrLinkRepository->findFirstWhere([QrLinkDomainObjectAbstract::SHORT_ID => $shortId]);

        return $existing === null || ($ignoreQrLinkId !== null && $existing->getId() === $ignoreQrLinkId);
    }

    /**
     * @throws UniqueIdGenerationFailedException
     */
    private function random(): string
    {
        for ($attempt = 0; $attempt < self::RANDOM_ATTEMPTS; $attempt++) {
            $shortId = Str::lower(Str::random(self::RANDOM_LENGTH));

            if (self::isValid($shortId) && $this->isFree($shortId)) {
                return $shortId;
            }
        }

        throw new UniqueIdGenerationFailedException(__('Unable to generate a unique QR code identifier'));
    }
}
