<?php

namespace App\Http\Controllers\Web\Hrd\Saw;

use App\Http\Controllers\Controller;
use App\Models\SawCriterion;
use App\Models\SawCriterionScale;
use App\Services\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SawCriteriaController extends Controller
{
    public function index(): View
    {
        return view('pages.hrd.saw.criteria', ['title' => 'Kriteria dan Bobot SAW', 'criteria' => SawCriterion::query()->with('scales')->orderByDesc('is_active')->orderBy('sort_order')->get()]);
    }

    public function update(Request $request): RedirectResponse
    {
        // Kriteria arsip (tidak aktif) tidak ditampilkan di formulir, jadi tidak diproses dan bobotnya tetap.
        $criteria = SawCriterion::query()->with('scales')->where('is_active', true)->orderBy('sort_order')->get();
        $codes = $criteria->pluck('code')->all();

        $payload = $request->validate([
            'weights' => ['required', 'array'],
            'weights.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'scales' => ['required', 'array'],
            'scales.*' => ['required', 'array', 'size:5'],
            'scales.*.*' => ['required', 'numeric', 'min:0'],
            'active' => ['nullable', 'array'],
            'active.*' => ['boolean'],
            'bonus' => ['nullable', 'array'],
            'bonus.*' => ['boolean'],
        ]);

        $errors = [];
        $activePoints = 0.0;
        $activeCount = 0;
        foreach ($criteria as $criterion) {
            $code = $criterion->code;
            $isActive = ! empty($payload['active'][$code]);
            $isBonus = ! empty($payload['bonus'][$code]);
            // Kriteria bonus tidak masuk bobot dan nilai V. Bobot kriteria yang masuk skor berupa poin bulat;
            // aplikasi membagi tiap poin dengan jumlah poin, jadi jumlahnya tidak harus 100.
            if ($isActive && ! $isBonus) {
                $activeCount++;
                $weight = $payload['weights'][$code] ?? null;
                if ($weight === null) {
                    $errors["weights.$code"] = "Kriteria $code: poin wajib diisi (atau tandai sebagai bonus).";
                } elseif (floor((float) $weight) != (float) $weight) {
                    $errors["weights.$code"] = "Kriteria $code: poin harus bilangan bulat.";
                }
                $activePoints += (float) ($weight ?? 0);
            }
            $mins = $this->orderedMins($payload['scales'][$code] ?? [], (bool) $criterion->rating_best_high);
            $bestLabel = $criterion->rating_best_high ? 'rating 5' : 'rating 1';
            if (count($mins) !== 5 || $mins[0] !== 0.0) {
                $errors["scales.$code"] = "Kriteria $code: batas bawah $bestLabel harus 0.";

                continue;
            }
            for ($i = 1; $i < count($mins); $i++) {
                if ($mins[$i] <= $mins[$i - 1]) {
                    $errors["scales.$code"] = $criterion->rating_best_high
                        ? "Kriteria $code: batas bawah harus naik tegas dari rating 5 (terbaik) ke rating 1."
                        : "Kriteria $code: batas bawah harus naik tegas dari rating 1 ke rating 5.";
                    break;
                }
            }
        }
        if ($activeCount === 0) {
            $errors['active'] = 'Minimal satu kriteria harus aktif dan masuk skor (bukan bonus).';
        } elseif ($activePoints <= 0) {
            $errors['weights'] = 'Jumlah poin kriteria aktif yang masuk skor harus lebih dari 0.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($criteria, $payload): void {
            foreach ($criteria as $criterion) {
                $isBonus = ! empty($payload['bonus'][$criterion->code]);
                $criterion->update([
                    'weight' => $isBonus ? 0 : round((float) ($payload['weights'][$criterion->code] ?? 0), 4),
                    'is_active' => ! empty($payload['active'][$criterion->code]),
                    'is_bonus' => $isBonus,
                    'updated_by' => auth()->id(),
                ]);
                $byRating = $payload['scales'][$criterion->code];
                foreach ($criterion->scales as $scale) {
                    $scale->update(['min_value' => (float) $byRating[$scale->rating], 'updated_by' => auth()->id()]);
                }
            }
        });
        app(ActivityLogService::class)->log('saw_criteria', 'update', 'HRD update kriteria SAW', null, ['weights' => $payload['weights'], 'bonus' => $payload['bonus'] ?? []]);

        return redirect()->route('hrd.saw.criteria')->with('success', 'Kriteria SAW berhasil disimpan. Hasil yang sudah dihitung tidak berubah sampai dihitung ulang.');
    }

    /**
     * Batas bawah diurutkan dari rating terbaik ke terburuk: rating 5 ke 1 bila 5 = terbaik, selain itu rating 1 ke 5.
     *
     * @param  array<int|string, mixed>  $byRating
     * @return array<int, float>
     */
    private function orderedMins(array $byRating, bool $bestHigh): array
    {
        $ratings = $bestHigh ? [5, 4, 3, 2, 1] : [1, 2, 3, 4, 5];
        $mins = [];
        foreach ($ratings as $rating) {
            if (! array_key_exists($rating, $byRating)) {
                return [];
            }
            $mins[] = (float) $byRating[$rating];
        }

        return $mins;
    }
}
