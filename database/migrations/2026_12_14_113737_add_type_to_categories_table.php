<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('type')->default('golongan')->after('code'); // golongan | kategori
        });

        $now = now();

        // Pastikan BP menjadi tipe kategori (Pelajaran)
        $bpExists = DB::table('categories')->where('code', 'BP')->exists();
        if ($bpExists) {
            DB::table('categories')->where('code', 'BP')->update([
                'name' => 'Pelajaran',
                'type' => 'kategori',
                'is_bulk_loanable' => true,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('categories')->insert([
                'code' => 'BP',
                'name' => 'Pelajaran',
                'type' => 'kategori',
                'is_bulk_loanable' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Tambahkan kategori di luar golongan: Kesehatan, Fiksi, Referensi
        $extraCategories = [
            ['code' => 'KES', 'name' => 'Kesehatan', 'type' => 'kategori', 'is_bulk_loanable' => false],
            ['code' => 'FIK', 'name' => 'Fiksi', 'type' => 'kategori', 'is_bulk_loanable' => false],
            ['code' => 'REF', 'name' => 'Referensi', 'type' => 'kategori', 'is_bulk_loanable' => false],
        ];

        foreach ($extraCategories as $cat) {
            $exists = DB::table('categories')->where('code', $cat['code'])->exists();
            if ($exists) {
                DB::table('categories')->where('code', $cat['code'])->update([
                    'name' => $cat['name'],
                    'type' => $cat['type'],
                    'is_bulk_loanable' => $cat['is_bulk_loanable'],
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('categories')->insert([
                    'code' => $cat['code'],
                    'name' => $cat['name'],
                    'type' => $cat['type'],
                    'is_bulk_loanable' => $cat['is_bulk_loanable'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
