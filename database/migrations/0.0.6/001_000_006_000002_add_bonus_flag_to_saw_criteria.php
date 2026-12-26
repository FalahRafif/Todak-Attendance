<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OVERTIME_DESCRIPTION = 'Bonus, tidak masuk bobot, nilai V, dan peringkat. Total menit lembur: pulang minimal 30 menit setelah jam pulang shift, ditambah kerja pada hari tidak terjadwal (akhir pekan dan libur).';

    private const OVERTIME_SCORED_DESCRIPTION = 'Total menit lembur: pulang minimal 30 menit setelah jam pulang shift, ditambah kerja pada hari tidak terjadwal (akhir pekan dan libur).';

    /**
     * Kriteria bonus tetap diberi rating dan ditampilkan, tetapi tidak ikut nilai V dan peringkat. Keputusan pemilik:
     * fokus penilaian adalah jam kerja 08.00-17.00, lembur hanya bonus. Lembur (C5) menjadi bonus dan bobot kriteria
     * lain dinormalkan proporsional agar jumlah bobot aktif tetap 100%.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('saw_criteria', 'is_bonus')) {
            Schema::table('saw_criteria', function (Blueprint $table): void {
                $table->boolean('is_bonus')->default(false)->after('is_active');
            });
        }

        $overtime = DB::table('saw_criteria')->where('code', 'C5')->first();
        if ($overtime === null || (bool) $overtime->is_bonus) {
            return;
        }

        DB::table('saw_criteria')->where('id', $overtime->id)->update([
            'is_bonus' => true,
            'weight' => 0,
            'description' => self::OVERTIME_DESCRIPTION,
            'updated_at' => now(),
        ]);

        $this->normalizeScoringWeights(1.0);
    }

    /**
     * Mengembalikan lembur sebagai kriteria berbobot 15% dan menskalakan bobot lain ke 85% (nilai awal 30/25/20/10/15 hanya
     * didapat bila bobot sebelumnya tidak diubah; selain itu hasilnya mendekati).
     */
    public function down(): void
    {
        if (Schema::hasColumn('saw_criteria', 'is_bonus')) {
            $overtime = DB::table('saw_criteria')->where('code', 'C5')->first();
            if ($overtime !== null && (bool) $overtime->is_bonus) {
                DB::table('saw_criteria')->where('id', $overtime->id)->update([
                    'is_bonus' => false,
                    'weight' => 0.15,
                    'description' => self::OVERTIME_SCORED_DESCRIPTION,
                    'updated_at' => now(),
                ]);
                $this->normalizeScoringWeights(0.85, (int) $overtime->id);
            }

            Schema::table('saw_criteria', function (Blueprint $table): void {
                $table->dropColumn('is_bonus');
            });
        }
    }

    /**
     * Skalakan bobot kriteria aktif bukan bonus (kecuali $exceptId) agar berjumlah $target; sisa pembulatan 4 desimal
     * diberikan ke kriteria terakhir.
     */
    private function normalizeScoringWeights(float $target, ?int $exceptId = null): void
    {
        $rows = DB::table('saw_criteria')
            ->where('is_active', true)
            ->where('delete_status', false)
            ->where('is_bonus', false)
            ->when($exceptId !== null, fn ($query) => $query->where('id', '!=', $exceptId))
            ->orderBy('sort_order')
            ->get(['id', 'weight']);

        $sum = (float) $rows->sum('weight');
        if ($rows->isEmpty() || $sum <= 0 || abs($sum - $target) < 0.00005) {
            return;
        }

        $assigned = 0.0;
        foreach ($rows->values() as $index => $row) {
            $weight = $index === $rows->count() - 1
                ? round($target - $assigned, 4)
                : round((float) $row->weight / $sum * $target, 4);
            $assigned += $weight;
            DB::table('saw_criteria')->where('id', $row->id)->update(['weight' => $weight, 'updated_at' => now()]);
        }
    }
};
