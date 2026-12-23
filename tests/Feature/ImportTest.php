<?php

namespace Tests\Feature;

use App\Enums\ImportStatus;
use App\Models\Activity;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Import;
use App\Models\User;
use App\Services\Import\ColumnMatcher;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    // Upload

    public function test_only_real_spreadsheets_are_accepted(): void
    {
        $this->actingAs($this->rep());
        $reject = fn (UploadedFile $file) => $this->postJson('/imports', ['file' => $file])->assertJsonValidationErrors('file');

        $reject(UploadedFile::fake()->createWithContent('clients.pdf', 'x'));
        $reject(UploadedFile::fake()->createWithContent('clients.php', '<?php echo 1;'));
        $reject(UploadedFile::fake()->createWithContent('clients.xlsx', 'just text'));
        $reject(UploadedFile::fake()->createWithContent('clients.xls', '<html><table></table></html>'));
        $reject(UploadedFile::fake()->create('clients.csv', 10241, 'text/csv'));
        // A zip file that is not a workbook.
        $zip = new \ZipArchive;
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('hello.txt', 'hi');
        $zip->close();
        $reject(new UploadedFile($path, 'clients.xlsx', null, null, true));

        $this->assertDatabaseCount('imports', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_uploads_are_stored_privately_under_a_random_name(): void
    {
        $this->actingAs($this->rep());
        $import = $this->upload([['Name', 'Phone'], ['Asha', '9876543210']]);

        $this->assertMatchesRegularExpression('#^imports/[A-Za-z0-9]{40}\.xlsx$#', $import->stored_path);
        Storage::disk('local')->assertExists($import->stored_path);
        $this->assertDatabaseCount('clients', 0);
    }

    public function test_too_many_rows_are_refused(): void
    {
        config(['crm.import.max_rows' => 3]);
        $this->actingAs($this->rep());
        $import = $this->upload([['Name', 'Phone'], ['A', '9000000001'], ['B', '9000000002'], ['C', '9000000003'], ['D', '9000000004']]);

        $this->match($import)->assertSessionHasErrors('fields');
        $this->assertDatabaseCount('import_rows', 0);
    }

    public function test_the_sample_file_can_be_downloaded_and_imported(): void
    {
        $this->actingAs($this->rep());
        $content = $this->get('/imports/template')->assertOk()->streamedContent();

        $this->postJson('/imports', ['file' => UploadedFile::fake()->createWithContent('template.xlsx', $content)])->assertOk();
        $import = $this->runImport(Import::sole());

        $this->assertSame(2, $import->created);
        $this->assertSame('2026-01-15', Client::firstWhere('name', 'Asha Verma')->created_at->toDateString());
    }

    // Column matching

    public function test_columns_are_matched_by_their_heading(): void
    {
        $this->actingAs($this->rep());
        $import = $this->upload([
            ['Client Name', 'Mobile No.', 'E-mail ID', 'Firm', 'Remarks', 'Shoe size'],
            ['Asha', '9876543210', 'a@example.com', 'Verma', 'VIP', '7'],
        ]);

        $this->get("/imports/{$import->id}/columns")->assertOk()
            ->assertViewHas('mapping', [1 => 'name', 2 => 'phone', 3 => 'email', 4 => 'company', 5 => 'notes']);

        foreach (['Mobile', 'Mobile No.', 'Contact Number', 'मोबाइल', 'WHATSAPP_NO'] as $heading) {
            $this->assertSame([1 => 'phone'], app(ColumnMatcher::class)->guess([1 => $heading]), $heading);
        }
    }

    public function test_a_whatsapp_column_beside_a_phone_column_is_imported(): void
    {
        $this->assertSame([1 => 'whatsapp', 2 => 'phone'], app(ColumnMatcher::class)->guess([1 => 'WhatsApp No.', 2 => 'Mobile']));
        $this->actingAs($this->rep());

        $import = $this->runImport($this->upload([
            ['Name', 'Phone', 'WhatsApp number'],
            ['Asha', '9000000001', '9000000011'], ['Ravi', '9000000002', ''], ['Bad', '9000000003', '12'],
        ]));

        $this->assertCounts($import, created: 2, failed: 1);
        $this->assertSame('+919000000011', Client::firstWhere('name', 'Asha')->whatsapp_normalized);
        $this->assertNull(Client::firstWhere('name', 'Ravi')->whatsapp);
    }

    public function test_required_columns_must_be_matched(): void
    {
        $this->actingAs($this->rep());
        $import = $this->upload([['X', 'Y', 'Z'], ['Asha', '9876543210', 'a@example.com']]);

        $this->match($import, [1 => '', 2 => 'phone'])->assertSessionHasErrors(['fields' => 'Match a column to Name.']);
        $this->match($import, [1 => 'name'])->assertSessionHasErrors(['fields' => 'Match a column to Phone or Email.']);
        $this->match($import, [1 => 'name', 2 => 'phone', 3 => 'phone'])->assertSessionHasErrors(['fields' => 'Phone is matched to more than one column.']);
        $this->match($import, [1 => 'name', 2 => 'phone', 3 => 'owner_email'])->assertSessionHasErrors();
        $this->match($import, [1 => 'name', 2 => 'phone'])->assertRedirect("/imports/{$import->id}/preview");
    }

    public function test_the_user_chooses_a_sheet(): void
    {
        $this->actingAs($this->rep());
        $import = $this->upload([['Name', 'Phone'], ['First', '9000000001']], function (Spreadsheet $book) {
            $sheet = $book->createSheet()->setTitle('Second sheet');
            $sheet->fromArray([['Name', 'Phone'], ['Chosen', '9000000002']]);
        });

        $this->get("/imports/{$import->id}/columns")->assertSee('Second sheet')->assertSee('First');
        $this->get("/imports/{$import->id}/columns?sheet=Second+sheet")->assertSee('Chosen');
        $this->runImport($import, sheet: 'Second sheet');

        $this->assertSame('Chosen', Client::sole()->name);
    }

    // Preview

    public function test_the_preview_counts_rows_and_saves_no_clients(): void
    {
        $rep = $this->rep();
        Client::factory()->for($rep, 'owner')->create(['name' => 'Saved Already', 'phone' => '9000000001']);
        $this->actingAs($rep);
        $import = $this->upload([
            ['Name', 'Phone', 'Email'],
            ['A', '+91 90000 00001', ''],
            ['B', '9000000002', ''],
            ['C', '09000000002', ''],
            ['', '9000000003', ''],
            ['E', '', ''],
            ['F', '123', ''],
            ['G', '', 'not-an-email'],
        ]);
        $this->match($import);

        $this->get("/imports/{$import->id}/preview")->assertOk()
            ->assertViewHas('counts', fn ($counts) => $counts->all() == ['duplicate' => 2, 'valid' => 1, 'invalid' => 4])
            ->assertSee('Same phone or email as Saved Already.')
            ->assertSee('Same phone or email as row 3 in this file.')
            ->assertSee('Name is missing.');

        $this->assertDatabaseCount('clients', 1);
    }

    public function test_the_preview_shows_the_first_20_rows(): void
    {
        $this->actingAs($this->rep());
        $import = $this->upload([['Name', 'Phone'], ...array_map(fn ($n) => ["Person {$n}", 9000000000 + $n], range(1, 30))]);
        $this->match($import);

        $this->get("/imports/{$import->id}/preview")->assertViewHas('rows', fn ($rows) => $rows->count() === 20)->assertSee('First 20 of 30 rows');
    }

    // Duplicates

    public function test_duplicates_are_skipped_by_default(): void
    {
        $rep = $this->rep();
        $client = Client::factory()->for($rep, 'owner')->create(['name' => 'Old', 'phone' => '9000000001']);
        $this->actingAs($rep);

        $import = $this->runImport($this->upload([['Name', 'Phone'], ['New', '9000000001'], ['Twin', '9000000002'], ['Twin again', '9000000002']]));

        $this->assertCounts($import, created: 1, skipped: 2);
        $this->assertSame('Old', $client->fresh()->name);
    }

    public function test_updating_a_duplicate_never_erases_saved_data(): void
    {
        $rep = $this->rep();
        $client = Client::factory()->for($rep, 'owner')->create([
            'name' => 'Old', 'phone' => '9000000001', 'email' => 'old@example.com', 'city' => 'Pune', 'notes' => 'Keep me',
        ]);
        $this->actingAs($rep);

        $import = $this->runImport($this->upload([
            ['Name', 'Phone', 'Email', 'City', 'Notes'],
            ['New', '9000000001', '', 'Nashik', '  '],
        ]), ['duplicates' => 'update']);

        $this->assertCounts($import, updated: 1);
        $client->refresh();
        $this->assertSame(['New', 'old@example.com', 'Nashik', 'Keep me'], [$client->name, $client->email, $client->city, $client->notes]);
    }

    public function test_duplicates_can_be_created_anyway(): void
    {
        $rep = $this->rep();
        Client::factory()->for($rep, 'owner')->create(['phone' => '9000000001']);
        $this->actingAs($rep);

        $import = $this->runImport($this->upload([['Name', 'Phone'], ['Second', '9000000001']]), ['duplicates' => 'create']);

        $this->assertCounts($import, created: 1);
        $this->assertDatabaseCount('clients', 2);
    }

    public function test_a_rep_never_changes_or_learns_about_another_reps_client(): void
    {
        $other = Client::factory()->create(['name' => 'Hidden Name', 'phone' => '9000000001', 'city' => 'Pune']);

        foreach (['skip', 'update', 'create'] as $choice) {
            $this->actingAs($this->rep());
            $import = $this->upload([['Name', 'Phone', 'City'], ['Mine', '9000000001', 'Delhi']]);
            $this->match($import);
            $this->get("/imports/{$import->id}/preview")->assertDontSee('Hidden Name')->assertSee('Please contact the admin');
            $import = $this->runImport($import, ['duplicates' => $choice]);

            $this->assertCounts($import, skipped: 1);
            $this->get("/imports/{$import->id}")->assertDontSee('Hidden Name');
        }

        $this->assertSame('Pune', $other->fresh()->city);
        $this->assertDatabaseCount('clients', 1);
    }

    public function test_a_row_that_matches_two_clients_is_not_updated(): void
    {
        $rep = $this->rep();
        Client::factory()->for($rep, 'owner')->create(['phone' => '9000000001']);
        Client::factory()->for($rep, 'owner')->create(['email' => 'two@example.com']);
        $this->actingAs($rep);

        $import = $this->runImport($this->upload([['Name', 'Phone', 'Email'], ['X', '9000000001', 'two@example.com']]), ['duplicates' => 'update']);

        $this->assertCounts($import, skipped: 1);
    }

    // Owners

    public function test_a_reps_import_belongs_to_the_rep(): void
    {
        $rep = $this->rep();
        $this->actingAs($rep);

        $this->runImport($this->upload([['Name', 'Phone'], ['A', '9000000001']]), ['assign' => 'one', 'owner_id' => $this->rep()->id]);

        $this->assertSame($rep->id, Client::sole()->owner_id);
    }

    public function test_the_admin_can_assign_split_or_use_an_owner_column(): void
    {
        [$one, $two] = [$this->rep(['email' => 'one@example.com']), $this->rep()];
        $gone = User::factory()->inactive()->create(['email' => 'gone@example.com']);
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->runImport($this->upload([['Name', 'Phone'], ['A', '9000000001']]), ['assign' => 'one', 'owner_id' => $two->id]);
        $this->assertSame($two->id, Client::sole()->owner_id);

        // Skipped rows do not count towards an even split.
        $this->runImport($this->upload([['Name', 'Phone'], ['B', '9000000002'], ['A', '9000000001'], ['C', '9000000003'], ['D', '9000000004'], ['E', '9000000005']]), ['assign' => 'split', 'owner_ids' => [$one->id, $two->id]]);
        $this->assertSame(2, $one->clients()->count());
        $this->assertSame(3, $two->clients()->count());

        $import = $this->runImport($this->upload([
            ['Name', 'Phone', 'Owner email'],
            ['F', '9000000006', 'ONE@example.com'], ['G', '9000000007', 'nobody@example.com'], ['H', '9000000008', ''], ['I', '9000000009', 'gone@example.com'],
        ]), ['assign' => 'column']);
        $this->assertCounts($import, created: 2, failed: 2);
        $this->assertSame($one->id, Client::firstWhere('name', 'F')->owner_id);
        $this->assertSame($admin->id, Client::firstWhere('name', 'H')->owner_id);
    }

    public function test_clients_cannot_be_assigned_to_a_deactivated_user(): void
    {
        $this->actingAs($this->admin());
        $import = $this->upload([['Name', 'Phone'], ['A', '9000000001']]);
        $this->match($import);

        $this->post("/imports/{$import->id}/start", ['duplicates' => 'skip', 'assign' => 'one', 'owner_id' => User::factory()->inactive()->create()->id])->assertSessionHasErrors('owner_id');
        $this->post("/imports/{$import->id}/start", ['duplicates' => 'skip', 'assign' => 'split'])->assertSessionHasErrors('owner_ids');
        $this->post("/imports/{$import->id}/start", ['duplicates' => 'skip', 'assign' => 'column'])->assertSessionHasErrors('assign');
    }

    // Batches and bad rows

    public function test_repeating_a_batch_creates_nothing_twice(): void
    {
        config(['crm.import.batch_size' => 2]);
        $this->actingAs($this->rep());
        $import = $this->upload([['Name', 'Phone'], ...array_map(fn ($n) => ["P{$n}", 9000000000 + $n], range(1, 5))]);
        $this->match($import);
        $this->post("/imports/{$import->id}/start", ['duplicates' => 'create']);

        $this->postJson("/imports/{$import->id}/batch")->assertJson(['done' => false, 'processed' => 2, 'total' => 5]);
        $this->postJson("/imports/{$import->id}/batch")->assertJson(['done' => false, 'processed' => 4]);
        $this->postJson("/imports/{$import->id}/batch")->assertJson(['done' => true, 'processed' => 5]);
        $this->postJson("/imports/{$import->id}/batch")->assertJson(['done' => true, 'processed' => 5, 'created' => 5]);
        $this->post("/imports/{$import->id}/start", ['duplicates' => 'create']);
        $this->postJson("/imports/{$import->id}/batch");

        $this->assertDatabaseCount('clients', 5);
        $this->assertSame(ImportStatus::Completed, $import->fresh()->status);
    }

    public function test_a_batch_that_breaks_half_way_leaves_nothing_behind(): void
    {
        $this->actingAs($this->rep());
        $import = $this->upload([['Name', 'Phone'], ['A', '9000000001'], ['B', '9000000002']]);
        $this->match($import);
        $this->post("/imports/{$import->id}/start", ['duplicates' => 'create']);

        // The server stops just before the batch is finished.
        $broken = true;
        Import::updating(function () use (&$broken) {
            if ($broken) {
                throw new \RuntimeException('Connection lost');
            }
        });
        $this->postJson("/imports/{$import->id}/batch")->assertServerError();
        $this->assertDatabaseCount('clients', 0);

        $broken = false;
        $this->postJson("/imports/{$import->id}/batch")->assertJson(['done' => true, 'created' => 2]);
        $this->assertDatabaseCount('clients', 2);
        Import::flushEventListeners();
    }

    public function test_a_bad_row_does_not_stop_the_others(): void
    {
        $this->actingAs($this->rep());
        Client::creating(fn (Client $client) => $client->name === 'Explodes' ? throw new \RuntimeException('Unexpected') : null);

        $import = $this->runImport($this->upload([
            ['Name', 'Phone'], ['A', '9000000001'], ['', '9000000002'], ['Explodes', '9000000003'], ['D', '9000000004'],
        ]));
        Client::flushEventListeners();
        Client::clearBootedModels();

        $this->assertCounts($import, created: 2, failed: 2);
        $this->assertDatabaseHas('import_rows', ['row_number' => 4, 'status' => 'failed', 'error_message' => 'This row could not be saved.']);
    }

    public function test_failed_rows_can_be_downloaded_with_a_reason_and_safe_text(): void
    {
        $this->actingAs($this->rep());
        $import = $this->runImport($this->uploadCsv("Name,Phone,Notes\n=HYPERLINK(\"http://evil\"),12,@SUM(1)\nGood,9000000001,\n"));

        $file = tempnam(sys_get_temp_dir(), 'failed');
        file_put_contents($file, $this->get("/imports/{$import->id}/failed-rows")->assertOk()->streamedContent());
        $sheet = IOFactory::createReader('Xlsx')->load($file)->getActiveSheet();

        $this->assertSame(['Row', 'Reason', 'Name', 'Phone', 'Notes'], $sheet->rangeToArray('A1:E1')[0]);
        $this->assertSame(2, $sheet->getHighestDataRow());
        $this->assertStringContainsString('not a full phone number', $sheet->getCell('B2')->getValue());
        $this->assertSame('=HYPERLINK("http://evil")', $sheet->getCell('C2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('E2')->getDataType());
    }

    public function test_the_file_is_deleted_after_the_import_or_after_24_hours(): void
    {
        $this->actingAs($this->rep());
        $rows = [['Name', 'Phone'], ['A', '9000000001']];
        $finished = $this->upload($rows);
        $path = $finished->stored_path;
        $this->runImport($finished);
        Storage::disk('local')->assertMissing($path);
        $this->assertNull($finished->fresh()->stored_path);

        $abandoned = $this->upload($rows);
        $this->match($abandoned);
        $this->artisan('crm:clean-up-imports');
        Storage::disk('local')->assertExists($abandoned->stored_path);

        $this->travel(25)->hours();
        $this->artisan('crm:clean-up-imports');
        Storage::disk('local')->assertMissing($abandoned->stored_path);
        $this->assertSame(ImportStatus::Expired, $abandoned->fresh()->status);
        $this->assertSame(0, $abandoned->rows()->count());
        $this->get("/imports/{$abandoned->id}/columns")->assertRedirect('/imports');
    }

    // Permissions

    public function test_a_rep_cannot_reach_another_reps_import(): void
    {
        $this->actingAs($this->rep());
        $import = $this->runImport($this->upload([['Name', 'Phone'], ['A', '12']]));
        $pending = $this->upload([['Name', 'Phone'], ['B', '9000000002']]);

        $this->actingAs($this->rep());
        $this->get('/imports')->assertDontSee('clients.xlsx');
        $this->get("/imports/{$import->id}")->assertNotFound();
        $this->get("/imports/{$import->id}/failed-rows")->assertNotFound();
        $this->get("/imports/{$pending->id}/columns")->assertNotFound();
        $this->match($pending)->assertNotFound();
        $this->get("/imports/{$pending->id}/preview")->assertNotFound();
        $this->post("/imports/{$pending->id}/start", ['duplicates' => 'skip'])->assertNotFound();
        $this->postJson("/imports/{$pending->id}/batch")->assertNotFound();
        $this->post("/imports/{$import->id}/undo")->assertForbidden();
    }

    public function test_a_rep_cannot_undo_even_their_own_import(): void
    {
        $this->actingAs($this->rep());
        $import = $this->runImport($this->upload([['Name', 'Phone'], ['A', '9000000001']]));

        $this->get("/imports/{$import->id}")->assertDontSee('Undo this import');
        $this->post("/imports/{$import->id}/undo")->assertForbidden();
        $this->assertNotSoftDeleted(Client::sole());
    }

    // Undo

    public function test_undo_removes_created_clients_and_restores_updated_ones(): void
    {
        $rep = $this->rep();
        $existing = Client::factory()->for($rep, 'owner')->create(['name' => 'Before', 'phone' => '9000000001', 'city' => null, 'notes' => 'ज़रूरी']);
        $this->actingAs($rep);
        // Row 4 updates the client that row 3 creates.
        $import = $this->runImport($this->upload([
            ['Name', 'Phone', 'City'], ['After', '9000000001', 'Pune'], ['Fresh', '9000000002', 'Delhi'], ['Fresh again', '9000000002', 'Agra'],
        ]), ['duplicates' => 'update']);
        $this->assertCounts($import, created: 1, updated: 2);

        $admin = $this->admin();
        $this->actingAs($admin)->post("/imports/{$import->id}/undo")->assertSessionHas('success');

        $existing->refresh();
        $this->assertSame(['Before', null, 'ज़रूरी'], [$existing->name, $existing->city, $existing->notes]);
        $this->assertSame(1, Client::count());
        $this->assertSame(1, Client::onlyTrashed()->count());
        $this->assertSame(ImportStatus::Undone, $import->fresh()->status);
        $this->assertSame($admin->id, $import->fresh()->undone_by);
        $this->post("/imports/{$import->id}/undo")->assertSessionHas('error');
    }

    public function test_undo_leaves_out_and_lists_clients_that_changed_since(): void
    {
        $rep = $this->rep();
        $updated = Client::factory()->for($rep, 'owner')->create(['name' => 'Six', 'phone' => '9000000006', 'city' => 'Old city']);
        $this->actingAs($rep);
        $import = $this->runImport($this->upload([
            ['Name', 'Phone', 'City'],
            ['Edited', '9000000001', ''], ['With deal', '9000000002', ''], ['With activity', '9000000003', ''],
            ['Moved', '9000000004', ''], ['Untouched', '9000000005', ''], ['Six', '9000000006', 'New city'],
        ]), ['duplicates' => 'update']);

        $find = fn (string $name) => Client::firstWhere('name', $name);
        $find('Edited')->update(['city' => 'Surat']);
        Deal::factory()->for($find('With deal'))->create();
        Activity::factory()->for($find('With activity'))->create();
        Activity::factory()->for($updated)->create();
        $find('Moved')->forceFill(['owner_id' => $this->rep()->id])->save();

        $this->actingAs($this->admin())->post("/imports/{$import->id}/undo");

        $this->assertEqualsCanonicalizing(['Edited', 'With deal', 'With activity', 'Moved', 'Six'], Client::pluck('name')->all());
        $this->assertSame('New city', $updated->fresh()->city);
        $this->get("/imports/{$import->id}")
            ->assertSee('Left alone')->assertSee('Edited since the import.')->assertSee('A deal was added since the import.')
            ->assertSee('An activity was added since the import.')->assertDontSee('Untouched');
    }

    public function test_an_import_from_before_the_whatsapp_field_can_be_undone(): void
    {
        $this->actingAs($this->rep());
        $import = $this->runImport($this->upload([['Name', 'Phone'], ['Same', '9000000001'], ['Changed', '9000000002']]));
        foreach ($import->rows()->get() as $row) {
            $applied = $row->applied_data;
            unset($applied['client']['whatsapp'], $applied['client']['whatsapp_normalized']);
            $row->update(['applied_data' => $applied]);
        }
        Client::firstWhere('name', 'Changed')->update(['whatsapp' => '9000000012']);

        $this->actingAs($this->admin())->post("/imports/{$import->id}/undo");

        $this->assertSame(['Changed'], Client::pluck('name')->all());
    }

    public function test_activity_from_before_the_import_does_not_block_undo(): void
    {
        $rep = $this->rep();
        $client = Client::factory()->for($rep, 'owner')->create(['name' => 'Before', 'phone' => '9000000001']);
        Activity::factory()->for($client)->create();
        Deal::factory()->for($client)->create();
        $this->actingAs($rep);
        $import = $this->runImport($this->upload([['Name', 'Phone'], ['After', '9000000001']]), ['duplicates' => 'update']);

        $this->actingAs($this->admin())->post("/imports/{$import->id}/undo");

        $this->assertSame('Before', $client->fresh()->name);
    }

    // Excel cases

    public function test_phone_numbers_in_every_common_form(): void
    {
        $this->actingAs($this->rep());
        $import = $this->runImport($this->upload([['Name', 'Phone']], function (Spreadsheet $book) {
            $sheet = $book->getActiveSheet();
            $phones = [
                9876543201, 9.876543202E+9, 919876543203.0, '+91 98765 43204', '09876543205', '98765-43206', '9.876543207E+09',
            ];
            foreach ($phones as $index => $phone) {
                $sheet->setCellValue([1, $index + 2], "P{$index}");
                $sheet->setCellValueExplicit([2, $index + 2], $phone, is_string($phone) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
            }
            $sheet->getStyle('B3')->getNumberFormat()->setFormatCode('0.00E+00');
            $sheet->setCellValue('A9', 'Lost');
            $sheet->setCellValueExplicit('B9', '9.87654E+09', DataType::TYPE_STRING);
        }));

        $this->assertCounts($import, created: 7, failed: 1);
        $this->assertSame(array_map(fn ($n) => '+91987654320'.$n, range(1, 7)), Client::orderBy('phone_normalized')->pluck('phone_normalized')->all());
    }

    public function test_dates_as_serial_numbers_and_as_text(): void
    {
        $this->actingAs($this->rep());
        $import = $this->runImport($this->upload([
            ['Name', 'Phone', 'Date'], ['Formatted', '9000000001', 46037], ['Plain serial', '9000000002', 46037],
            ['Text', '9000000003', '15/01/2026'], ['Ambiguous', '9000000004', '03/02/2026'], ['Wrong', '9000000005', '02/15/2026'], ['Future', '9000000006', '01/01/2099'],
        ], fn (Spreadsheet $book) => $book->getActiveSheet()->getStyle('C2')->getNumberFormat()->setFormatCode('mm-dd-yy')));

        $this->assertCounts($import, created: 4, failed: 2);
        $dates = Client::orderBy('id')->get()->map(fn ($client) => $client->created_at->toDateString())->all();
        $this->assertSame(['2026-01-15', '2026-01-15', '2026-01-15', '2026-02-03'], $dates);
    }

    public function test_blank_rows_spaces_merged_headers_and_other_languages(): void
    {
        $this->actingAs($this->rep());
        $import = $this->runImport($this->upload([
            ['Client list 2026', '', '', ''],
            ['', '', '', ''],
            ['Name', 'Contact details', '', 'City'],
            ['', 'Mobile', 'Email', ''],
            ['  राजेश   कुमार ', ' 9000000001 ', '', "Mumbai\u{00A0}"],
            ['', '', '', ''],
            ['   ', ' ', '', ''],
            ['தமிழ் செல்வன்', '9000000002', 'T@Example.com ', 'Chennai'],
        ], function (Spreadsheet $book) {
            $sheet = $book->getActiveSheet();
            $sheet->mergeCells('A1:D1')->mergeCells('B3:C3')->mergeCells('A3:A4')->mergeCells('D3:D4');
        }));

        $this->assertCounts($import, created: 2);
        $this->assertSame(2, $import->total);
        [$first, $second] = Client::orderBy('id')->get()->all();
        $this->assertSame(['राजेश कुमार', 'Mumbai'], [$first->name, $first->city]);
        $this->assertSame(['தமிழ் செல்வன்', 't@example.com', 'Chennai'], [$second->name, $second->email, $second->city]);
        $this->assertDatabaseHas('import_rows', ['row_number' => 8]);
    }

    public function test_formulas_use_the_saved_value_and_are_never_run(): void
    {
        $this->actingAs($this->rep());
        $import = $this->upload([['Name', 'Phone'], ['x', '9000000001']], fn (Spreadsheet $book) => $book->getActiveSheet()->setCellValue('A2', '=CONCATENATE("Computed"," now")'));

        // Change only the saved result, so that running the formula would give something else.
        $zip = new \ZipArchive;
        $zip->open(Storage::disk('local')->path($import->stored_path));
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('<v>Computed now</v>', $xml);
        $zip->addFromString('xl/worksheets/sheet1.xml', str_replace('<v>Computed now</v>', '<v>Saved value</v>', $xml));
        $zip->close();

        $this->runImport($import);

        $this->assertSame('Saved value', Client::sole()->name);
    }

    public function test_xls_and_csv_files(): void
    {
        $this->actingAs($this->rep());
        $this->runImport($this->upload([['Name', 'Mobile', 'Date'], ['From xls', 9000000001, 46037]], fn ($book) => $book->getActiveSheet()->getStyle('C2')->getNumberFormat()->setFormatCode('dd/mm/yyyy'), extension: 'xls'));
        $this->assertSame('+919000000001', Client::sole()->phone_normalized);
        $this->assertSame('2026-01-15', Client::sole()->created_at->toDateString());

        $this->runImport($this->uploadCsv("\xEF\xBB\xBFName;Mobile;City\nसुनीता;09000000002;Pune\n"));
        $this->assertSame('+919000000002', Client::firstWhere('name', 'सुनीता')->phone_normalized);

        $this->runImport($this->uploadCsv(mb_convert_encoding("Name,Mobile\nJosé,9000000003\n", 'Windows-1252', 'UTF-8')));
        $this->assertNotNull(Client::firstWhere('name', 'José'));

        $this->runImport($this->uploadCsv("Name,Mobile\n=1+1,9000000004\n"));
        $this->assertNotNull(Client::firstWhere('name', '=1+1'));
    }

    public function test_an_empty_sheet_gives_a_clear_message(): void
    {
        $this->actingAs($this->rep());
        $import = $this->upload([['Name', 'Phone']]);

        $this->get("/imports/{$import->id}/columns")->assertOk()->assertSee('no rows below them');
    }

    // Helpers

    private function upload(array $rows, ?Closure $change = null, string $extension = 'xlsx'): Import
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                if ($value !== '') {
                    $sheet->setCellValueExplicit([$columnIndex + 1, $rowIndex + 1], $value, is_string($value) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
                }
            }
        }
        if ($change) {
            $change($book);
        }

        $path = tempnam(sys_get_temp_dir(), 'import');
        $writer = $extension === 'xls' ? new Xls($book) : new Xlsx($book);
        $writer->save($path);

        return $this->send(new UploadedFile($path, "clients.{$extension}", null, null, true));
    }

    private function uploadCsv(string $content): Import
    {
        return $this->send(UploadedFile::fake()->createWithContent('clients.csv', $content));
    }

    private function send(UploadedFile $file): Import
    {
        $this->postJson('/imports', ['file' => $file])->assertOk();

        return Import::latest('id')->first();
    }

    /** Submits the column step. Without fields, the suggested matches are used. */
    private function match(Import $import, ?array $fields = null, ?string $sheet = null): TestResponse
    {
        if ($fields === null) {
            $page = $this->get("/imports/{$import->id}/columns".($sheet ? '?sheet='.urlencode($sheet) : ''));
            $fields = $page->isOk() ? $page->viewData('mapping') : [1 => 'name'];
        }

        return $this->post("/imports/{$import->id}/columns", ['sheet' => $sheet ?? 'Worksheet', 'fields' => $fields]);
    }

    private function runImport(Import $import, array $options = [], ?string $sheet = null): Import
    {
        if ($import->fresh()->status === ImportStatus::Uploaded) {
            $this->match($import, sheet: $sheet)->assertSessionHasNoErrors()->assertRedirect("/imports/{$import->id}/preview");
        }
        $this->post("/imports/{$import->id}/start", $options + ['duplicates' => 'skip', 'assign' => 'one', 'owner_id' => auth()->id()])->assertSessionHasNoErrors()->assertRedirect();
        while (! $this->postJson("/imports/{$import->id}/batch")->assertOk()->json('done')) {
            // Keep going until every row is handled.
        }

        return $import->fresh();
    }

    private function assertCounts(Import $import, int $created = 0, int $updated = 0, int $skipped = 0, int $failed = 0): void
    {
        $this->assertSame(
            compact('created', 'updated', 'skipped', 'failed'),
            $import->only(['created', 'updated', 'skipped', 'failed']),
            json_encode(DB::table('import_rows')->where('import_id', $import->id)->pluck('error_message', 'row_number')),
        );
    }
}
