<?php

namespace Tests\Unit;

use App\Support\PageHeading;
use App\Support\SiteApi;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    public function test_file_addresses_use_the_configured_site_api(): void
    {
        config(['admin.site_api' => '/resources/siteApi.php?']);

        $this->assertSame('/resources/siteApi.php', SiteApi::base());
        $this->assertSame('/resources/siteApi.php?file=12', SiteApi::file(12));
    }

    public function test_the_page_title_is_the_first_heading(): void
    {
        $this->assertSame('Campaign', PageHeading::fromHtml('<p>x</p><h1>Campaign</h1><h2>Other</h2>', 'fallback'));
        $this->assertSame('A & B', PageHeading::fromHtml('<H2>A &amp; B</H2>', 'fallback'));
        $this->assertSame('fallback', PageHeading::fromHtml('<h1>   </h1><p>No heading</p>', 'fallback'));
        $this->assertSame('fallback', PageHeading::fromHtml('<p>No heading</p>', 'fallback'));
    }
}
