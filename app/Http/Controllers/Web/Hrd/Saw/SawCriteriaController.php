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
        return view('pages.hrd.saw.criteria', ['title' => 'Kriteria dan Bobot SAW', 'criteria' => SawCriterion::query()->with('scales')->orderBy('sort_order')->get()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $criteria = SawCriterion::query()->with('scales')->orderBy('sort_order')->get();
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
        $activeWeightTotal = 0.0;
        $activeCount = 0;
        foreach ($codes as $code) {
            $isActive = ! empty($payload['active'][$code]);
            $isBonus = ! empty($payload['bonus'][$code]);
            // Kriteria bonus tidak masuk bobot dan nilai V: hanya kriteria aktif yang masuk skor dihitung 100%.
            if ($isActive && ! $isBonus) {
                $activeCount++;
                if (! isset($payload['weights'][$code])) {
                    $errors["weights.$code"] = "Kriteria $code: bobot wajib diisi (atau tandai sebagai bonus).";
                }
                $activeWeightTotal += (float) ($payload['weights'][$code] ?? 0);
            }
            $mins = array_map('floatval', array_values($payload['scales'][$code] ?? []));
            if (count($mins) !== 5 || $mins[0] !== 0.0) {
                $errors["scales.$code"] = "Kriteria $code: batas bawah rating 1 harus 0.";
            }
            for ($i = 1; $i < count($mins); $i++) {
                if ($mins[$i] <= $mins[$i - 1]) {
                    $errors["scales.$code"] = "Kriteria $code: batas bawah harus naik tegas dari rating 1 ke rating 5.";
                    break;
                }
            }
        }
        if ($activeCount === 0) {
            $errors['active'] = 'Minimal satu kriteria harus aktif dan masuk skor (bukan bonus).';
        } elseif (abs($activeWeightTotal - 100) > 0.01) {
            $errors['weights'] = 'Jumlah bobot kriteria aktif yang masuk skor (bukan bonus) harus tepat 100% (sekarang '.rtrim(rtrim(number_format($activeWeightTotal, 2, '.', ''), '0'), '.').'%).';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($criteria, $payload): void {
            foreach ($criteria as $criterion) {
                $isBonus = ! empty($payload['bonus'][$criterion->code]);
                $criterion->update([
                    'weight' => $isBonus ? 0 : round(((float) ($payload['weights'][$criterion->code] ?? 0)) / 100, 4),
                    'is_active' => ! empty($payload['active'][$criterion->code]),
                    'is_bonus' => $isBonus,
                    'updated_by' => auth()->id(),
                ]);
                $mins = array_values($payload['scales'][$criterion->code]);
                foreach ($criterion->scales as $scale) {
                    $scale->update(['min_value' => (float) $mins[$scale->rating - 1], 'updated_by' => auth()->id()]);
                }
            }
        });
        app(ActivityLogService::class)->log('saw_criteria', 'update', 'HRD update kriteria SAW', null, ['weights' => $payload['weights'], 'bonus' => $payload['bonus'] ?? []]);

        return redirect()->route('hrd.saw.criteria')->with('success', 'Kriteria SAW berhasil disimpan. Hasil yang sudah dihitung tidak berubah sampai dihitung ulang.');
    }
}
