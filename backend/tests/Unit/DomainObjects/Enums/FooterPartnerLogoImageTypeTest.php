<?php

namespace Tests\Unit\DomainObjects\Enums;

use HiEvents\DomainObjects\Enums\ImageType;
use HiEvents\DomainObjects\EventDomainObject;
use Tests\TestCase;

class FooterPartnerLogoImageTypeTest extends TestCase
{
    public function test_footer_partner_logos_are_event_images_accepting_small_logos(): void
    {
        $this->assertSame(EventDomainObject::class, ImageType::EVENT_FOOTER_PARTNER_LOGO->getEntityType());
        $this->assertSame([100, 40], ImageType::getMinimumDimensionsMap(ImageType::EVENT_FOOTER_PARTNER_LOGO));
        $this->assertSame(ImageType::EVENT_FOOTER_PARTNER_LOGO, ImageType::fromName('EVENT_FOOTER_PARTNER_LOGO'));
    }
}
