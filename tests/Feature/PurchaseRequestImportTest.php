<?php

namespace Tests\Feature;

use App\Exports\PurchaseRequestLineImportTemplateExport;
use App\Models\Branch;
use App\Models\PurchaseRequest;
use App\Models\SparepartBranchStock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\GrantsPermissions;
use Tests\Concerns\MakesProcurementData;
use Tests\TestCase;

class PurchaseRequestImportTest extends TestCase
{
    use RefreshDatabase, GrantsPermissions, MakesProcurementData;

    protected function setUpRequester(): array
    {
        $branch = $this->makeBranch('BKS');
        $user = User::factory()->create();
        $this->grantBranch($user, $branch, 'purchase_request.create');

        return [$branch, User::find($user->id)];
    }

    protected function makeUploadedXlsx(array $rows, array $headings = ['Kode Sparepart', 'Qty Diminta'], ?callable $customize = null): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        // strictNullComparison=true so a literal 0 is written as a real zero, not an empty cell.
        $sheet->fromArray($headings, null, 'A1', true);
        $sheet->fromArray($rows, null, 'A2', true);
        if ($customize) {
            $customize($spreadsheet);
            $spreadsheet->setActiveSheetIndex(0);
        }

        $path = tempnam(sys_get_temp_dir(), 'purchase_request_import') . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'import.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    protected function import(User $user, Branch $branch, UploadedFile $file)
    {
        return $this->actingAs($user)->postJson('/purchase-requests/import-lines', [
            'branch_id' => $branch->id,
            'file' => $file,
        ]);
    }

    public function test_valid_file_returns_lines_and_saves_nothing(): void
    {
        [$branch, $user] = $this->setUpRequester();
        $a = $this->makeSparepartBranch($branch, 'OLI-01');

        $this->import($user, $branch, $this->makeUploadedXlsx([['OLI-01', 12]]))
            ->assertOk()
            ->assertExactJson(['lines' => [[
                'sparepart_branch_id' => $a->id, 'sparepart_code' => 'OLI-01', 'sparepart_name' => 'Sparepart OLI-01',
                'qty' => 12, 'available_qty' => 0, 'minimum_stock' => 10,
            ]]]);

        $this->assertSame(0, PurchaseRequest::count());
    }

    public function test_every_bad_row_is_reported_and_no_lines_are_returned(): void
    {
        [$branch, $user] = $this->setUpRequester();
        $this->makeSparepartBranch($branch, 'OK-1');
        $this->makeSparepartBranch($branch, 'NONAKTIF')->update(['is_active' => false]);
        $this->setStock($this->makeSparepartBranch($branch, 'CUKUP'), 25, 10);
        $this->setStock($this->makeSparepartBranch($branch, 'NOL'), 3, 0);
        $this->makeSparepartBranch($this->makeBranch('UTM', 'Cabang Utama'), 'ASING');

        $this->import($user, $branch, $this->makeUploadedXlsx([
            ['OK-1', 5], [null, 5], ['OK-2', null], ['OK-3', 'abc'], ['OK-4', 1.5], ['OK-5', 0],
            ['OK-6', 1000000000], ['ok-1', 2], ['ASING', 1], ['NONAKTIF', 1], ['CUKUP', 1], ['NOL', 1],
        ]))->assertStatus(422)->assertExactJson(['errors' => [
            'Baris 3: Kode sparepart harus diisi.',
            'Baris 4: Qty diminta harus diisi.',
            'Baris 5: Qty diminta harus berupa angka.',
            'Baris 6: Qty diminta harus berupa bilangan bulat, tidak boleh desimal.',
            'Baris 7: Qty diminta minimal 1.',
            'Baris 8: Qty diminta maksimal 999999999.',
            'Baris 9: Kode sparepart "ok-1" dobel (sudah ada di baris 2).',
            'Baris 10: Sparepart dengan kode "ASING" tidak ditemukan atau tidak aktif di cabang ini.',
            'Baris 11: Sparepart dengan kode "NONAKTIF" tidak ditemukan atau tidak aktif di cabang ini.',
            'Baris 12 (CUKUP): Stok tersedia 25 masih di atas stok minimal 10. Permintaan hanya untuk barang yang stok tersedianya sama dengan atau di bawah stok minimal.',
            'Baris 13 (NOL): Stok tersedia 3 belum habis. Barang dengan stok minimal 0 hanya dapat diminta saat stok tersedianya habis.',
        ]]);
    }

    public function test_numeric_codes_lowercase_codes_and_text_quantities_are_accepted(): void
    {
        [$branch, $user] = $this->setUpRequester();
        $numeric = $this->makeSparepartBranch($branch, '90915');
        $oil = $this->makeSparepartBranch($branch, 'OLI-01');

        $lines = $this->import($user, $branch, $this->makeUploadedXlsx([
            [90915, '10'], [null, null], ['oli-01', 2],
        ]))->assertOk()->json('lines');

        $this->assertSame([$numeric->id, $oil->id], array_column($lines, 'sparepart_branch_id'));
        $this->assertSame([10, 2], array_column($lines, 'qty'));
    }

