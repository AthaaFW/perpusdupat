<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $names = [
            '000' => 'Karya Umum',
            '100' => 'Filsafat dan Psikologi',
            '200' => 'Agama',
            '300' => 'Ilmu-ilmu Sosial',
            '400' => 'Bahasa',
            '500' => 'Ilmu-ilmu Murni (Pasti/Alam)',
            '600' => 'Ilmu-ilmu Terapan',
            '700' => 'Kesenian, Hiburan',
            '800' => 'Kesusastraan',
            '900' => 'Geografi dan Sejarah Umum',
        ];

        foreach ($names as $code => $name) {
            DB::table('categories')
                ->where('code', $code)
                ->update([
                    'name' => $name,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        $oldNames = [
            '000' => 'Karya Umum & Komputer',
            '100' => 'Filsafat & Psikologi',
            '200' => 'Agama & Kepercayaan',
            '300' => 'Ilmu Sosial & Pendidikan',
            '400' => 'Bahasa & Linguistik',
            '500' => 'Sains Murni & Matematika',
            '600' => 'Teknologi & Ilmu Terapan',
            '700' => 'Kesenian & Rekreasi',
            '800' => 'Sastra & Fiksi',
            '900' => 'Sejarah & Geografi',
        ];

        foreach ($oldNames as $code => $name) {
            DB::table('categories')
                ->where('code', $code)
                ->update([
                    'name' => $name,
                    'updated_at' => now(),
                ]);
        }
    }
};
