<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saw_criteria', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('code', 10)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('metric_key', 50);
            $table->string('unit', 20);
            $table->string('type', 10);
            $table->decimal('weight', 5, 4);
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $this->auditColumns($table);
        });

        Schema::create('saw_criterion_scales', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('criterion_id')->constrained('saw_criteria')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->decimal('min_value', 12, 2);
            $this->auditColumns($table);
            $table->unique(['criterion_id', 'rating'], 'saw_criterion_scales_criterion_rating_unique');
        });

        Schema::create('saw_runs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('period_type', 10);
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedTinyInteger('months_in_period')->default(1);
            $table->unsignedInteger('total_employees')->default(0);
            $table->json('criteria_snapshot');
            $table->dateTime('generated_at')->nullable();
            $table->unsignedBigInteger('generated_by')->nullable();
            $this->auditColumns($table);
            $table->unique(['period_type', 'year', 'month'], 'saw_runs_period_unique');
        });

        Schema::create('saw_results', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('run_id')->constrained('saw_runs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->unsignedTinyInteger('months_counted')->default(1);
            $table->json('metrics');
            $table->json('ratings');
            $table->json('normalized')->nullable();
            $table->json('monthly_values')->nullable();
            $table->decimal('preference_value', 8, 6);
            $table->unsignedInteger('rank_no');
            $this->auditColumns($table);
            $table->unique(['run_id', 'employee_id'], 'saw_results_run_employee_unique');
            $table->index(['run_id', 'rank_no'], 'saw_results_run_rank_index');
        });

        $this->seedDefaults();
    }

    public function down(): void
    {
        DB::table('settings')->where('group_id', 'saw')->delete();
        Schema::dropIfExists('saw_results');
        Schema::dropIfExists('saw_runs');
        Schema::dropIfExists('saw_criterion_scales');
        Schema::dropIfExists('saw_criteria');
    }

    /**
     * Nilai awal adalah USULAN: bobot dasar dipertahankan pemilik (30/25/20/10/15), tetapi ambang rating
     * (skala) belum diputuskan dan tetap dapat diubah lewat halaman Kriteria SAW.
     * Semua rating 1-5; untuk kriteria cost rating 1 = terbaik (nilai terkecil), sehingga normalisasi
     * r = min/x tidak membagi nol. min_value = batas bawah (inklusif) pita rating; pita dipilih dari min_value
     * terbesar yang tidak melebihi nilai.
     */
    private function seedDefaults(): void
    {
        $now = now();
        $criteria = [
            ['C1', 'Kehadiran', 'Persentase hari hadir terhadap hari wajib (hari terjadwal dikurangi cuti, izin, dan sakit). Alpa tercermin di sini.', 'attendance_rate', '%', 'benefit', '0.3000', [0, 85, 90, 95, 98]],
            ['C2', 'Keterlambatan dan pulang lebih awal', 'Total menit terlambat (setelah toleransi) ditambah menit pulang lebih awal pada hari terjadwal.', 'late_early_minutes', 'menit', 'cost', '0.2500', [0, 16, 46, 91, 181]],
            ['C3', 'Absen tidak lengkap', 'Jumlah hari terjadwal yang sudah absen masuk tetapi tidak absen pulang.', 'incomplete_days', 'hari', 'cost', '0.2000', [0, 1, 2, 3, 4]],
            ['C4', 'Izin dan sakit', 'Jumlah hari izin dan sakit yang disetujui pada hari terjadwal. Cuti tahunan tidak dihitung.', 'sick_permission_days', 'hari', 'cost', '0.1000', [0, 1, 2, 4, 6]],
            ['C5', 'Lembur', 'Total menit lembur: pulang minimal 30 menit setelah jam pulang shift, ditambah kerja pada hari tidak terjadwal (akhir pekan dan libur).', 'overtime_minutes', 'menit', 'benefit', '0.1500', [0, 1, 241, 601, 1201]],
        ];

        foreach ($criteria as $index => [$code, $name, $description, $metricKey, $unit, $type, $weight, $mins]) {
            $criterionId = DB::table('saw_criteria')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'code' => $code,
                'name' => $name,
                'description' => $description,
                'metric_key' => $metricKey,
                'unit' => $unit,
                'type' => $type,
                'weight' => $weight,
                'sort_order' => $index + 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
                'delete_status' => false,
            ]);

            foreach ($mins as $position => $min) {
                DB::table('saw_criterion_scales')->insert([
                    'uuid' => (string) Str::uuid(),
                    'criterion_id' => $criterionId,
                    'rating' => $position + 1,
                    'min_value' => $min,
                    'created_at' => $now,
                    'updated_at' => $now,
                    'delete_status' => false,
                ]);
            }
        }

        DB::table('settings')->updateOrInsert(
            ['group_id' => 'saw', 'code' => 'OVERTIME_MIN_MINUTES'],
            ['uuid' => (string) Str::uuid(), 'description' => 'Pulang minimal sekian menit setelah jam pulang shift dihitung hari lembur (SAW)', 'type_id' => null, 'value' => '30', 'created_at' => $now, 'updated_at' => $now, 'delete_status' => false]
        );
    }

    private function auditColumns(Blueprint $table): void
    {
        $table->timestamp('created_at')->nullable();
        $table->unsignedBigInteger('created_by')->nullable();
        $table->timestamp('updated_at')->nullable();
        $table->unsignedBigInteger('updated_by')->nullable();
        $table->timestamp('deleted_at')->nullable();
        $table->unsignedBigInteger('deleted_by')->nullable();
        $table->boolean('delete_status')->default(false);
        $table->index('delete_status');
    }
};
