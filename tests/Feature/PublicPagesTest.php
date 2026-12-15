<?php

namespace Tests\Feature;

use Tests\TestCase;

/** /support, /deletion-account and /privacy-policy: public, one look, linked to each other. */
class PublicPagesTest extends TestCase
{
    public function test_support_is_public(): void
    {
        $this->get('/support')->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertSee('<h1>Support</h1>', false)
            ->assertSee('0135-2222000')
            ->assertSee('Mussoorie – 248179 (Uttarakhand)');
    }

    public function test_deletion_account_is_public_and_points_to_the_in_app_request(): void
    {
        $this->get('/deletion-account')->assertOk()
            ->assertSee('<h1>Delete Account</h1>', false)
            ->assertSee('href="/account-deletion"', false)
            ->assertSee('Approval is required before deletion');
    }

    public function test_the_first_address_handed_out_still_works(): void
    {
        $this->get('/delete-account')->assertStatus(301)->assertRedirect('/deletion-account');
    }

    public function test_the_three_pages_share_one_header_and_link_to_each_other(): void
    {
        foreach (['/support', '/deletion-account', '/privacy-policy'] as $url) {
            $response = $this->get($url)->assertOk()
                ->assertSee('data:image/png;base64,', false)          // logo inline, no external asset
                ->assertSee('aria-label="SARGAM 2.0 information pages"', false)
                ->assertSee('<a href="'.$url.'" aria-current="page">', false);

            foreach (['/support', '/deletion-account', '/privacy-policy'] as $other) {
                $response->assertSee('href="'.$other.'"', false);
            }
            $response->assertDontSee('href="/delete-account"', false);
        }
    }

    /** standalone/*.html are the same pages for uploading anywhere: no link may depend on the host. */
    public function test_the_standalone_copies_link_only_to_the_live_portal(): void
    {
        foreach (['support', 'deletion-account', 'privacy-policy'] as $page) {
            $built = file_get_contents(resource_path("static-pages/{$page}.html"));
            $standalone = file_get_contents(resource_path("static-pages/standalone/{$page}.html"));

            $this->assertDoesNotMatchRegularExpression('#href="/#', $standalone, "$page: root-relative link left");
            $this->assertSame($built, str_replace('href="https://sargam2.lbsnaa.gov.in/', 'href="/', $standalone),
                "$page: standalone copy is stale, run resources/static-pages/src/build.php");
        }
    }

    /** The support address is only ever written out as support[dot]lbsnaa[at]lbsnaa[dot]gov[dot]in. */
    public function test_the_support_email_is_shown_only_in_its_written_out_form(): void
    {
        foreach (['/support', '/deletion-account'] as $url) {
            $this->get($url)->assertOk()->assertSee('support[dot]lbsnaa[at]lbsnaa[dot]gov[dot]in');
        }
        foreach (['/support', '/deletion-account', '/privacy-policy'] as $url) {
            $this->get($url)->assertOk()
                ->assertDontSee('@lbsnaa', false)
                ->assertDontSee('mailto:', false)
                ->assertDontSee('support.lbsnaa', false);
        }
    }
}
