<?php

namespace Tests\Unit\Services\Domain\Loyalty;

use HiEvents\DomainObjects\LoyaltyCardDomainObject;
use HiEvents\DomainObjects\LoyaltyProgramDomainObject;
use HiEvents\Mail\Loyalty\LoyaltyCardMail;
use HiEvents\Services\Domain\Loyalty\LoyaltyCardQrRenderer;
use Tests\TestCase;

class LoyaltyCardQrRendererTest extends TestCase
{
    public function test_renders_a_square_png_of_the_card_code(): void
    {
        $png = (new LoyaltyCardQrRenderer)->png($this->card());

        $size = getimagesizefromstring($png);
        $this->assertSame('image/png', $size['mime']);
        $this->assertSame($size[0], $size[1]);
        $this->assertGreaterThanOrEqual(300, $size[0]);
    }

    public function test_the_email_embeds_and_attaches_the_qr_code(): void
    {
        $program = (new LoyaltyProgramDomainObject)->setId(3)->setOrganizerId(24)->setName('Carte Barge')
            ->setRewardDescription('1 menu offert')->setStampsRequired(9);
        $mail = new LoyaltyCardMail($program, $this->card(), 'La Terrasse de la Barge');

        $mail->assertHasAttachedData((new LoyaltyCardQrRenderer)->png($this->card()), 'carte-fidelite.png', ['mime' => 'image/png']);
        $mail->assertSeeInHtml('Carte Barge');
        $mail->assertSeeInHtml('ABCDEFGH');
    }

    private function card(): LoyaltyCardDomainObject
    {
        return (new LoyaltyCardDomainObject)->setId(5)->setOrganizerId(24)->setFirstName('Awa')
            ->setPublicId('abcdefgh'.str_repeat('x', 24));
    }
}
