<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Define Club/ Society and Define Club/ Society Role (QA sheet 1–6): the
 * Activate/Deactivate switch, Download as CSV, Excel or PDF, and Download/Print
 * leaving out a column hidden on the grid.
 *
 * In-memory SQLite built by the module's own table migrations; the route gate is
 * covered by ClubSocietyRouteGateTest and switched off here.
 */
class ClubSocietyMasterGridTest extends TestCase
{
    private ?string $previousConnection = null;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.cs_grid_probe' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        $this->previousConnection = DB::getDefaultConnection();
        DB::setDefaultConnection('cs_grid_probe');

        foreach (['2026_09_07_000001_create_club_society_master_table.php', '2026_09_07_000003_create_club_society_role_master_table.php'] as $file) {
            (include database_path('migrations/society/'.$file))->up();
        }

        DB::table('club_society_master')->insert([
            ['pk' => 1, 'club_society_name' => "Officers' Mess", 'active_inactive' => 1],
            ['pk' => 2, 'club_society_name' => '=HYPERLINK("x")', 'active_inactive' => 0],
        ]);
        DB::table('club_society_role_master')->insert(['pk' => 1, 'club_society_role_name' => 'Secretary', 'active_inactive' => 1]);

        $this->withoutMiddleware();
    }

    protected function tearDown(): void
    {
        DB::purge('cs_grid_probe');
        DB::setDefaultConnection($this->previousConnection);

        parent::tearDown();
    }

    public function test_the_switch_deactivates_and_activates_a_club_society(): void
    {
        $url = route('master.club.society.status', encrypt(1));

        // custom.js posts 2 for "off", 1 for "on".
        $this->postJson($url, ['active_inactive' => 2])->assertOk()->assertJson(['message' => 'Club/ Society deactivated.']);
        $this->assertSame(0, (int) DB::table('club_society_master')->where('pk', 1)->value('active_inactive'));

        $this->postJson($url, ['active_inactive' => 1])->assertOk()->assertJson(['message' => 'Club/ Society activated.']);
        $this->assertSame(1, (int) DB::table('club_society_master')->where('pk', 1)->value('active_inactive'));

        $this->postJson($url, ['active_inactive' => 5])->assertStatus(422);
        $this->postJson(route('master.club.society.status', 'not-encrypted'), ['active_inactive' => 1])->assertNotFound();
    }

    public function test_the_switch_deactivates_a_role(): void
    {
        $this->postJson(route('master.club.society.role.status', encrypt(1)), ['active_inactive' => 2])
            ->assertOk()->assertJson(['message' => 'Role deactivated.']);

        $this->assertSame(0, (int) DB::table('club_society_role_master')->where('pk', 1)->value('active_inactive'));
    }

    public function test_csv_carries_only_the_visible_columns_and_neutralises_formulas(): void
    {
        $response = $this->get(route('master.club.society.export', ['format' => 'csv', 'cols' => 'sno,name']));

        $response->assertOk();
        $this->assertStringContainsString('.csv', (string) $response->headers->get('content-disposition'));

        $csv = $response->streamedContent();
        $this->assertStringContainsString('"S. No.",Club/Society/Association', $csv);
        $this->assertStringNotContainsString('Status', $csv, 'a column hidden on the grid is left out');
        $this->assertStringContainsString("'=HYPERLINK", $csv, 'a leading = cannot run as a formula');
    }

    public function test_excel_and_pdf_download(): void
    {
        $excel = $this->get(route('master.club.society.role.export', ['format' => 'excel']));
        $excel->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $excel->headers->get('content-disposition'));

        $pdf = $this->get(route('master.club.society.export', ['format' => 'pdf', 'cols' => 'name,status']));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_print_leaves_out_a_hidden_column_and_no_cols_means_every_column(): void
    {
        $this->get(route('master.club.society.print', ['cols' => 'name,status']))
            ->assertOk()
            ->assertDontSee('S. No.')
            ->assertSee('Club/Society/Association')
            ->assertSee('Inactive');

        $this->get(route('master.club.society.role.print'))
            ->assertOk()
            ->assertSee('S. No.')
            ->assertSee('Club/Society/Association Role')
            ->assertSee('Status');

        // Unknown keys only: fall back to every column rather than an empty sheet.
        $this->get(route('master.club.society.print', ['cols' => 'nope']))->assertOk()->assertSee('S. No.');
    }

    public function test_the_grid_shows_a_status_column_and_the_switch(): void
    {
        $json = $this->getJson(route('master.club.society.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');

        $this->assertStringContainsString('Active', $json[0]['status']);
        $this->assertStringContainsString('status-toggle-own-route', $json[0]['action']);
        $this->assertStringContainsString(' checked', $json[0]['action']);
        $this->assertStringContainsString('Inactive', $json[1]['status']);
        $this->assertStringContainsString('Activate', $json[1]['action']);
    }
}
