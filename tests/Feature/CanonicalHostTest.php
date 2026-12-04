<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The one address of the site (https://www…): a visit on another host or over http is sent there with its whole
 * address, the query string included — an ad's click id (fbclid, gclid) and the utm_ tags must survive the redirect,
 * or the visit is no longer tied to the ad.
 */
class CanonicalHostTest extends TestCase
{
    public function test_the_redirect_to_the_canonical_host_keeps_the_query_string(): void
    {
        config(['app.url' => 'https://www.kova-market.com']);
        $this->app->detectEnvironment(fn () => 'production');

        $this->get('http://kova-market.com/boutique?fbclid=IwAR0AbC_dEf-123&utm_source=facebook')
            ->assertStatus(301)
            ->assertRedirect('https://www.kova-market.com/boutique?fbclid=IwAR0AbC_dEf-123&utm_source=facebook');

        $this->get('http://www.kova-market.com/?fbclid=IwAR0AbC_dEf-123')
            ->assertRedirect('https://www.kova-market.com/?fbclid=IwAR0AbC_dEf-123');
    }
}
