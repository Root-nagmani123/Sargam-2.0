<?php

namespace Tests\Feature;

use App\Http\Controllers\PrivacyPolicyController;
use App\Models\User;
use Tests\TestCase;

class PrivacyPolicyPageTest extends TestCase
{
    public function test_visitors_who_are_not_signed_in_can_read_the_full_policy(): void
    {
        $response = $this->get(route('privacy-policy'))->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertSee('Last updated: '.PrivacyPolicyController::LAST_UPDATED)
            ->assertSee('href="'.route('privacy-policy.print', [], false).'"', false)
            ->assertSee('href="'.route('privacy-policy.download', [], false).'"', false);

        // Every contents entry has a matching section to jump to.
        foreach (PrivacyPolicyController::SECTIONS as $i => $title) {
            $n = $i + 1;
            $response->assertSee('href="#pp-'.$n.'"', false)
                ->assertSee('id="pp-'.$n.'"', false)
                ->assertSee($n.'.</span>'.$title, false);
        }
        $response->assertSee('Digital Personal Data Protection Act, 2023');
    }

    public function test_signed_in_users_get_the_same_page(): void
    {
        $user = User::query()->first() ?? $this->markTestSkipped('No user to sign in as.');

        $this->assertSame(
            $this->get(route('privacy-policy'))->getContent(),
            $this->actingAs($user)->get(route('privacy-policy'))->assertOk()->getContent()
        );
    }

    /** The page is a built file; Print / PDF render _content. The two texts must stay the same. */
    public function test_the_page_carries_every_paragraph_of_the_policy_text(): void
    {
        $content = $this->paragraphs(file_get_contents(resource_path('views/privacy_policy/_content.blade.php')));
        $page = $this->paragraphs($this->get(route('privacy-policy'))->getContent());

        $this->assertGreaterThan(50, count($content));
        $this->assertSame([], array_values(array_diff($content, $page)),
            'The privacy page is out of step with privacy_policy/_content: update resources/static-pages/src/page-privacy-policy.php and run its build.php.');
    }

    public function test_print_and_pdf_carry_the_same_text(): void
    {
        $this->get(route('privacy-policy.print'))->assertOk()
            ->assertSee('onload="window.print();"', false)
            ->assertSee('class="mst-print-hdr"', false) // the shared branded header every module prints with
            ->assertSee('Last Updated: '.PrivacyPolicyController::LAST_UPDATED)
            ->assertSee('14. Applicable Laws');

        $pdf = $this->get(route('privacy-policy.download'))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_the_login_page_links_to_it(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('href="'.route('privacy-policy').'"', false);
    }

    /** Text of every <p> and <li>, tags stripped, whitespace collapsed. */
    private function paragraphs(string $html): array
    {
        preg_match_all('#<(p|li)\b[^>]*>(.*?)</\1>#s', $html, $m);

        return array_map(
            fn ($t) => preg_replace('/\s+/u', ' ', trim(html_entity_decode(strip_tags($t)))),
            $m[2]
        );
    }
}
