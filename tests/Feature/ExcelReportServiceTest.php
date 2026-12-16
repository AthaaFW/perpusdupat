<?php

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use App\Models\Visit;
use App\Services\ExcelReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

test('generates print-ready visit report xlsx', function () {
    $user = User::factory()->create(['nis_nip' => 'TEST001', 'role' => 'murid']);
    Visit::create([
        'user_id' => $user->id,
        'visit_date' => Carbon::today()->toDateString(),
        'purpose' => 'Membaca',
    ]);

    $service = new ExcelReportService;
    $filePath = $service->generateVisitReport();

    expect(file_exists($filePath))->toBeTrue();
    expect(filesize($filePath))->toBeGreaterThan(1000);

    unlink($filePath);
});

test('generates print-ready loan report xlsx', function () {
    $user = User::factory()->create(['nis_nip' => 'TEST002', 'role' => 'murid']);
    $category = Category::create(['code' => '800', 'name' => 'Sastra']);
    $book = Book::create([
        'category_id' => $category->id,
        'isbn' => '9780000000001',
        'title' => 'Buku Uji Excel',
        'total_stock' => 5,
        'available_stock' => 4,
    ]);

    Loan::create([
        'user_id' => $user->id,
        'book_id' => $book->id,
        'loan_date' => Carbon::today()->subDays(3)->toDateString(),
        'due_date' => Carbon::today()->addDays(4)->toDateString(),
        'status' => 'dipinjam',
    ]);

    $service = new ExcelReportService;
    $filePath = $service->generateLoanReport();

    expect(file_exists($filePath))->toBeTrue();
    expect(filesize($filePath))->toBeGreaterThan(1000);

    unlink($filePath);
});

test('generates book import template', function () {
    $service = new ExcelReportService;
    $filePath = $service->generateImportTemplate();

    expect(file_exists($filePath))->toBeTrue();
    expect(filesize($filePath))->toBeGreaterThan(1000);

    unlink($filePath);
});

test('imports books from the fixed-cell template', function () {
    Category::create(['code' => '813', 'name' => 'Sastra']);

    $service = new ExcelReportService;
    $templatePath = $service->generateImportTemplate();

    $result = $service->importBooks($templatePath);

    expect($result['imported'])->toBe(1);
    expect($result['updated'])->toBe(0);
    expect($result['failed'])->toBe(0);

    $book = Book::where('isbn', '9786020332956')->first();
    expect($book)->not->toBeNull();
    expect($book->title)->toBe('Bumi Manusia');
    expect($book->author)->toBe('Pramoedya Ananta Toer');
    expect($book->publisher)->toBe('Hasta Mitra');
    expect($book->publication_year)->toBe(2005);
    expect($book->jumlah_halaman)->toBe(535);
    expect($book->rack_location)->toBe('Rak-A1');
    expect($book->total_stock)->toBe(5);
    expect($book->available_stock)->toBe(5);
    expect($book->category->code)->toBe('813');

    unlink($templatePath);
});

test('skips blank rows and reports rows with missing title', function () {
    $service = new ExcelReportService;
    $filePath = $service->generateImportTemplate();

    $spreadsheet = IOFactory::load($filePath);
    $sheet = $spreadsheet->getSheetByName('Template Import Buku');

    // Clear the sample row, then add one valid row and one row missing a title
    foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'] as $col) {
        $sheet->setCellValue("{$col}3", null);
    }

    $sheet->setCellValue('A3', '9780000000001');
    $sheet->setCellValue('B3', 'Buku Baris Valid');
    $sheet->setCellValue('J3', 2);

    $sheet->setCellValue('A4', '9780000000002');
    $sheet->setCellValue('J4', 1);

    (new Xlsx($spreadsheet))->save($filePath);

    $result = $service->importBooks($filePath);

    expect($result['imported'])->toBe(1);
    expect($result['failed'])->toBe(1);
    expect($result['errors'][0]['row'])->toBe(4);
    expect($result['errors'][0]['message'])->toContain('tidak memiliki Judul');
    expect(Book::where('isbn', '9780000000002')->exists())->toBeFalse();

    unlink($filePath);
});

test('imports rows beyond the template sample row', function () {
    $service = new ExcelReportService;
    $filePath = $service->generateImportTemplate();

    $spreadsheet = IOFactory::load($filePath);
    $sheet = $spreadsheet->getSheetByName('Template Import Buku');

    $sheet->setCellValue('A15', '9780000000015');
    $sheet->setCellValue('B15', 'Buku Baris Kelima Belas');
    $sheet->setCellValue('J15', 1);

    (new Xlsx($spreadsheet))->save($filePath);

    $result = $service->importBooks($filePath);

    expect($result['imported'])->toBe(2);
    expect(Book::where('isbn', '9780000000015')->exists())->toBeTrue();

    unlink($filePath);
});

