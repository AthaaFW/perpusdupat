<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->boolean('is_bulk_loanable')->default(false)->after('code');
        });

        // Ensure default "Buku Pelajaran / Bahan Ajar" category exists and is bulk-loanable
        $exists = DB::table('categories')->where('code', 'BP')->exists();
        if (! $exists) {
            DB::table('categories')->insert([
                'name' => 'Buku Pelajaran / Bahan Ajar',
                'code' => 'BP',
                'is_bulk_loanable' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('categories')->where('code', 'BP')->update([
                'is_bulk_loanable' => true,
                'updated_at' => now(),
            ]);
        }

        Schema::table('loan_receipts', function (Blueprint $table) {
            $table->enum('loan_type', ['reguler', 'kelas'])->default('reguler')->after('status');
            $table->string('class_name', 50)->nullable()->after('loan_type');
        });

        Schema::table('loans', function (Blueprint $table) {
            $table->unsignedInteger('quantity')->default(1)->after('book_id');
        });
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropColumn('quantity');
        });

        Schema::table('loan_receipts', function (Blueprint $table) {
            $table->dropColumn(['loan_type', 'class_name']);
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('is_bulk_loanable');
        });
    }
};
