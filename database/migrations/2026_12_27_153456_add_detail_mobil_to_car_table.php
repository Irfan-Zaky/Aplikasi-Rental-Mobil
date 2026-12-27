<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('car', function (Blueprint $table): void {
            $table->unsignedSmallInteger('tahun_pembuatan')->nullable()->after('spesifikasi');
            $table->string('jenis_bahan_bakar')->nullable()->after('tahun_pembuatan');
            $table->unsignedSmallInteger('kapasitas_penumpang')->nullable()->after('jenis_bahan_bakar');
            $table->string('transmisi')->nullable()->after('kapasitas_penumpang');
            $table->unsignedInteger('nominal_denda')->nullable()->after('transmisi');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('car', function (Blueprint $table): void {
            $table->dropColumn([
                'tahun_pembuatan',
                'jenis_bahan_bakar',
                'kapasitas_penumpang',
                'transmisi',
                'nominal_denda',
            ]);
        });
    }
};