test('generates annual school report matching the legacy template sheets', function () {
    $category = Category::create(['code' => '800', 'name' => 'Kesusastraan']);
    $book = Book::create([
        'category_id' => $category->id,
        'isbn' => '9780000000100',
        'title' => 'Buku Laporan Tahunan',
        'total_stock' => 3,
        'available_stock' => 1,
    ]);

    $student = User::factory()->create([
        'nis_nip' => 'TEST100',
        'role' => 'murid',
        'kelas' => 'XI IPA 1',
        'angkatan' => '2024',
    ]);

    Visit::create([
        'user_id' => $student->id,
        'visit_date' => '2025-08-15',
        'purpose' => 'Membaca',
    ]);

    Loan::create([
        'user_id' => $student->id,
        'book_id' => $book->id,
        'loan_date' => '2025-08-15',
        'due_date' => '2025-08-22',
        'status' => 'dipinjam',
        'quantity' => 2,
    ]);

    // Outside the 2025/2026 school year: must be excluded
    Loan::create([
        'user_id' => $student->id,
        'book_id' => $book->id,
        'loan_date' => '2024-08-15',
        'due_date' => '2024-08-22',
        'status' => 'kembali',
        'quantity' => 5,
    ]);

    $service = new ExcelReportService;
    $filePath = $service->generateAnnualReport(2025);

    $spreadsheet = IOFactory::load($filePath);

    expect($spreadsheet->getSheetNames())->toBe([
        'data pengunjung',
        'data peminjam buku',
        'laporan keadaan buku',
        'rekapitulasi jumlah buku',
        'rekapitulasi pinjaman buku',
    ]);

    foreach ($spreadsheet->getAllSheets() as $sheet) {
        expect($sheet->getDrawingCollection())->toHaveCount(1);
    }

    $daily = $spreadsheet->getSheetByName('rekapitulasi jumlah buku');
    $logo = $daily->getDrawingCollection()->offsetGet(0);
    expect($logo->getCoordinates())->not->toBe('A1');

    $visitors = $spreadsheet->getSheetByName('data pengunjung');
    expect($visitors->getCell('A1')->getValue())->toBe('PEMERINTAH KOTA BANDUNG');
    expect($visitors->getCell('A8')->getValue())->toContain('2025/2026');
    expect($visitors->getCell('B32')->getValue())->toBe('Dra. Epon Kurniasih, M.Pd.');
    expect($visitors->getCell('B33')->getValue())->toBe('NIP. 1960 1204 198302 2 003');
    expect($visitors->getCell('E32')->getValue())->toBe('Sri Wahyuni A. Ma. Pust');
    expect($visitors->getCell('D13')->getValue())->toBe(1); // XI, Agustus
    expect($visitors->getCell('F13')->getValue())->toBe(1);

    $borrowers = $spreadsheet->getSheetByName('data peminjam buku');
    expect($borrowers->getCell('D12')->getValue())->toBe(1);
    expect($borrowers->getCell('F12')->getValue())->toBe(1);

    $bookState = $spreadsheet->getSheetByName('laporan keadaan buku');
    expect($bookState->getCell('B13')->getValue())->toBe('800 Kesusastraan');
    expect($bookState->getCell('C13')->getValue())->toBe(3);
    expect($bookState->getCell('D13')->getValue())->toBe(1);

    $daily = $spreadsheet->getSheetByName('rekapitulasi jumlah buku');
    expect($daily->getCell('Q14')->getValue())->toBe(2); // 15 Agustus
    expect($daily->getCell('AH14')->getValue())->toBe(2);

    $categoryLoans = $spreadsheet->getSheetByName('rekapitulasi pinjaman buku');
    expect($categoryLoans->getCell('D12')->getValue())->toBe(2); // Agustus
    expect($categoryLoans->getCell('O12')->getValue())->toBe(2);

    unlink($filePath);
});

test('annual report export is restricted to librarians', function () {
    $student = User::factory()->create(['nis_nip' => 'TEST101', 'role' => 'murid']);
    $this->actingAs($student)->get('/reports/annual?tahun=2025')->assertForbidden();

    $librarian = User::factory()->create(['nis_nip' => 'LIB101', 'role' => 'pustakawan']);
    $this->actingAs($librarian)
        ->get('/reports/annual?tahun=2025')
        ->assertOk()
        ->assertDownload('laporan_tahunan_2025-2026.xlsx');
});

test('adds stock when importing an existing isbn', function () {
    $category = Category::create(['code' => '813', 'name' => 'Sastra']);
    Book::create([
        'category_id' => $category->id,
        'isbn' => '9786020332956',
        'title' => 'Bumi Manusia',
        'total_stock' => 3,
        'available_stock' => 3,
    ]);

    $service = new ExcelReportService;
    $filePath = $service->generateImportTemplate();

    $result = $service->importBooks($filePath);

    expect($result['imported'])->toBe(0);
    expect($result['updated'])->toBe(1);

    $book = Book::where('isbn', '9786020332956')->first();
    expect($book->total_stock)->toBe(8);
    expect($book->available_stock)->toBe(8);

    unlink($filePath);
});
