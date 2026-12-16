<?php

namespace App\Services;

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Drawing as SharedDrawing;
use PhpOffice\PhpSpreadsheet\Shared\Font as SharedFont;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Font as CellFont;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ExcelReportService
{
    /**
     * Fixed-cell layout of the book import template.
     *
     * Every field maps to one column, and rows first_data_row..last_data_row
     * hold one book each. Example: book title is B(first_data_row):B(last_data_row).
     * A null last_data_row reads up to the last used row of the sheet.
     *
     * @var array{first_data_row: int, last_data_row: int|null, columns: array<string, string>}
     */
    private const IMPORT_LAYOUT = [
        'first_data_row' => 3,
        'last_data_row' => null,
        'columns' => [
            'isbn' => 'A',
            'title' => 'B',
            'author' => 'C',
            'publisher' => 'D',
            'publication_year' => 'E',
            'jumlah_halaman' => 'F',
            'category_code' => 'G',
            'rack_location' => 'H',
            'sinopsis' => 'I',
            'quantity' => 'J',
        ],
    ];

    private const HEADMASTER_NAME = 'Lia Aprilina, S.Pd.,M.Pd';

    private const HEADMASTER_NIP = 'NIP.19690407 199512 2001';

    private const LIBRARIAN_NAME = 'Sri Wahyuni, S.I.Pust.';

    /**
     * Generate print-ready visit report (A4 Landscape/Portrait fit).
     */
    public function generateVisitReport(?string $startDate = null, ?string $endDate = null): string
    {
        $startDate = $startDate ?: Carbon::now()->startOfMonth()->toDateString();
        $endDate = $endDate ?: Carbon::now()->toDateString();

        $visits = Visit::with('user')
            ->dateRange($startDate, $endDate)
            ->orderBy('visit_date', 'asc')
            ->orderBy('created_at', 'asc')
            ->get();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Laporan Kunjungan');

        // Page setup for printing
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT);
        $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
        $sheet->getPageSetup()->setFitToPage(true);
        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(0);
        $sheet->getPageMargins()->setTop(0.5);
        $sheet->getPageMargins()->setRight(0.5);
        $sheet->getPageMargins()->setLeft(0.5);
        $sheet->getPageMargins()->setBottom(0.5);

        // Header: Kop Sekolah
        $sheet->mergeCells('A1:G1');
        $sheet->setCellValue('A1', 'PEMERINTAH DAERAH PROVINSI - DINAS PENDIDIKAN');
        $sheet->getStyle('A1')->getFont()->setSize(12)->setBold(true);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells('A2:G2');
        $sheet->setCellValue('A2', 'PERPUSTAKAAN DIGITAL SMAN / SMKN DUPAT');
        $sheet->getStyle('A2')->getFont()->setSize(14)->setBold(true);
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells('A3:G3');
        $sheet->setCellValue('A3', 'Alamat: Jl. Pendidikan No. 4, Jaringan LAN Terpadu | Telp: (021) 8876543');
        $sheet->getStyle('A3')->getFont()->setSize(9)->setItalic(true);
        $sheet->getStyle('A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Divider border
        $sheet->getStyle('A3:G3')->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE);

        // Report Title
        $sheet->mergeCells('A5:G5');
        $sheet->setCellValue('A5', 'LAPORAN REKAPITULASI KUNJUNGAN PERPUSTAKAAN');
        $sheet->getStyle('A5')->getFont()->setSize(12)->setBold(true);
        $sheet->getStyle('A5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells('A6:G6');
        $periodeStr = Carbon::parse($startDate)->translatedFormat('d F Y').' s/d '.Carbon::parse($endDate)->translatedFormat('d F Y');
        $sheet->setCellValue('A6', "Periode: {$periodeStr}");
        $sheet->getStyle('A6')->getFont()->setSize(10);
        $sheet->getStyle('A6')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Table Header
        $headers = ['No', 'Tanggal', 'NISN / NIP', 'Nama Pengunjung', 'Peran', 'Tujuan', 'Catatan'];
        $row = 8;
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G'];

        foreach ($headers as $index => $header) {
            $col = $cols[$index];
            $sheet->setCellValue("{$col}{$row}", $header);
        }

        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1E3A8A'], // Deep Blue
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '000000'],
                ],
            ],
        ];
        $sheet->getStyle("A{$row}:G{$row}")->applyFromArray($headerStyle);
        $sheet->getRowDimension($row)->setRowHeight(24);

        // Content Table Rows
        $row++;
        $no = 1;
        $startDataRow = $row;

        foreach ($visits as $visit) {
            $sheet->setCellValue("A{$row}", $no);
            $sheet->setCellValue("B{$row}", Carbon::parse($visit->visit_date)->format('d/m/Y'));
            $sheet->setCellValueExplicit("C{$row}", (string) ($visit->user?->nis_nip ?? '-'), DataType::TYPE_STRING);
            $sheet->setCellValue("D{$row}", $visit->user?->name ?? 'Tamu');
            $sheet->setCellValue("E{$row}", ucfirst($visit->user?->role ?? '-'));
            $sheet->setCellValue("F{$row}", $visit->purpose);
            $sheet->setCellValue("G{$row}", $visit->notes ?? '-');

            // Zebra styling
            if ($no % 2 === 0) {
                $sheet->getStyle("A{$row}:G{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F8FAFC');
            }

            $row++;
            $no++;
        }

        $endDataRow = max($row - 1, $startDataRow);

        // Borders and alignment for data cells
        $dataBorderStyle = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'CBD5E1'],
                ],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ];
        $sheet->getStyle("A{$startDataRow}:G{$endDataRow}")->applyFromArray($dataBorderStyle);
        $sheet->getStyle("A{$startDataRow}:A{$endDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("B{$startDataRow}:B{$endDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("C{$startDataRow}:C{$endDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("E{$startDataRow}:E{$endDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Total Row
        $sheet->mergeCells("A{$row}:E{$row}");
        $sheet->setCellValue("A{$row}", 'TOTAL KUNJUNGAN');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->setCellValue("F{$row}", count($visits).' Siswa/Pengunjung');
        $sheet->getStyle("F{$row}")->getFont()->setBold(true);
        $sheet->getStyle("F{$row}:G{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("A{$row}:G{$row}")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '000000'],
                ],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E2E8F0'],
            ],
        ]);

        $row += 3;

        // Footer: Signatures
        $reportDateStr = Carbon::now()->translatedFormat('d F Y');
        $sheet->setCellValue("B{$row}", 'Mengetahui,');
        $sheet->setCellValue("F{$row}", "Ditetapkan di: Sekolah\nPada tanggal: {$reportDateStr}");
        $row++;
        $sheet->setCellValue("B{$row}", 'Kepala Sekolah,');
        $sheet->setCellValue("F{$row}", 'Kepala Perpustakaan,');

        $row += 4;
        $sheet->setCellValue("B{$row}", '_________________________');
        $sheet->setCellValue("F{$row}", '_________________________');
        $row++;
        $sheet->setCellValue("B{$row}", 'NIP. ....................................');
        $sheet->setCellValue("F{$row}", 'NIP. ....................................');

        $sheet->getStyle('B'.($row - 6).":B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('F'.($row - 6).":F{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Auto width
        foreach ($cols as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $tempPath = storage_path('app/temp_laporan_kunjungan_'.uniqid().'.xlsx');
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        return $tempPath;
    }

    /**
     * Generate print-ready loan report (A4 Landscape fit).
     */
    public function generateLoanReport(?string $status = null, ?string $startDate = null, ?string $endDate = null): string
    {
        $startDate = $startDate ?: Carbon::now()->startOfMonth()->toDateString();
        $endDate = $endDate ?: Carbon::now()->toDateString();

        $query = Loan::with(['user', 'book'])
            ->whereDate('loan_date', '>=', $startDate)
            ->whereDate('loan_date', '<=', $endDate);

        if ($status && $status !== 'semua') {
            $query->where('status', $status);
        }

        $loans = $query->orderBy('loan_date', 'asc')->get();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Laporan Peminjaman');

        // Page setup for printing
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
        $sheet->getPageSetup()->setFitToPage(true);
        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(0);
        $sheet->getPageMargins()->setTop(0.5);
        $sheet->getPageMargins()->setRight(0.5);
        $sheet->getPageMargins()->setLeft(0.5);
        $sheet->getPageMargins()->setBottom(0.5);

        // Header: Kop Sekolah
        $sheet->mergeCells('A1:J1');
        $sheet->setCellValue('A1', 'PEMERINTAH DAERAH PROVINSI - DINAS PENDIDIKAN');
        $sheet->getStyle('A1')->getFont()->setSize(12)->setBold(true);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells('A2:J2');
        $sheet->setCellValue('A2', 'PERPUSTAKAAN DIGITAL SMAN / SMKN DUPAT');
        $sheet->getStyle('A2')->getFont()->setSize(14)->setBold(true);
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells('A3:J3');
        $sheet->setCellValue('A3', 'Alamat: Jl. Pendidikan No. 4, Jaringan LAN Terpadu | Telp: (021) 8876543');
        $sheet->getStyle('A3')->getFont()->setSize(9)->setItalic(true);
        $sheet->getStyle('A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Divider
        $sheet->getStyle('A3:J3')->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE);

        // Report Title
        $sheet->mergeCells('A5:J5');
        $sheet->setCellValue('A5', 'LAPORAN SIRKULASI & PEMINJAMAN BUKU');
        $sheet->getStyle('A5')->getFont()->setSize(12)->setBold(true);
        $sheet->getStyle('A5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->mergeCells('A6:J6');
        $periodeStr = Carbon::parse($startDate)->translatedFormat('d F Y').' s/d '.Carbon::parse($endDate)->translatedFormat('d F Y');
        $statusStr = $status ? ' | Status: '.strtoupper(str_replace('_', ' ', $status)) : '';
        $sheet->setCellValue('A6', "Periode: {$periodeStr}{$statusStr}");
        $sheet->getStyle('A6')->getFont()->setSize(10);
        $sheet->getStyle('A6')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Table Header (A - J)
        $headers = ['No', 'ID Pinjam', 'NISN', 'Nama Peminjam', 'Judul Buku', 'ISBN', 'Tgl Pinjam', 'Jatuh Tempo', 'Tgl Kembali', 'Status'];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'];
        $row = 8;

        foreach ($headers as $index => $header) {
            $col = $cols[$index];
            $sheet->setCellValue("{$col}{$row}", $header);
        }

        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '0F766E'], // Deep Teal
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '000000'],
                ],
            ],
        ];
        $sheet->getStyle("A{$row}:J{$row}")->applyFromArray($headerStyle);
        $sheet->getRowDimension($row)->setRowHeight(24);

        // Data Rows
        $row++;
        $no = 1;
        $startDataRow = $row;

        foreach ($loans as $loan) {

            $sheet->setCellValue("A{$row}", $no);
            $sheet->setCellValue("B{$row}", '#LN-'.str_pad($loan->id, 5, '0', STR_PAD_LEFT));
            $sheet->setCellValueExplicit("C{$row}", (string) ($loan->user?->nis_nip ?? '-'), DataType::TYPE_STRING);
            $sheet->setCellValue("D{$row}", $loan->user?->name ?? '-');
            $sheet->setCellValue("E{$row}", $loan->book?->title ?? '-');
            $sheet->setCellValueExplicit("F{$row}", (string) ($loan->book?->isbn ?? '-'), DataType::TYPE_STRING);
            $sheet->setCellValue("G{$row}", Carbon::parse($loan->loan_date)->format('d/m/Y'));
            $sheet->setCellValue("H{$row}", Carbon::parse($loan->due_date)->format('d/m/Y'));
            $sheet->setCellValue("I{$row}", $loan->return_date ? Carbon::parse($loan->return_date)->format('d/m/Y') : '-');
            $sheet->setCellValue("J{$row}", strtoupper(str_replace('_', ' ', $loan->status)));

            if ($no % 2 === 0) {
                $sheet->getStyle("A{$row}:J{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F8FAFC');
            }

            $row++;
            $no++;
        }

        $endDataRow = max($row - 1, $startDataRow);

        // Data styling
        $dataBorderStyle = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'CBD5E1'],
                ],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ];
        $sheet->getStyle("A{$startDataRow}:J{$endDataRow}")->applyFromArray($dataBorderStyle);
        $sheet->getStyle("A{$startDataRow}:C{$endDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("F{$startDataRow}:J{$endDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Spacing 2 row kosong setelah tabel sebelum tanda tangan
        $row += 3;

        // Footer signatures
        $reportDateStr = Carbon::now()->translatedFormat('d F Y');
        $sheet->setCellValue("C{$row}", 'Mengetahui,');
        $sheet->setCellValue("I{$row}", "Ditetapkan di: Sekolah\nPada tanggal: {$reportDateStr}");
        $row++;
        $sheet->setCellValue("C{$row}", 'Kepala Sekolah,');
        $sheet->setCellValue("I{$row}", 'Kepala Perpustakaan,');

        $row += 4;
        $sheet->setCellValue("C{$row}", '_________________________');
        $sheet->setCellValue("I{$row}", '_________________________');
        $row++;
        $sheet->setCellValue("C{$row}", 'NIP. ....................................');
        $sheet->setCellValue("I{$row}", 'NIP. ....................................');

        $sheet->getStyle('C'.($row - 6).":C{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('I'.($row - 6).":I{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Auto width
        foreach ($cols as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $tempPath = storage_path('app/temp_laporan_peminjaman_'.uniqid().'.xlsx');
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        return $tempPath;
    }

    /**
     * Generate the school's annual report workbook for one school year.
     * Mirrors the five report sheets of the legacy template:
     * data pengunjung, data peminjam buku, laporan keadaan buku,
     * rekapitulasi jumlah buku, and rekapitulasi pinjaman buku.
     */
    public function generateAnnualReport(int $startYear): string
    {
        $startDate = Carbon::create($startYear, 7, 1)->startOfDay();
        $endDate = Carbon::create($startYear + 1, 6, 30)->endOfDay();
        $schoolYear = $startYear.'/'.($startYear + 1);

        $visits = Visit::with('user:id,kelas,angkatan,role')
            ->whereBetween('visit_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->get();

        $loans = Loan::with(['user:id,kelas,angkatan,role', 'book:id,category_id'])
            ->whereIn('status', ['dipinjam', 'terlambat', 'kembali'])
            ->whereBetween('loan_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->get();

        $visitorCounts = array_fill(0, 12, [1 => 0, 2 => 0, 3 => 0]);
        foreach ($visits as $visit) {
            $level = $this->classLevel($visit->user, $startYear);

            if ($level !== null) {
                $visitorCounts[$this->schoolMonthIndex($visit->visit_date)][$level]++;
            }
        }

        $borrowers = array_fill(0, 12, []);
        $dailyBookCounts = array_fill(0, 12, array_fill(1, 31, 0));
        $categoryMonthlyCounts = [];

        foreach ($loans as $loan) {
            $quantity = max(1, (int) $loan->quantity);
            $monthIndex = $this->schoolMonthIndex($loan->loan_date);

            $level = $this->classLevel($loan->user, $startYear);
            if ($level !== null) {
                $borrowers[$monthIndex][$level][$loan->user_id] = true;
            }

            $dailyBookCounts[$monthIndex][(int) $loan->loan_date->format('j')] += $quantity;

            $categoryId = $loan->book?->category_id;
            if ($categoryId !== null) {
                $categoryMonthlyCounts[$categoryId][$monthIndex] = ($categoryMonthlyCounts[$categoryId][$monthIndex] ?? 0) + $quantity;
            }
        }

        $bookStats = Book::query()
            ->selectRaw('category_id, COUNT(*) as title_count, COALESCE(SUM(total_stock), 0) as total_copies')
            ->groupBy('category_id')
            ->get()
            ->keyBy('category_id');

        $categories = Category::orderBy('code')->get(['id', 'code', 'name']);

        $spreadsheet = new Spreadsheet;
        $months = ['Juli', 'Agustus', 'September', 'Oktober', 'Nopember', 'Desember', 'Januari', 'Pebruari', 'Maret', 'April', 'Mei', 'Juni'];

        $this->writeVisitorSheet($spreadsheet->getActiveSheet(), $schoolYear, $months, $visitorCounts);
        $this->writeBorrowerSheet($spreadsheet->createSheet(), $schoolYear, $months, $borrowers);
        $this->writeBookStateSheet($spreadsheet->createSheet(), $schoolYear, $categories, $bookStats);
        $this->writeDailyLoanSheet($spreadsheet->createSheet(), $schoolYear, $months, $dailyBookCounts);
        $this->writeCategoryLoanSheet($spreadsheet->createSheet(), $schoolYear, $months, $categories, $categoryMonthlyCounts);

        $spreadsheet->setActiveSheetIndex(0);

        $tempPath = storage_path('app/temp_laporan_tahunan_'.uniqid().'.xlsx');
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        return $tempPath;
    }

    /**
     * Write the "data pengunjung" sheet: monthly visits per class level.
     *
     * @param  array<int, array<int, int>>  $visitorCounts
     * @param  list<string>  $months
     */
    private function writeVisitorSheet(Worksheet $sheet, string $schoolYear, array $months, array $visitorCounts): void
    {
        $sheet->setTitle('data pengunjung');
        $this->setColumnWidths($sheet, ['A' => 8, 'B' => 22, 'C' => 10, 'D' => 10, 'E' => 10, 'F' => 12]);
        $this->writeSchoolHeader($sheet, 'F');

        $this->writeCenteredTitle($sheet, 'A7:F7', 'DATA PENGUNJUNG', 12, true);
        $this->writeCenteredTitle($sheet, 'A8:F8', 'PERPUSTAKAAN TAHUN PELAJARAN '.$schoolYear, 10, false);

        $sheet->mergeCells('A10:A11');
        $sheet->mergeCells('B10:B11');
        $sheet->mergeCells('C10:E10');
        $sheet->mergeCells('F10:F11');
        $sheet->setCellValue('A10', 'No.Urut');
        $sheet->setCellValue('B10', 'BULAN');
        $sheet->setCellValue('C10', 'KELAS');
        $sheet->setCellValue('F10', 'Jumlah');
        $sheet->setCellValue('C11', 'X');
        $sheet->setCellValue('D11', 'XI');
        $sheet->setCellValue('E11', 'XII');
        $this->styleTableHeader($sheet, 'A10:F11');

        $row = 12;
        foreach ($months as $index => $month) {
            $counts = $visitorCounts[$index];
            $sheet->setCellValue("A{$row}", $index + 1);
            $sheet->setCellValue("B{$row}", $month);
            $sheet->setCellValue("C{$row}", $counts[1]);
            $sheet->setCellValue("D{$row}", $counts[2]);
            $sheet->setCellValue("E{$row}", $counts[3]);
            $sheet->setCellValue("F{$row}", array_sum($counts));
            $row++;
        }

        $sheet->mergeCells("A{$row}:B{$row}");
        $sheet->setCellValue("A{$row}", 'JUMLAH');
        $sheet->setCellValue("C{$row}", array_sum(array_column($visitorCounts, 1)));
        $sheet->setCellValue("D{$row}", array_sum(array_column($visitorCounts, 2)));
        $sheet->setCellValue("E{$row}", array_sum(array_column($visitorCounts, 3)));
        $sheet->setCellValue("F{$row}", array_sum(array_map('array_sum', $visitorCounts)));

        $lastDataRow = $row;
        $this->styleTableBody($sheet, 'A12:F'.$lastDataRow, ['A', 'C', 'D', 'E', 'F']);
        $this->styleTotalsRow($sheet, "A{$lastDataRow}:F{$lastDataRow}");

        $this->writeSignatureBlock($sheet, 'B', 'E', $lastDataRow + 3);
    }

    /**
     * Write the "data peminjam buku" sheet: monthly distinct borrowers per class level.
     *
     * @param  array<int, array<int, array<int, bool>>>  $borrowers
     * @param  list<string>  $months
     */
    private function writeBorrowerSheet(Worksheet $sheet, string $schoolYear, array $months, array $borrowers): void
    {
        $sheet->setTitle('data peminjam buku');
        $this->setColumnWidths($sheet, ['A' => 8, 'B' => 22, 'C' => 10, 'D' => 10, 'E' => 10, 'F' => 10, 'G' => 10]);
        $this->writeSchoolHeader($sheet, 'G');

        $this->writeCenteredTitle($sheet, 'A6:G6', 'DATA PEMINJAM BUKU', 12, true);
        $this->writeCenteredTitle($sheet, 'A7:G7', 'PERPUSTAKAAN TAHUN PELAJARAN '.$schoolYear, 10, false);

        $sheet->mergeCells('A9:A10');
        $sheet->mergeCells('B9:B10');
        $sheet->mergeCells('C9:E9');
        $sheet->mergeCells('F9:G10');
        $sheet->setCellValue('A9', 'No.Urut');
        $sheet->setCellValue('B9', 'BULAN');
        $sheet->setCellValue('C9', 'KELAS');
        $sheet->setCellValue('F9', 'Jumlah');
        $sheet->setCellValue('C10', 'X');
        $sheet->setCellValue('D10', 'XI');
        $sheet->setCellValue('E10', 'XII');
        $this->styleTableHeader($sheet, 'A9:G10');

        $row = 11;
        foreach ($months as $index => $month) {
            $counts = [1 => count($borrowers[$index][1] ?? []), 2 => count($borrowers[$index][2] ?? []), 3 => count($borrowers[$index][3] ?? [])];
            $sheet->setCellValue("A{$row}", $index + 1);
            $sheet->setCellValue("B{$row}", $month);
            $sheet->setCellValue("C{$row}", $counts[1]);
            $sheet->setCellValue("D{$row}", $counts[2]);
            $sheet->setCellValue("E{$row}", $counts[3]);
            $sheet->setCellValue("F{$row}", array_sum($counts));
            $row++;
        }

        $totals = [1 => 0, 2 => 0, 3 => 0];
        foreach ($borrowers as $month) {
            foreach ([1, 2, 3] as $level) {
                $totals[$level] += count($month[$level] ?? []);
            }
        }

        $sheet->mergeCells("A{$row}:B{$row}");
        $sheet->setCellValue("A{$row}", 'JUMLAH');
        $sheet->setCellValue("C{$row}", $totals[1]);
        $sheet->setCellValue("D{$row}", $totals[2]);
        $sheet->setCellValue("E{$row}", $totals[3]);
        $sheet->setCellValue("F{$row}", array_sum($totals));

        $lastDataRow = $row;
        $this->styleTableBody($sheet, 'A11:G'.$lastDataRow, ['A', 'C', 'D', 'E', 'F', 'G']);
        $this->styleTotalsRow($sheet, "A{$lastDataRow}:G{$lastDataRow}");

        $this->writeSignatureBlock($sheet, 'B', 'F', $lastDataRow + 3);
    }

    /**
     * Write the "laporan keadaan buku" sheet: copies and titles per category.
     *
     * @param  Collection<int, Category>  $categories
     * @param  Collection<int, object>  $bookStats
     */
    private function writeBookStateSheet(Worksheet $sheet, string $schoolYear, $categories, $bookStats): void
    {
        $sheet->setTitle('laporan keadaan buku');
        $this->setColumnWidths($sheet, ['A' => 9, 'B' => 30, 'C' => 10, 'D' => 9, 'E' => 9, 'F' => 11, 'G' => 10, 'H' => 9, 'I' => 11, 'J' => 10]);
        $this->writeSchoolHeader($sheet, 'J');

        $sheet->setCellValue('A6', 'Lampiran I');
        $this->writeCenteredTitle($sheet, 'A7:J7', 'LAPORAN KEADAAN BUKU DAN', 12, true);
        $this->writeCenteredTitle($sheet, 'A8:J8', 'BAHAN PUSTAKA LAIN', 12, true);
        $this->writeCenteredTitle($sheet, 'A9:J9', 'Tahun Pelajaran : '.$schoolYear, 10, false);

        $sheet->mergeCells('A11:A12');
        $sheet->mergeCells('B11:B12');
        $sheet->mergeCells('C11:F11');
        $sheet->mergeCells('G11:I11');
        $sheet->mergeCells('J11:J12');
        $sheet->setCellValue('A11', 'No.Urut');
        $sheet->setCellValue('B11', 'GOLONGAN BUKU');
        $sheet->setCellValue('C11', 'Buku Perpustakaan');
        $sheet->setCellValue('G11', 'Buku Paket');
        $sheet->setCellValue('J11', 'Ket.');

        $sheet->setCellValue('C12', 'Jumlah');
        $sheet->setCellValue('D12', 'Judul');
        $sheet->setCellValue('E12', 'hibah');
        $sheet->setCellValue('F12', 'Yang baik');
        $sheet->setCellValue('G12', 'Jumlah');
        $sheet->setCellValue('H12', 'hibah');
        $sheet->setCellValue('I12', 'Yang baik');
        $this->styleTableHeader($sheet, 'A11:J12');

        $row = 13;
        $totals = ['copies' => 0, 'titles' => 0];

        foreach ($categories as $category) {
            $stats = $bookStats->get($category->id);
            $copies = (int) ($stats->total_copies ?? 0);
            $titles = (int) ($stats->title_count ?? 0);
            $totals['copies'] += $copies;
            $totals['titles'] += $titles;

            $sheet->setCellValue("A{$row}", $row - 12);
            $sheet->setCellValue("B{$row}", trim($category->code.' '.$category->name));
            $sheet->setCellValue("C{$row}", $copies);
            $sheet->setCellValue("D{$row}", $titles);
            $sheet->setCellValue("E{$row}", 0);
            $sheet->setCellValue("F{$row}", $copies);
            $sheet->setCellValue("G{$row}", 0);
            $sheet->setCellValue("H{$row}", 0);
            $sheet->setCellValue("I{$row}", 0);
            $row++;
        }

        $sheet->mergeCells("A{$row}:B{$row}");
        $sheet->setCellValue("A{$row}", 'JUMLAH');
        $sheet->setCellValue("C{$row}", $totals['copies']);
        $sheet->setCellValue("D{$row}", $totals['titles']);
        $sheet->setCellValue("F{$row}", $totals['copies']);

        $lastDataRow = $row;
        $this->styleTableBody($sheet, 'A13:J'.$lastDataRow, ['A', 'C', 'D', 'E', 'F', 'G', 'H', 'I']);
        $this->styleTotalsRow($sheet, "A{$lastDataRow}:J{$lastDataRow}");

        $this->writeSignatureBlock($sheet, 'B', 'H', $lastDataRow + 3);
    }

    /**
     * Write the "rekapitulasi jumlah buku" sheet: daily books borrowed per month.
     *
     * @param  array<int, array<int, int>>  $dailyBookCounts
     * @param  list<string>  $months
     */
    private function writeDailyLoanSheet(Worksheet $sheet, string $schoolYear, array $months, array $dailyBookCounts): void
    {
        $sheet->setTitle('rekapitulasi jumlah buku');
        $widths = ['A' => 7, 'B' => 15, 'AH' => 11];
        for ($day = 1; $day <= 31; $day++) {
            $widths[Coordinate::stringFromColumnIndex($day + 2)] = 4.7;
        }
        $this->setColumnWidths($sheet, $widths);
        $this->writeSchoolHeader($sheet, 'AI');

        $this->writeCenteredTitle($sheet, 'A6:AI6', 'REKAPITULASI JUMLAH BUKU YANG DIPINJAM', 12, true);
        $this->writeCenteredTitle($sheet, 'A7:AI7', 'PERPUSTAKAAN SMA NEGERI 24 BANDUNG', 11, true);
        $sheet->mergeCells('B8:AI8');
        $sheet->setCellValue('B8', 'Tahun Pelajaran : '.$schoolYear);
        $sheet->setCellValue('B9', 'Lampiran IV');

        $sheet->mergeCells('A11:A12');
        $sheet->mergeCells('B11:B12');
        $sheet->mergeCells('C11:AG11');
        $sheet->mergeCells('AH11:AH12');
        $sheet->setCellValue('A11', 'No.Urut');
        $sheet->setCellValue('B11', 'BULAN');
        $sheet->setCellValue('C11', 'T A N G G A L');
        $sheet->setCellValue('AH11', 'JUMLAH');

        for ($day = 1; $day <= 31; $day++) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($day + 2).'12', $day);
        }
        $this->styleTableHeader($sheet, 'A11:AH12');

        $row = 13;
        foreach ($months as $index => $month) {
            $sheet->setCellValue("A{$row}", $index + 1);
            $sheet->setCellValue("B{$row}", $month);
            $monthTotal = 0;

            for ($day = 1; $day <= 31; $day++) {
                $count = $dailyBookCounts[$index][$day] ?? 0;
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($day + 2).$row, $count);
                $monthTotal += $count;
            }

            $sheet->setCellValue("AH{$row}", $monthTotal);
            $row++;
        }

        $grandTotal = 0;
        $dayTotals = array_fill(1, 31, 0);
        foreach ($dailyBookCounts as $monthCounts) {
            for ($day = 1; $day <= 31; $day++) {
                $dayTotals[$day] += $monthCounts[$day] ?? 0;
            }
        }

        $sheet->mergeCells("A{$row}:B{$row}");
        $sheet->setCellValue("A{$row}", 'JUMLAH');

        for ($day = 1; $day <= 31; $day++) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($day + 2).$row, $dayTotals[$day]);
            $grandTotal += $dayTotals[$day];
        }
        $sheet->setCellValue("AH{$row}", $grandTotal);

        $lastDataRow = $row;
        $dayColumns = [];
        for ($day = 1; $day <= 31; $day++) {
            $dayColumns[] = Coordinate::stringFromColumnIndex($day + 2);
        }
        $this->styleTableBody($sheet, 'A13:AH'.$lastDataRow, array_merge(['A', 'B'], $dayColumns, ['AH']));
        $this->styleTotalsRow($sheet, "A{$lastDataRow}:AH{$lastDataRow}");

        $this->writeSignatureBlock($sheet, 'B', 'AD', $lastDataRow + 3);
    }

    /**
     * Write the "rekapitulasi pinjaman buku" sheet: monthly loans per category.
     *
     * @param  list<string>  $months
     * @param  Collection<int, Category>  $categories
     * @param  array<int, array<int, int>>  $categoryMonthlyCounts
     */
    private function writeCategoryLoanSheet(Worksheet $sheet, string $schoolYear, array $months, $categories, array $categoryMonthlyCounts): void
    {
        $sheet->setTitle('rekapitulasi pinjaman buku');
        $widths = ['A' => 7, 'B' => 30, 'O' => 10, 'P' => 24];
        for ($index = 0; $index < 12; $index++) {
            $widths[Coordinate::stringFromColumnIndex($index + 3)] = 6.5;
        }
        $this->setColumnWidths($sheet, $widths);
        $this->writeSchoolHeader($sheet, 'P');

        $sheet->setCellValue('A5', 'LAMPIRAN III');
        $this->writeCenteredTitle($sheet, 'A6:P6', 'REKAPITULASI PINJAMAN BUKU', 12, true);
        $this->writeCenteredTitle($sheet, 'A7:P7', 'PERPUSTAKAAN SMA NEGERI 24 BANDUNG', 11, true);
        $sheet->mergeCells('A8:P8');
        $sheet->setCellValue('A8', 'Tahun Pelajaran  :  '.$schoolYear);

        $sheet->mergeCells('A10:A11');
        $sheet->mergeCells('B10:B11');
        $sheet->mergeCells('O10:O11');
        $sheet->mergeCells('P10:P11');
        $sheet->setCellValue('A10', 'No.Urut');
        $sheet->setCellValue('B10', 'GOLONGAN BUKU');

        foreach ($months as $index => $month) {
            $column = Coordinate::stringFromColumnIndex($index + 3);
            $sheet->mergeCells("{$column}10:{$column}11");
            $sheet->setCellValue("{$column}10", strtoupper($month));
        }

        $sheet->setCellValue('O10', 'JUMLAH');
        $sheet->setCellValue('P10', 'KETERANGAN');
        $this->styleTableHeader($sheet, 'A10:P11');

        $row = 12;
        $columnTotals = array_fill(0, 12, 0);

        foreach ($categories as $category) {
            $counts = $categoryMonthlyCounts[$category->id] ?? [];
            $rowTotal = 0;

            $sheet->setCellValue("A{$row}", $row - 11);
            $sheet->setCellValue("B{$row}", trim($category->code.'  :  '.strtoupper($category->name)));

            foreach (array_keys($months) as $index) {
                $count = $counts[$index] ?? 0;
                $sheet->setCellValue(Coordinate::stringFromColumnIndex($index + 3).$row, $count);
                $rowTotal += $count;
                $columnTotals[$index] += $count;
            }

            $sheet->setCellValue("O{$row}", $rowTotal);
            $row++;
        }

        $sheet->mergeCells("A{$row}:B{$row}");
        $sheet->setCellValue("A{$row}", 'JUMLAH');

        $grandTotal = 0;
        foreach (array_keys($months) as $index) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($index + 3).$row, $columnTotals[$index]);
            $grandTotal += $columnTotals[$index];
        }
        $sheet->setCellValue("O{$row}", $grandTotal);

        $lastDataRow = $row;
        $monthColumns = [];
        for ($index = 0; $index < 12; $index++) {
            $monthColumns[] = Coordinate::stringFromColumnIndex($index + 3);
        }
        $this->styleTableBody($sheet, 'A12:P'.$lastDataRow, array_merge(['A'], $monthColumns, ['O', 'P']));
        $this->styleTotalsRow($sheet, "A{$lastDataRow}:P{$lastDataRow}");

        $this->writeSignatureBlock($sheet, 'B', 'M', $lastDataRow + 3);
    }

    /**
     * Determine the class level (1 = X, 2 = XI, 3 = XII) of a student in a school year.
     */
    private function classLevel(?User $user, int $startYear): ?int
    {
        if ($user === null || $user->role !== 'murid') {
            return null;
        }

        if (is_numeric($user->angkatan)) {
            $level = $startYear - (int) $user->angkatan + 1;

            if ($level >= 1 && $level <= 3) {
                return $level;
            }
        }

        $kelas = strtoupper(trim((string) $user->kelas));

        return match (true) {
            str_starts_with($kelas, 'XII'), str_starts_with($kelas, '12') => 3,
            str_starts_with($kelas, 'XI'), str_starts_with($kelas, '11') => 2,
            str_starts_with($kelas, 'X'), str_starts_with($kelas, '10') => 1,
            default => null,
        };
    }

    /**
     * Map a date to its month index in the school year (0 = Juli .. 11 = Juni).
     */
    private function schoolMonthIndex(Carbon $date): int
    {
        return $date->month >= 7 ? $date->month - 7 : $date->month + 5;
    }

    /**
     * Write the standard school letterhead, placing the logo beside the centered text.
     */
    private function writeSchoolHeader(Worksheet $sheet, string $lastColumn): void
    {
        $lines = [
            [1, 'PEMERINTAH KOTA BANDUNG', 12, true],
            [2, 'DINAS PENDIDIKAN', 11, true],
            [3, 'SMA NEGERI 24 BANDUNG', 14, true],
            [4, 'Jl. AH. Nasution No. 27 Telp./ Fax (022) 7800196 Ujungberung Kota Bandung 40619', 9, false],
        ];

        foreach ($lines as [$row, $text, $size, $bold]) {
            $sheet->mergeCells("A{$row}:{$lastColumn}{$row}");
            $sheet->setCellValue("A{$row}", $text);
            $sheet->getStyle("A{$row}")->getFont()->setSize($size)->setBold($bold);
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        $this->writeSchoolLogo($sheet, $lastColumn, $lines);
    }

    /**
     * Place the logo immediately left of the centered letterhead text.
     *
     * @param  list<array{0: int, 1: string, 2: int, 3: bool}>  $lines
     */
    private function writeSchoolLogo(Worksheet $sheet, string $lastColumn, array $lines): void
    {
        $logoPath = base_path('xlsx/logo_jabar.png');

        if (! is_file($logoPath)) {
            return;
        }

        $columnWidths = $this->columnPixelWidths($sheet, $lastColumn);
        $sheetWidth = array_sum($columnWidths);

        $textWidth = 0;
        foreach ($lines as [, $text, $size, $bold]) {
            $font = new CellFont;
            $font->setName('Calibri');
            $font->setSize($size);
            $font->setBold($bold);
            $textWidth = max($textWidth, SharedFont::getTextWidthPixelsApprox($text, $font) * 0.75);
        }

        $textLeft = max(0, ($sheetWidth - $textWidth) / 2);

        $logoHeight = 56;
        $drawing = new Drawing;
        $drawing->setName('Logo Jawa Barat');
        $drawing->setPath($logoPath);
        $drawing->setHeight($logoHeight);

        $logoLeft = max(0, $textLeft - 14 - $drawing->getWidth());
        [$column, $offsetX] = $this->columnAtOffset($columnWidths, $logoLeft);

        $kopHeight = 0;
        for ($row = 1; $row <= 4; $row++) {
            $rowHeight = $sheet->getRowDimension($row)->getRowHeight();
            $kopHeight += ($rowHeight > 0 ? $rowHeight : 15) * 4 / 3;
        }

        $drawing->setCoordinates($column.'1');
        $drawing->setOffsetX($offsetX);
        $drawing->setOffsetY((int) round(max(0, ($kopHeight - $logoHeight) / 2)));
        $drawing->setWorksheet($sheet);
    }

    /**
     * Pixel width of every column from A through the last column of the report.
     *
     * @return array<string, float>
     */
    private function columnPixelWidths(Worksheet $sheet, string $lastColumn): array
    {
        $defaultFont = $sheet->getParent()->getDefaultStyle()->getFont();
        $widths = [];

        for ($index = 1; $index <= Coordinate::columnIndexFromString($lastColumn); $index++) {
            $column = Coordinate::stringFromColumnIndex($index);
            $width = $sheet->getColumnDimension($column)->getWidth();

            $widths[$column] = SharedDrawing::cellDimensionToPixels(
                $width > 0 ? $width : 9.140625,
                $defaultFont
            );
        }

        return $widths;
    }

    /**
     * Resolve the column and pixel offset for an absolute horizontal position.
     *
     * @param  array<string, float>  $columnWidths
     * @return array{0: string, 1: int}
     */
    private function columnAtOffset(array $columnWidths, float $position): array
    {
        $left = 0.0;

        foreach ($columnWidths as $column => $width) {
            if ($position < $left + $width) {
                return [$column, (int) round($position - $left)];
            }

            $left += $width;
        }

        return [array_key_last($columnWidths), 0];
    }

    /**
     * Merge a range and write a centered, optionally bold title.
     */
    private function writeCenteredTitle(Worksheet $sheet, string $range, string $text, int $size, bool $bold): void
    {
        $sheet->mergeCells($range);
        $sheet->setCellValue(explode(':', $range)[0], $text);
        $sheet->getStyle(explode(':', $range)[0])->getFont()->setSize($size)->setBold($bold);
        $sheet->getStyle(explode(':', $range)[0])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    }

    /**
     * Apply the header style to a table header range.
     */
    private function styleTableHeader(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E2E8F0'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']],
            ],
        ]);
    }

    /**
     * Apply thin borders to a data range and center the given columns.
     *
     * @param  list<string>  $centeredColumns
     */
    private function styleTableBody(Worksheet $sheet, string $range, array $centeredColumns): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']],
            ],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        preg_match('/^([A-Z]+)(\d+):([A-Z]+)(\d+)$/', $range, $matches);
        $firstRow = $matches[2] ?? 1;
        $lastRow = $matches[4] ?? $firstRow;

        foreach ($centeredColumns as $column) {
            $sheet->getStyle("{$column}{$firstRow}:{$column}{$lastRow}")
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
    }

    /**
     * Emphasize a totals row.
     */
    private function styleTotalsRow(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'F1F5F9'],
            ],
        ]);
        $sheet->getStyle($range)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    }

    /**
     * Write the two-column signature block used by the annual report.
     */
    private function writeSignatureBlock(Worksheet $sheet, string $leftColumn, string $rightColumn, int $row): void
    {
        $date = Carbon::now()->translatedFormat('d F Y');

        $sheet->setCellValue("{$leftColumn}{$row}", 'Mengetahui,');
        $sheet->setCellValue("{$rightColumn}{$row}", "Bandung, {$date}");
        $sheet->setCellValue("{$leftColumn}".($row + 1), 'Kepala SMAN 24 Bandung,');
        $sheet->setCellValue("{$rightColumn}".($row + 1), 'Kepala Perpustakaan,');
        $sheet->setCellValue("{$leftColumn}".($row + 5), self::HEADMASTER_NAME);
        $sheet->setCellValue("{$rightColumn}".($row + 5), self::LIBRARIAN_NAME);
        $sheet->setCellValue("{$leftColumn}".($row + 6), self::HEADMASTER_NIP);

        $sheet->getStyle("{$leftColumn}{$row}:{$leftColumn}".($row + 6))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("{$rightColumn}{$row}:{$rightColumn}".($row + 6))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    }

    /**
     * Set explicit column widths.
     *
     * @param  array<string, float|int>  $widths
     */
    private function setColumnWidths(Worksheet $sheet, array $widths): void
    {
        foreach ($widths as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
    }

    /**
     * Generate the fixed-cell book import template (books_import_template.xlsx).
     * Layout is driven by IMPORT_LAYOUT: header row 1, one book per data row.
     */
    public function generateImportTemplate(): string
    {
        $layout = self::IMPORT_LAYOUT;
        $columns = $layout['columns'];
        $labels = [
            'isbn' => 'ISBN',
            'title' => 'Judul',
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publication_year' => 'Tahun',
            'jumlah_halaman' => 'Jumlah_Halaman',
            'category_code' => 'Kode_Kategori',
            'rack_location' => 'Lokasi_Rak',
            'sinopsis' => 'Sinopsis',
            'quantity' => 'Jumlah',
        ];

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Template Import Buku');

        foreach ($columns as $field => $col) {
            $sheet->setCellValue("{$col}1", $labels[$field]);
        }

        $firstCol = reset($columns);
        $lastCol = end($columns);
        $sheet->getStyle("{$firstCol}1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1E293B'],
            ],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN],
            ],
        ]);

        // Sample book in the first data row, demonstrating the fixed-cell layout
        $sampleData = [
            'isbn' => '9786020332956',
            'title' => 'Bumi Manusia',
            'author' => 'Pramoedya Ananta Toer',
            'publisher' => 'Hasta Mitra',
            'publication_year' => 2005,
            'jumlah_halaman' => 535,
            'category_code' => '813',
            'rack_location' => 'Rak-A1',
            'sinopsis' => 'Kisah Minke di akhir masa kolonial.',
            'quantity' => 5,
        ];

        $row = $layout['first_data_row'];
        foreach ($sampleData as $field => $value) {
            $cell = "{$columns[$field]}{$row}";

            if (in_array($field, ['isbn', 'category_code'], true)) {
                $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
            } else {
                $sheet->setCellValue($cell, $value);
            }
        }

        foreach ($columns as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $tempPath = storage_path('app/books_import_template.xlsx');
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        return $tempPath;
    }

    /**
     * Read the fixed-cell book template and import its rows.
     * Cells outside IMPORT_LAYOUT are ignored; empty rows are skipped.
     *
     * @return array{imported: int, updated: int, failed: int, errors: list<array{row: int, isbn: string, message: string}>}
     */
    public function importBooks(string $filePath): array
    {
        $layout = self::IMPORT_LAYOUT;
        $columns = $layout['columns'];

        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getSheetByName('Template Import Buku')
            ?? $spreadsheet->getActiveSheet();

        $importedCount = 0;
        $updatedCount = 0;
        $failedCount = 0;
        $errors = [];

        $categories = Category::all()->keyBy(fn ($c) => strtolower($c->code));
        $categoryFallback = Category::firstOrCreate(['code' => '000'], ['name' => 'Karya Umum / Umum']);

        $lastRow = $layout['last_data_row'] ?? $sheet->getHighestDataRow();

        for ($row = $layout['first_data_row']; $row <= $lastRow; $row++) {
            $isbn = trim((string) $this->cellValue($sheet, "{$columns['isbn']}{$row}"));
            $title = trim((string) $this->cellValue($sheet, "{$columns['title']}{$row}"));

            // Blank row: nothing to import
            if ($isbn === '' && $title === '') {
                continue;
            }

            if ($isbn === '') {
                $failedCount++;
                $errors[] = [
                    'row' => $row,
                    'isbn' => '-',
                    'message' => 'Kolom ISBN tidak boleh kosong.',
                ];

                continue;
            }

            if ($title === '') {
                $failedCount++;
                $errors[] = [
                    'row' => $row,
                    'isbn' => $isbn,
                    'message' => "Buku dengan ISBN {$isbn} tidak memiliki Judul.",
                ];

                continue;
            }

            $author = trim((string) $this->cellValue($sheet, "{$columns['author']}{$row}"));
            $publisher = trim((string) $this->cellValue($sheet, "{$columns['publisher']}{$row}"));
            $year = (int) $this->cellValue($sheet, "{$columns['publication_year']}{$row}");
            $pages = (int) $this->cellValue($sheet, "{$columns['jumlah_halaman']}{$row}");
            $categoryCode = strtolower(trim((string) $this->cellValue($sheet, "{$columns['category_code']}{$row}")));
            $rackLocation = trim((string) $this->cellValue($sheet, "{$columns['rack_location']}{$row}"));
            $sinopsis = trim((string) $this->cellValue($sheet, "{$columns['sinopsis']}{$row}"));
            $quantity = (int) $this->cellValue($sheet, "{$columns['quantity']}{$row}");

            if ($quantity < 0) {
                $failedCount++;
                $errors[] = [
                    'row' => $row,
                    'isbn' => $isbn,
                    'message' => 'Jumlah stok tidak boleh negatif.',
                ];

                continue;
            }

            if ($quantity === 0) {
                $quantity = 1;
            }

            $category = $categories->get($categoryCode);
            if (! $category) {
                if ($categoryCode !== '') {
                    $category = Category::create([
                        'code' => strtoupper($categoryCode),
                        'name' => 'Kategori '.strtoupper($categoryCode),
                    ]);
                    $categories->put($categoryCode, $category);
                } else {
                    $category = $categoryFallback;
                }
            }

            try {
                DB::transaction(function () use (
                    $isbn,
                    $title,
                    $author,
                    $publisher,
                    $year,
                    $pages,
                    $category,
                    $rackLocation,
                    $sinopsis,
                    $quantity,
                    &$importedCount,
                    &$updatedCount
                ) {
                    $existing = Book::where('isbn', $isbn)->lockForUpdate()->first();

                    if ($existing) {
                        $existing->total_stock += $quantity;
                        $existing->available_stock += $quantity;
                        $existing->title = $title ?: $existing->title;
                        $existing->author = $author ?: $existing->author;
                        $existing->publisher = $publisher ?: $existing->publisher;
                        if ($year > 0) {
                            $existing->publication_year = $year;
                        }
                        if ($pages > 0) {
                            $existing->jumlah_halaman = $pages;
                        }
                        if ($rackLocation !== '') {
                            $existing->rack_location = $rackLocation;
                        }
                        if ($sinopsis !== '') {
                            $existing->sinopsis = $sinopsis;
                        }
                        $existing->category_id = $category->id;
                        $existing->save();

                        $updatedCount++;
                    } else {
                        Book::create([
                            'isbn' => $isbn,
                            'title' => $title,
                            'author' => $author ?: 'Anonim',
                            'publisher' => $publisher ?: '-',
                            'publication_year' => $year > 0 ? $year : date('Y'),
                            'jumlah_halaman' => $pages > 0 ? $pages : null,
                            'category_id' => $category->id,
                            'rack_location' => $rackLocation ?: '-',
                            'sinopsis' => $sinopsis ?: null,
                            'total_stock' => $quantity,
                            'available_stock' => $quantity,
                        ]);

                        $importedCount++;
                    }
                });
            } catch (\Throwable $e) {
                $failedCount++;
                $errors[] = [
                    'row' => $row,
                    'isbn' => $isbn,
                    'message' => 'Database error: '.$e->getMessage(),
                ];
            }
        }

        return [
            'imported' => $importedCount,
            'updated' => $updatedCount,
            'failed' => $failedCount,
            'errors' => $errors,
        ];
    }

    /**
     * Read a single cell as a scalar value, tolerating formulas and rich text.
     */
    private function cellValue(Worksheet $sheet, string $cell): string|int|float|null
    {
        $value = $sheet->getCell($cell)->getCalculatedValue();

        if (is_object($value) && method_exists($value, 'getPlainText')) {
            return $value->getPlainText();
        }

        return $value;
    }
}
