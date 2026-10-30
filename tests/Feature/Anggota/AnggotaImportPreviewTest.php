<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota;
use App\Services\AnggotaImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class AnggotaImportPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_normalizes_rows_preserves_leading_zero_and_writes_nothing(): void
    {
        $file = UploadedFile::fake()->createWithContent('members.csv', implode(PHP_EOL, [
            'Nama Lengkap,Identitas (NIS/NIP),Jenis Kelamin,Nomor Anggota,Tipe Anggota',
            '  Siti   Aminah,0042,L, AG-1 , siswa ',
        ]));

        $result = app(AnggotaImportService::class)->preview($file);

        $this->assertTrue($result->isValid());
        $this->assertSame('0042', $result->rows[0]['data']['no_identitas']);
        $this->assertSame('Siti Aminah', $result->rows[0]['data']['nama_lengkap']);
        $this->assertSame(0, Anggota::withTrashed()->count());
    }

    public function test_preview_reports_missing_invalid_and_duplicate_identifiers(): void
    {
        $file = UploadedFile::fake()->createWithContent('members.csv', implode(PHP_EOL, [
            'Nomor Anggota,Nama Lengkap,Tipe Anggota,Identitas (NIS/NIP),Jenis Kelamin',
            'AG-1,One,siswa,0042,L',
            'AG-2,Two,unknown,0042,X',
        ]));

        $result = app(AnggotaImportService::class)->preview($file);

        $this->assertFalse($result->isValid());
        $this->assertSame(3, $result->rows[1]['source_row']);
        $this->assertNotEmpty($result->rows[1]['errors']);
    }

    public function test_preview_maps_kepala_sekolah_without_creating_records(): void
    {
        $file = UploadedFile::fake()->createWithContent('members.csv', implode(PHP_EOL, [
            'Nomor Anggota,Nama Lengkap,Tipe Anggota,Identitas (NIS/NIP),Jenis Kelamin',
            "AG-1,O'Neil, Kepala   Sekolah ,0099,L",
            '',
        ]));

        $result = app(AnggotaImportService::class)->preview($file);

        $this->assertSame('guru', $result->rows[0]['data']['tipe_anggota']);
        $this->assertSame('kepala_sekolah', $result->rows[0]['data']['intended_role']);
        $this->assertSame("O'Neil", $result->rows[0]['data']['nama_lengkap']);
        $this->assertSame(0, Anggota::withTrashed()->count());
    }

    public function test_preview_normalizes_title_case_types_and_full_gender_labels(): void
    {
        $file = UploadedFile::fake()->createWithContent('members.csv', implode(PHP_EOL, [
            'Nomor Anggota,Nama Lengkap,Tipe Anggota,Identitas (NIS/NIP),Jenis Kelamin',
            'GR-1,Guru,Guru,NIP-1,Laki-laki',
            'TD-1,Tendik,Tendik,NIP-2,Perempuan',
            'SW-1,Siswa,Siswa,00042,Laki-laki',
        ]));

        $result = app(AnggotaImportService::class)->preview($file);

        $this->assertTrue($result->isValid());
        $this->assertSame(['guru', 'tendik', 'siswa'], array_column(array_column($result->rows, 'data'), 'tipe_anggota'));
        $this->assertSame(['L', 'P', 'L'], array_column(array_column($result->rows, 'data'), 'jenis_kelamin'));
        $this->assertSame(['G-GR-1', 'T-TD-1', '00042'], array_column(array_column($result->rows, 'data'), 'login_username'));
        $this->assertSame(0, Anggota::withTrashed()->count());
    }

    public function test_preview_rejects_invalid_headers_without_writes(): void
    {
        $file = UploadedFile::fake()->createWithContent('members.csv', 'Wrong,Headers'.PHP_EOL.'x,y');

        $result = app(AnggotaImportService::class)->preview($file);

        $this->assertFalse($result->isValid());
        $this->assertStringContainsString('Nomor Anggota', $result->errors[0]);
        $this->assertStringContainsString('Nama Lengkap', $result->errors[0]);
        $this->assertSame(0, Anggota::withTrashed()->count());
    }

    public function test_preview_allows_null_identity_for_guru_and_tendik_and_ignores_null_duplicates(): void
    {
        $file = UploadedFile::fake()->createWithContent('members.csv', implode(PHP_EOL, [
            'Nomor Anggota,Nama Lengkap,Tipe Anggota,Identitas (NIS/NIP),Jenis Kelamin',
            '29,Guru Tanpa NIP,Guru,-,Laki-laki',
            '30,Tendik Tanpa NIP,Tendik,,Perempuan',
            '39,Tendik Lain,Tendik,-,Laki-laki',
        ]));

        $result = app(AnggotaImportService::class)->preview($file);

        $this->assertTrue($result->isValid());
        $this->assertSame([null, null, null], array_column(array_column($result->rows, 'data'), 'no_identitas'));
        $this->assertSame(['G-29', 'T-30', 'T-39'], array_column(array_column($result->rows, 'data'), 'login_username'));
    }

    public function test_preview_requires_a_valid_identity_for_students(): void
    {
        $file = UploadedFile::fake()->createWithContent('members.csv', implode(PHP_EOL, [
            'Nomor Anggota,Nama Lengkap,Tipe Anggota,Identitas (NIS/NIP),Jenis Kelamin',
            '1,Siswa Kosong,Siswa,,L',
            '2,Siswa Placeholder,Siswa,-,P',
        ]));

        $result = app(AnggotaImportService::class)->preview($file);

        $this->assertFalse($result->isValid());
        $this->assertSame(['no_identitas wajib diisi.'], $result->rows[0]['errors']);
        $this->assertSame(['no_identitas wajib diisi.'], $result->rows[1]['errors']);
    }

    public function test_preview_exclusions_are_explicit_and_batch_scoped(): void
    {
        $file = UploadedFile::fake()->createWithContent('members.csv', implode(PHP_EOL, [
            'Nomor Anggota,Nama Lengkap,Tipe Anggota,Identitas (NIS/NIP),Jenis Kelamin',
            '163,Excluded One,Siswa,0977,P',
            '164,Excluded Two,Siswa,0977,P',
            '227,Excluded Three,Siswa,1098,L',
            '263,Excluded Four,Siswa,1098,P',
            '308,Excluded Five,Siswa,1116,P',
            '309,Excluded Six,Siswa,1116,P',
            '29,Included Guru,Guru,-,L',
        ]));

        $service = app(AnggotaImportService::class);
        $approvedBatch = $service->previewSeptember2026Migration($file);
        $futureImport = $service->preview($file);

        $this->assertTrue($approvedBatch->isValid());
        $this->assertSame(['29'], array_column(array_column($approvedBatch->rows, 'data'), 'nomor_anggota'));
        $this->assertSame(
            ['163', '164', '227', '263', '308', '309'],
            array_column(array_column($approvedBatch->excludedRows, 'data'), 'nomor_anggota'),
        );
        $this->assertFalse($futureImport->isValid());
        $this->assertCount(7, $futureImport->rows);
    }

    public function test_preview_selects_the_worksheet_with_required_member_headers(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'anggota-workbook-');
        $workbook = new Spreadsheet;
        $memberSheet = $workbook->getActiveSheet();
        $memberSheet->setTitle('Members');
        $memberSheet->fromArray([
            ['Nomor Anggota', 'Nama Lengkap', 'Tipe Anggota', 'Identitas (NIS/NIP)', 'Jenis Kelamin'],
            ['29', 'Guru Tanpa NIP', 'Guru', '-', 'Laki-laki'],
        ]);
        $workbook->createSheet()->setTitle('Exclusions')->fromArray([
            ['Nomor'],
            ['163'],
        ]);
        $workbook->setActiveSheetIndex(1);
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        try {
            $result = app(AnggotaImportService::class)->preview($path);

            $this->assertTrue($result->isValid());
            $this->assertSame('29', $result->rows[0]['data']['nomor_anggota']);
            $this->assertSame('G-29', $result->rows[0]['data']['login_username']);
        } finally {
            @unlink($path);
        }
    }
}