    public function test_an_item_without_a_stock_row_counts_as_empty(): void
    {
        [$branch, $user] = $this->setUpRequester();
        $item = $this->makeSparepartBranch($branch, 'TANPA-STOK');
        $item->update(['minimum_stock' => 0]);
        SparepartBranchStock::where('sparepart_branch_id', $item->id)->delete();

        $this->import($user, $branch, $this->makeUploadedXlsx([['TANPA-STOK', 1]]))
            ->assertOk()->assertJsonPath('lines.0.available_qty', 0);
    }

    public function test_more_than_100_rows_is_rejected(): void
    {
        [$branch, $user] = $this->setUpRequester();
        $rows = [];
        for ($i = 1; $i <= 101; $i++) {
            $this->makeSparepartBranch($branch, 'BRG-' . $i);
            $rows[] = ['BRG-' . $i, 1];
        }

        $this->import($user, $branch, $this->makeUploadedXlsx($rows))
            ->assertStatus(422)
            ->assertExactJson(['errors' => ['Jumlah baris (101) melebihi batas maksimal 100 baris.']]);

        $lines = $this->import($user, $branch, $this->makeUploadedXlsx(array_slice($rows, 0, 100)))
            ->assertOk()->json('lines');
        $this->assertCount(100, $lines);
    }

    public function test_file_without_rows_is_rejected(): void
    {
        [$branch, $user] = $this->setUpRequester();

        $this->import($user, $branch, $this->makeUploadedXlsx([]))
            ->assertStatus(422)
            ->assertExactJson(['errors' => ['File tidak berisi baris sparepart yang bisa diimport.']]);
    }

    public function test_non_excel_and_oversized_files_are_rejected(): void
    {
        [$branch, $user] = $this->setUpRequester();

        $this->import($user, $branch, UploadedFile::fake()->create('a.pdf', 10))
            ->assertStatus(422)->assertJsonValidationErrors(['file' => 'File harus berformat xlsx atau xls.']);
        $this->import($user, $branch, UploadedFile::fake()->create('a.xlsx', 5121))
            ->assertStatus(422)->assertJsonValidationErrors(['file' => 'Ukuran file maksimal 5 MB.']);
    }

    public function test_import_is_forbidden_without_create_permission_in_that_branch(): void
    {
        [, $user] = $this->setUpRequester();
        $other = $this->makeBranch('UTM', 'Cabang Utama');

        $this->import($user, $other, $this->makeUploadedXlsx([['X', 1]]))->assertForbidden();
    }

    public function test_template_downloads_for_a_requester_with_text_code_column(): void
    {
        [, $user] = $this->setUpRequester();

        $response = $this->actingAs($user)->get('/purchase-requests/import-template');

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('template-import-permintaan-barang.xlsx', $response->headers->get('content-disposition'));

        // Open the generated file: the whole code column must be text, not only the filled rows.
        $path = tempnam(sys_get_temp_dir(), 'purchase_request_template') . '.xlsx';
        file_put_contents($path, Excel::raw(new PurchaseRequestLineImportTemplateExport(), \Maatwebsite\Excel\Excel::XLSX));
        $book = IOFactory::load($path);
        $column = $book->getActiveSheet()->getColumnDimension('A');
        $this->assertSame(
            NumberFormat::FORMAT_TEXT,
            $book->getCellXfByIndex($column->getXfIndex())->getNumberFormat()->getFormatCode()
        );
    }

    public function test_only_the_first_sheet_is_imported(): void
    {
        [$branch, $user] = $this->setUpRequester();
        $item = $this->makeSparepartBranch($branch, 'OLI-01');
        $this->makeSparepartBranch($branch, 'OLI-02');

        $file = $this->makeUploadedXlsx([['OLI-01', 3]], ['Kode Sparepart', 'Qty Diminta'], function (Spreadsheet $book) {
            $book->createSheet(); // an empty extra sheet
            $book->createSheet()->fromArray([['Kode Sparepart', 'Qty Diminta'], ['OLI-02', 9], ['bukan data', 'x']], null, 'A1');
        });

        $lines = $this->import($user, $branch, $file)->assertOk()->json('lines');

        $this->assertSame([$item->id], array_column($lines, 'sparepart_branch_id'));
    }

    public function test_text_quantities_with_separators_or_exponents_are_refused_not_reinterpreted(): void
    {
        [$branch, $user] = $this->setUpRequester();
        foreach (['A-1', 'A-2', 'A-3'] as $code) {
            $this->makeSparepartBranch($branch, $code);
        }

        $file = $this->makeUploadedXlsx([['A-1', 1], ['A-2', 1], ['A-3', 1]], ['Kode Sparepart', 'Qty Diminta'], function (Spreadsheet $book) {
            // Real text cells: a plain write would turn these strings into numbers.
            foreach (['B2' => '1.000', 'B3' => '10,5', 'B4' => '1e3'] as $cell => $text) {
                $book->getActiveSheet()->setCellValueExplicit($cell, $text, DataType::TYPE_STRING);
            }
        });

        $this->import($user, $branch, $file)->assertStatus(422)->assertExactJson(['errors' => [
            'Baris 2: Qty diminta harus ditulis tanpa titik atau koma (mis. 1000).',
            'Baris 3: Qty diminta harus ditulis tanpa titik atau koma (mis. 1000).',
            'Baris 4: Qty diminta harus berupa angka.',
        ]]);
    }

    public function test_template_is_forbidden_without_permission(): void
    {
        $this->actingAs(User::factory()->create())->get('/purchase-requests/import-template')->assertForbidden();
    }
}
