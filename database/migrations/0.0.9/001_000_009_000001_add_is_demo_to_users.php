<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penanda akun demo (akun publik untuk mencoba aplikasi). Akun bertanda ini dibatasi, datanya dikecualikan dari
     * penilaian SAW dan ringkasan, dan dibersihkan berkala (lihat config/demo.php dan perintah demo:*).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_demo')->default(false)->after('delete_status');
            $table->index('is_demo');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['is_demo']);
            $table->dropColumn('is_demo');
        });
    }
};
