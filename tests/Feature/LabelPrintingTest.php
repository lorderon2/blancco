<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LabelPrintingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['blancco.cloud.enabled' => true, 'blancco.cloud.key' => 'synthetic', 'blancco.cloud.url' => 'https://cloud.test/export']);
    }

    public function test_printing_requires_login_and_active_account(): void
    {
        $this->get('/etykiety')->assertRedirect('/login');
        $this->postJson('/etykiety', ['serial' => 'PF123'])->assertUnauthorized();
        $this->actingAs(User::factory()->create(['active' => false]))->get('/etykiety')->assertRedirect('/login');
        Http::assertNothingSent();
    }

    public function test_operator_can_open_the_scanner_screen(): void
    {
        $this->actingAs(User::factory()->create())->get('/etykiety')->assertOk()->assertSee('Skanuj i drukuj')->assertSee('Zebra GK420t');
    }

    public function test_scan_returns_one_100_by_20_mm_label_with_latest_key_and_escaped_serial(): void
    {
        Http::fake(['cloud.test/*' => Http::response(['reports' => [
            $this->report('11111111-1111-4111-8111-111111111111', '2026-11-01', 'OLD11-OLD22-OLD33-OLD44-OLD55', 'SN^XZ~JA'),
            $this->report('22222222-2222-4222-8222-222222222222', '2026-11-27', 'AAAAA-BBBBB-CCCCC-DDDDD-EEEEE', 'SN^XZ~JA'),
        ]])]);

        $response = $this->actingAs(User::factory()->create())->postJson('/etykiety', ['serial' => 'SN^XZ~JA'])->assertOk()->assertJsonPath('serial', 'SN^XZ~JA');

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $zpl = $response->json('zpl');
        $this->assertStringContainsString('^PW800^LL160', $zpl);
        $this->assertStringContainsString('^PQ1,0,1,N^XZ', $zpl);
        $this->assertStringNotContainsString('SN^XZ~JA', $zpl);
        $fields = preg_match_all('/\^FD(.*?)\^FS/s', $zpl, $matches);
        $this->assertSame(2, $fields);
        $decoded = array_map(fn ($value) => preg_replace_callback('/\\\\([A-F0-9]{2})/', fn ($byte) => chr(hexdec($byte[1])), $value), $matches[1]);
        $this->assertSame(['Serial Number: SN^XZ~JA', 'AAAAA-BBBBB-CCCCC-DDDDD-EEEEE'], $decoded);
        Http::assertSentCount(1);
        $this->assertDatabaseCount('installation_jobs', 0);
    }

    public function test_missing_report_does_not_return_print_commands(): void
    {
        Http::fake(['cloud.test/*' => Http::response(['reports' => []])]);

        $this->actingAs(User::factory()->create())->postJson('/etykiety', ['serial' => 'PF123'])
            ->assertUnprocessable()->assertJsonMissingPath('zpl')->assertJsonPath('message', 'Nie znaleziono raportu dla tego serialu. Nie wysłano etykiety.');
        Http::assertSentCount(1);
    }

    public function test_latest_report_without_key_does_not_fall_back_to_old_key(): void
    {
        Http::fake(['cloud.test/*' => Http::response(['reports' => [
            $this->report('11111111-1111-4111-8111-111111111111', '2026-11-01', 'AAAAA-BBBBB-CCCCC-DDDDD-EEEEE'),
            $this->report('22222222-2222-4222-8222-222222222222', '2026-11-27', ''),
        ]])]);

        $this->actingAs(User::factory()->create())->postJson('/etykiety', ['serial' => 'PF123'])
            ->assertUnprocessable()->assertJsonMissingPath('zpl')->assertJsonPath('message', 'Najnowszy raport nie zawiera poprawnego klucza produktu. Nie wysłano etykiety.');
        Http::assertSentCount(1);
    }

    public function test_cloud_failure_does_not_return_print_commands(): void
    {
        Http::fake(['cloud.test/*' => Http::response([], 503)]);

        $this->actingAs(User::factory()->create())->postJson('/etykiety', ['serial' => 'PF123'])
            ->assertServiceUnavailable()->assertJsonMissingPath('zpl');
        Http::assertSentCount(1);
    }

    public function test_invalid_serial_is_rejected_before_contacting_cloud(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/etykiety', ['serial' => "PF123\n^XZ"])
            ->assertUnprocessable()->assertJsonValidationErrors('serial');
        Http::assertNothingSent();
    }

    private function report(string $uuid, string $date, string $key, string $serial = 'PF123'): array
    {
        return ['blancco_data' => [
            'description' => ['document_id' => $uuid, 'date' => $date],
            'blancco_hardware_report' => ['system' => ['serial' => $serial]],
            'blancco_reimage_report' => ['reimages' => [['reimage' => [['dpk' => [['product_key' => $key]]]]]]],
        ]];
    }
}
