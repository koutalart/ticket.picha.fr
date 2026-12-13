<?php

namespace Tests\Unit\Services\Domain\QrLink;

use HiEvents\DomainObjects\QrLinkDomainObject;
use HiEvents\Exceptions\QrLinkAliasUnavailableException;
use HiEvents\Repository\Interfaces\QrLinkRepositoryInterface;
use HiEvents\Services\Domain\QrLink\QrLinkShortIdGenerator;
use HiEvents\Services\Domain\QrLink\QrLinkUrlService;
use Mockery;
use Tests\TestCase;

class QrLinkShortIdGeneratorTest extends TestCase
{
    /**
     * @param  array<string, int>  $taken  short id => id of the link that holds it
     */
    private function generator(array $taken = []): QrLinkShortIdGenerator
    {
        $repository = Mockery::mock(QrLinkRepositoryInterface::class);
        $repository->shouldReceive('findFirstWhere')->andReturnUsing(
            fn (array $where) => isset($taken[$where['short_id']])
                ? (new QrLinkDomainObject)->setId($taken[$where['short_id']])->setShortId($where['short_id'])
                : null
        );

        return new QrLinkShortIdGenerator($repository);
    }

    public function test_the_word_comes_from_the_name(): void
    {
        $this->assertSame('toulouse', $this->generator()->generate('Toulouse'));
        $this->assertSame('nice-reveillon', $this->generator()->generate('Nice réveillon'));
        $this->assertSame('fete-de-l-ete-a-mamoudzou', $this->generator()->generate("  Fête de l'été à Mamoudzou ! "));
    }

    public function test_a_duplicate_gets_a_number(): void
    {
        $this->assertSame('toulouse-2', $this->generator(['toulouse' => 1])->generate('Toulouse'));
        $this->assertSame('toulouse-3', $this->generator(['toulouse' => 1, 'toulouse-2' => 2])->generate('Toulouse'));
    }

    public function test_reserved_or_too_short_names_fall_back_to_a_number_or_random(): void
    {
        $this->assertSame('login-2', $this->generator()->generate('Login'));
        $this->assertMatchesRegularExpression('/^[a-z0-9]{7}$/', $this->generator()->generate('A'));
        $this->assertMatchesRegularExpression('/^[a-z0-9]{7}$/', $this->generator()->generate(null));
    }

    public function test_long_names_are_cut_without_a_trailing_dash(): void
    {
        $shortId = $this->generator()->generate('Grande soirée de clôture du festival des cultures de Mayotte');

        $this->assertLessThanOrEqual(32, strlen($shortId));
        $this->assertTrue(QrLinkShortIdGenerator::isValid($shortId));
    }

    public function test_automatic_links_keep_the_event_word(): void
    {
        $this->assertMatchesRegularExpression('/^finale-basket-[a-z0-9]{6}$/', $this->generator()->generateForAutomaticLink('Finale Basket'));
        $this->assertMatchesRegularExpression('/^[a-z0-9]{7}$/', $this->generator()->generateForAutomaticLink(''));
    }

    public function test_an_alias_is_used_as_is(): void
    {
        $this->assertSame('toulouse-sms', $this->generator()->fromAlias(' Toulouse-SMS '));
    }

    public function test_an_alias_already_taken_is_refused_unless_it_is_the_same_link(): void
    {
        $this->assertSame('nice', $this->generator(['nice' => 5])->fromAlias('nice', 5));

        $this->expectException(QrLinkAliasUnavailableException::class);
        $this->generator(['nice' => 5])->fromAlias('nice', 6);
    }

    public function test_reserved_or_malformed_aliases_are_refused(): void
    {
        foreach (['event', 'q', 'ab', 'nice--reveillon', '-nice', 'nice!', str_repeat('a', 33)] as $alias) {
            try {
                $this->generator()->fromAlias($alias);
                $this->fail("$alias should be refused");
            } catch (QrLinkAliasUnavailableException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_readable_words_are_recognised_as_short_link_paths(): void
    {
        $this->assertTrue(QrLinkUrlService::isShortLinkPath('/toulouse'));
        $this->assertTrue(QrLinkUrlService::isShortLinkPath('/nice-reveillon/'));
        $this->assertTrue(QrLinkUrlService::isShortLinkPath('/nenebfy'));
        $this->assertTrue(QrLinkUrlService::isShortLinkPath('/q/abcd'));
        $this->assertFalse(QrLinkUrlService::isShortLinkPath('/login'));
        $this->assertFalse(QrLinkUrlService::isShortLinkPath('/event/12/finale'));
    }
}
