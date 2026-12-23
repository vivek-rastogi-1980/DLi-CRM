<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Deal;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

class ExportTest extends TestCase
{
    public function test_a_rep_cannot_export(): void
    {
        $this->actingAs($this->rep());

        $this->get('/clients/export')->assertForbidden();
        $this->get('/deals/export')->assertForbidden();
        $this->get('/clients')->assertDontSee('Export');
        $this->get('/pipeline')->assertDontSee('Export');
    }

    public function test_clients_are_exported_with_the_filters_and_as_text(): void
    {
        Client::factory()->create(['name' => '=cmd|\' /C calc\'!A0', 'company' => '@SUM(1)', 'phone' => '+91 98765 43210', 'whatsapp' => '+91 91234 56780', 'city' => '-1+1', 'source' => 'Website', 'created_at' => '2026-01-14 20:00:00']);
        Client::factory()->create(['name' => 'Filtered out', 'source' => 'Referral']);
        $this->actingAs($this->admin());

        $sheet = $this->sheet($this->get('/clients/export?source=Website')->assertOk());

        $this->assertSame(2, $sheet->getHighestDataRow());
        foreach (['A2' => '=cmd|\' /C calc\'!A0', 'B2' => '@SUM(1)', 'C2' => '+91 98765 43210', 'D2' => '+91 91234 56780', 'F2' => '-1+1'] as $cell => $text) {
            $this->assertSame($text, $sheet->getCell($cell)->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell($cell)->getDataType());
        }
        // 1:30 AM on 15 January in India.
        $this->assertSame('15/01/2026', $sheet->getCell('L2')->getFormattedValue());
    }

    public function test_deals_are_exported_with_numbers_and_dates(): void
    {
        $deal = Deal::factory()->create(['title' => '+Deal', 'value' => 1250000.5, 'expected_close_date' => '2027-01-31', 'next_action_at' => '2027-01-05 04:30:00']);
        Deal::factory()->create();

        $sheet = $this->sheet($this->actingAs($this->admin())->get("/deals/export?owner={$deal->owner_id}")->assertOk());

        $this->assertSame(2, $sheet->getHighestDataRow());
        $this->assertSame(['+Deal', DataType::TYPE_STRING], [$sheet->getCell('A2')->getValue(), $sheet->getCell('A2')->getDataType()]);
        $this->assertSame(1250000.5, $sheet->getCell('E2')->getValue());
        $this->assertSame('31/01/2027', $sheet->getCell('H2')->getFormattedValue());
        $this->assertSame('05/01/2027 10:00', $sheet->getCell('J2')->getFormattedValue());
    }

    private function sheet(TestResponse $response): Worksheet
    {
        $path = tempnam(sys_get_temp_dir(), 'export');
        file_put_contents($path, $response->streamedContent());

        return IOFactory::createReader('Xlsx')->load($path)->getActiveSheet();
    }
}
