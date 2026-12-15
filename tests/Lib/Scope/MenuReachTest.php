<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Scope;

use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\IbexaMenus\Scope\MenuReach;
use Masilia\IbexaMenus\Tests\Support\Installation;
use PHPUnit\Framework\TestCase;

final class MenuReachTest extends TestCase
{
    private function reach(): MenuReach
    {
        return new MenuReach(Installation::scopes());
    }

    public function testAMenuIsShownByTheSiteaccessesOfItsScope(): void
    {
        self::assertSame(['site_fr'], $this->reach()->siteaccesses('site_fr'));
        self::assertSame(['site', 'site_ar', 'site_fr'], $this->reach()->siteaccesses('site_group'));
        self::assertSame(['africa_integrates', 'mattcch', 'site', 'site_ar', 'site_fr'], $this->reach()->siteaccesses(null));
    }

    public function testAMenuOfBeforeTheScopesIsShownByTheSiteaccessesOfTheSitesThatHaveItsRoot(): void
    {
        self::assertSame(['site', 'site_ar', 'site_fr'], $this->reach()->siteaccesses(null, 62));
        self::assertSame(['mattcch'], $this->reach()->siteaccesses(null, 795));
        self::assertSame([], $this->reach()->siteaccesses(null, 999), 'no site has this root: nothing shows the menu');
    }

    public function testASiteaccessReadsATextInItsOwnLanguageThenItsFallbacksAndNoOther(): void
    {
        $english = LocalizedText::of(['eng-GB' => 'Home']);

        self::assertSame(['site_fr'], $this->reach()->withoutText($english, null), 'English is read by every siteaccess but the French one (site_ar has it as its fallback)');
        self::assertSame(['site_fr'], $this->reach()->withoutText($english, 'site_group'));
        self::assertSame([], $this->reach()->withoutText(LocalizedText::of([LocalizedText::ANY => 'Home']), null), 'a text meant for every language is read by every siteaccess');
        self::assertSame(['site', 'site_ar', 'site_fr'], $this->reach()->withoutText(LocalizedText::empty(), 'site_group'));
    }
}
