<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Scope;

use Masilia\IbexaMenus\Scope\ScopeKind;
use Masilia\IbexaMenus\Tests\Support\Installation;
use PHPUnit\Framework\TestCase;

final class SiteAccessScopesTest extends TestCase
{
    public function testTheFrontSiteaccessesAreThoseOfTheFrontGroup(): void
    {
        self::assertSame(['africa_integrates', 'mattcch', 'site', 'site_ar', 'site_fr'], Installation::scopes()->frontSiteaccesses(), 'Neither the admin nor the technical siteaccess shows a site.');
    }

    public function testWithoutAFrontGroupEverySiteaccessButTheAdminOnesIsFront(): void
    {
        $scopes = Installation::scopes(['one' => ['groups' => ['one_group'], 'root' => 10], 'admin' => ['groups' => ['admin_group'], 'root' => 2]]);

        self::assertSame(['one'], $scopes->frontSiteaccesses());
    }

    public function testASiteIsAGroupOfOneRootAndFrontGroupIsNotASite(): void
    {
        $scopes = Installation::scopes();

        self::assertSame(62, $scopes->rootOf('site_group'));
        self::assertSame(795, $scopes->rootOf('mattcch_group'));
        self::assertNull($scopes->rootOf('front_group'), 'It is not even a scope: its siteaccesses have different roots and it is not offered.');
        self::assertFalse($scopes->isKnown('front_group'));
    }

    public function testASiteaccessHasItsOwnRoot(): void
    {
        self::assertSame(62, Installation::scopes()->rootOf('site_ar'));
    }

    public function testEverySiteAndWhatIsUnknownHaveNoRoot(): void
    {
        $scopes = Installation::scopes();

        self::assertNull($scopes->rootOf(null));
        self::assertNull($scopes->rootOf('nothing_group'));
        self::assertTrue($scopes->isKnown(null));
        self::assertFalse($scopes->isKnown('nothing_group'));
        self::assertFalse($scopes->isKnown('admin'), 'An admin siteaccess shows no site.');
        self::assertFalse($scopes->isKnown('admin_group'));
    }

    public function testAGroupWhoseSiteaccessesDifferInRootHasNoRoot(): void
    {
        $scopes = Installation::scopes([
            'a' => ['groups' => ['front_group', 'mixed_group'], 'root' => 10],
            'b' => ['groups' => ['front_group', 'mixed_group'], 'root' => 20],
        ]);

        self::assertTrue($scopes->isKnown('mixed_group'));
        self::assertNull($scopes->rootOf('mixed_group'));
        self::assertSame([], array_filter($scopes->choices(), static fn ($choice): bool => $choice->id === 'mixed_group'), 'It is not a site: it is not offered.');
    }

    public function testTheChainGoesFromTheSiteaccessToEverySite(): void
    {
        $scopes = Installation::scopes();

        self::assertSame(['site_fr', 'site_group', null], $scopes->chainOf('site_fr'));
        self::assertSame(['mattcch', 'mattcch_group', null], $scopes->chainOf('mattcch'));
    }

    public function testASiteComesBeforeTheGroupsThatGatherSeveralSites(): void
    {
        $scopes = Installation::scopes([
            'a' => ['groups' => ['front_group', 'both_group', 'a_group'], 'root' => 10],
            'b' => ['groups' => ['front_group', 'both_group', 'b_group'], 'root' => 20],
        ]);

        self::assertSame(['a', 'a_group', 'both_group', null], $scopes->chainOf('a'));
    }

    public function testASiteaccessThatIsNotFrontHasOnlyEverySite(): void
    {
        self::assertSame(['admin', null], Installation::scopes()->chainOf('admin'));
    }

    public function testTheSiteaccessesAScopeReaches(): void
    {
        $scopes = Installation::scopes();

        self::assertSame(['site', 'site_ar', 'site_fr'], $scopes->siteaccessesOf('site_group'));
        self::assertSame(['site_fr'], $scopes->siteaccessesOf('site_fr'));
        self::assertSame(['africa_integrates', 'mattcch', 'site', 'site_ar', 'site_fr'], $scopes->siteaccessesOf(null));
        self::assertSame([], $scopes->siteaccessesOf('nothing_group'));
    }

    public function testTheSitesOfARootAreTheGroupsWhoseSiteaccessesAllHaveIt(): void
    {
        $scopes = Installation::scopes();

        self::assertSame(['site_group'], $scopes->sitesOfRoot(62));
        self::assertSame([], $scopes->sitesOfRoot(9999));
    }

    public function testTheAdminOffersEverySiteEachSiteAndTheSiteaccessesOfASiteWithSeveral(): void
    {
        $choices = Installation::scopes()->choices();

        self::assertSame(
            [null, 'africa_group', 'mattcch_group', 'site_group', 'site', 'site_ar', 'site_fr'],
            array_map(static fn ($choice): ?string => $choice->id, $choices),
            'A site with a single siteaccess is offered once.',
        );
        self::assertSame([ScopeKind::All, ScopeKind::Site, ScopeKind::Site, ScopeKind::Site, ScopeKind::Siteaccess, ScopeKind::Siteaccess, ScopeKind::Siteaccess], array_map(static fn ($choice): ScopeKind => $choice->kind, $choices));
        self::assertSame(62, $choices[3]->root);
        self::assertSame('site_group', $choices[5]->site);
        self::assertSame(['site_ar'], $choices[5]->siteaccesses);
    }

    public function testASiteaccessIsReadInItsOwnLanguagesAndTheirFallbacks(): void
    {
        $scopes = Installation::scopes();

        self::assertSame(['fre-FR'], $scopes->languagesOf('site_fr'));
        self::assertSame(['ara-MA', 'eng-GB'], $scopes->languagesOf('site_ar'), 'its own language first, then its fallback');
    }

    public function testASiteIsReadInTheLanguagesOfAllItsSiteaccessesOnceEach(): void
    {
        self::assertSame(['eng-GB', 'ara-MA', 'fre-FR'], Installation::scopes()->languagesOf('site_group'), 'in the order the siteaccesses come (by name), and eng-GB once although two siteaccesses have it');
        self::assertSame(['eng-GB'], Installation::scopes()->languagesOf('mattcch_group'));
    }

    public function testEverySiteIsReadInAllTheLanguagesOfTheFrontSiteaccesses(): void
    {
        self::assertSame(['eng-GB', 'ara-MA', 'fre-FR'], Installation::scopes()->languagesOf(null), 'sorted by siteaccess name: africa_integrates, mattcch, site, site_ar, site_fr');
    }

    public function testAnUnknownScopeAndAnAdminSiteaccessHaveNoLanguage(): void
    {
        self::assertSame([], Installation::scopes()->languagesOf('nothing_group'));
        self::assertSame([], Installation::scopes()->languagesOf('admin'), 'an admin siteaccess shows no site, whatever it can edit');
    }

    public function testTheChoicesCarryTheLanguagesOfWhatTheyReach(): void
    {
        $languages = [];
        foreach (Installation::scopes()->choices() as $choice) {
            $languages[$choice->id ?? 'all'] = $choice->languages;
        }

        self::assertSame(['eng-GB', 'ara-MA', 'fre-FR'], $languages['site_group']);
        self::assertSame(['fre-FR'], $languages['site_fr']);
        self::assertSame(['eng-GB', 'ara-MA', 'fre-FR'], $languages['all']);
    }
}
