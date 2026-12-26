<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Kriteria kedisiplinan K1-K5 dari aturan kerja perusahaan (toleransi 30 menit, target durasi = panjang shift).
     * Semua metrik cost (makin kecil makin baik), tetapi rating ditulis 5 = terbaik sehingga normalisasi cukup
     * r = rating / rating terbesar. Bobot berupa poin bulat; nilai V dibagi jumlah poin.
     *
     * Kolom min_value tetap batas bawah (inklusif) pita rating. Contoh K1: 0 hari = rating 5, 1 hari = 4, 2 = 3,
     * 3 = 2, 4 hari atau lebih = 1. Batas ditetapkan dari aturan perusahaan dan angka bulat sebelum peringkat dihitung.
     *
     * @var array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: int, 6: array<int, float|int>}>
     */
    private const CRITERIA = [
        ['K1', 'Ketidakhadiran tanpa keterangan', 'Hari wajib tanpa absen dan tanpa cuti, sakit, izin, WFH, atau dinas luar (alpa). Hari wajib = hari terjadwal dikurangi cuti, sakit, dan izin.', 'absent_days', 'hari', 30, [5 => 0, 4 => 1, 3 => 2, 2 => 3, 1 => 4]],
        ['K2', 'Frekuensi terlambat', 'Persentase hari kerja (di kantor atau WFH) dengan absen masuk pada atau setelah jam masuk shift ditambah toleransi (shift 08.00 dengan toleransi 30 menit: pukul 08.30 atau lebih). Dinas luar tidak dinilai.', 'late_day_rate', '%', 25, [5 => 0, 4 => 10, 3 => 25, 2 => 50, 1 => 75]],
        ['K3', 'Lama terlambat', 'Rata-rata menit setelah batas toleransi pada hari terlambat; 0 bila tidak pernah terlambat.', 'late_minutes_avg', 'menit', 20, [5 => 0, 4 => 15, 3 => 30, 2 => 60, 1 => 120]],
        ['K4', 'Hutang jam kerja', 'Jumlah kekurangan durasi kerja (absen pulang dikurangi absen masuk) terhadap panjang shift pada hari kerja (kantor atau WFH) yang absennya lengkap; hari WFH tanpa jam berhutang sepanjang shift. Jam lebih tidak menutup hutang.', 'work_debt_hours', 'jam', 15, [5 => 0, 4 => 1, 3 => 4.5, 2 => 9, 1 => 18]],
        ['K5', 'Absen tidak lengkap', 'Hari kerja (kantor atau WFH) yang hanya punya absen masuk atau hanya absen pulang, serta hari WFH tanpa keduanya.', 'incomplete_days', 'hari', 10, [5 => 0, 4 => 1, 3 => 2, 2 => 3, 1 => 4]],
    ];

    public function up(): void
    {
        Schema::table('saw_criteria', function (Blueprint $table): void {
            $table->boolean('rating_best_high')->default(false)->after('type');
            $table->decimal('weight', 8, 4)->change();
        });

        Schema::table('attendances', function (Blueprint $table): void {
            $table->string('source', 30)->default('app')->after('approval_note');
            $table->index('source');
        });

        Schema::create('attendance_imports', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('file_name');
            $table->string('source', 30)->default('fingerprint');
            $table->date('first_date')->nullable();
            $table->date('last_date')->nullable();
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_created')->default(0);
            $table->unsignedInteger('rows_updated')->default(0);
            $table->unsignedInteger('rows_skipped')->default(0);
            $table->unsignedInteger('rows_rejected')->default(0);
            $table->json('summary')->nullable();
            $table->dateTime('imported_at')->nullable();
            $table->unsignedBigInteger('imported_by')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->boolean('delete_status')->default(false);
            $table->index('delete_status');
        });

        // Bobot lama (pecahan 0-1) diubah menjadi poin agar semua kriteria memakai satuan yang sama.
        DB::table('saw_criteria')->where('weight', '<=', 1)->update(['weight' => DB::raw('ROUND(weight * 100, 2)')]);
        DB::table('saw_criteria')->where('code', 'like', 'C%')->update(['is_active' => false, 'sort_order' => DB::raw('sort_order + 10'), 'updated_at' => now()]);

        $now = now();
        foreach (self::CRITERIA as $index => [$code, $name, $description, $metricKey, $unit, $points, $mins]) {
            if (DB::table('saw_criteria')->where('code', $code)->exists()) {
                continue;
            }
            $criterionId = DB::table('saw_criteria')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'code' => $code,
                'name' => $name,
                'description' => $description,
                'metric_key' => $metricKey,
                'unit' => $unit,
                'type' => 'cost',
                'rating_best_high' => true,
                'weight' => $points,
                'sort_order' => $index + 1,
                'is_active' => true,
                'is_bonus' => false,
                'created_at' => $now,
                'updated_at' => $now,
                'delete_status' => false,
            ]);
            foreach ($mins as $rating => $min) {
                DB::table('saw_criterion_scales')->insert([
                    'uuid' => (string) Str::uuid(),
                    'criterion_id' => $criterionId,
                    'rating' => $rating,
                    'min_value' => $min,
                    'created_at' => $now,
                    'updated_at' => $now,
                    'delete_status' => false,
                ]);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('saw_criteria')->whereIn('code', array_column(self::CRITERIA, 0))->pluck('id');
        DB::table('saw_criterion_scales')->whereIn('criterion_id', $ids)->delete();
        DB::table('saw_criteria')->whereIn('id', $ids)->delete();
        DB::table('saw_criteria')->where('code', 'like', 'C%')->update(['is_active' => true, 'sort_order' => DB::raw('sort_order - 10')]);
        DB::table('saw_criteria')->update(['weight' => DB::raw('ROUND(weight / 100, 4)')]);

        Schema::dropIfExists('attendance_imports');
        Schema::table('attendances', function (Blueprint $table): void {
            $table->dropIndex(['source']);
            $table->dropColumn('source');
        });
        Schema::table('saw_criteria', function (Blueprint $table): void {
            $table->decimal('weight', 5, 4)->change();
            $table->dropColumn('rating_best_high');
        });
    }
};
