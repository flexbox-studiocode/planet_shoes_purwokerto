<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesBulkArchive;
use App\Models\Promotion;
use App\Services\Admin\BulkArchiveService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PromotionController extends ResourceController
{
    use HandlesBulkArchive;

    protected function branchOwned(): bool
    {
        return true;
    }

    protected function model(): string
    {
        return Promotion::class;
    }

    protected function title(): string
    {
        return 'Voucher';
    }

    protected function routeName(): string
    {
        return 'admin.promotions';
    }

    protected function columns(): array
    {
        return ['code' => 'Kode', 'value' => 'Diskon', 'starts_at' => 'Mulai', 'ends_at' => 'Berakhir', 'used_count' => 'Penggunaan', 'is_active' => 'Status'];
    }

    protected function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Kode voucher', 'required' => true],
            ['name' => 'name', 'label' => 'Nama', 'required' => true],
            ['name' => 'type', 'label' => 'Tipe', 'type' => 'select', 'options' => ['percent' => 'Persen (%)', 'fixed' => 'Nominal (Rp)']],
            ['name' => 'value', 'label' => 'Nilai diskon', 'type' => 'text', 'required' => true, 'hint' => 'Diskon nominal: isi angka rupiah, contoh 25000 untuk Rp25.000. Diskon persen: isi angka 0–100, contoh 15 untuk 15%.'],
            ['name' => 'minimum_purchase', 'label' => 'Minimum belanja (Rp)', 'type' => 'text', 'hint' => 'Kosongkan bila voucher tanpa minimum belanja. Contoh: 150000 untuk Rp150.000.'],
            ['name' => 'starts_at', 'label' => 'Mulai', 'type' => 'date'],
            ['name' => 'ends_at', 'label' => 'Berakhir', 'type' => 'date'],
            ['name' => 'usage_limit', 'label' => 'Kuota penggunaan keseluruhan', 'type' => 'number', 'hint' => 'Kosongkan bila tanpa batas. Kuota dihitung dari seluruh pesanan yang memakai voucher ini, bukan per pelanggan.'],
            ['name' => 'is_active', 'label' => 'Aktif', 'type' => 'checkbox'],
        ];
    }

    protected function rules(Request $request, ?Model $record = null): array
    {
        if ($request->filled('code')) {
            $request->merge(['code' => mb_strtoupper(trim($request->string('code')))]);
        }

        // A fixed voucher accepts rupiah-formatted input ("Rp25.000" /
        // "25.000") while a percent voucher is a plain number 0-100 (a decimal
        // percentage like 10.5 must never be treated as rupiah grouping).
        $isPercent = $request->input('type') === 'percent';

        foreach (['value', 'minimum_purchase'] as $field) {
            $raw = $request->input($field);
            if (! is_string($raw)) {
                continue;
            }

            if ($field === 'value' && $isPercent) {
                $request->merge([$field => trim(str_replace('%', '', $raw))]);

                continue;
            }

            if ($field === 'minimum_purchase' || ! $isPercent) {
                if (preg_match('/[Rp.,\s]/i', $raw)) {
                    $request->merge([$field => Money::parseRupiahInput($raw)]);
                } else {
                    $request->merge([$field => trim($raw)]);
                }
            }
        }

        // Voucher validity is date-only in the admin (dd/mm/yyyy display, ISO
        // Y-m-d submitted). Accept both forms, validate the calendar date and
        // compare at day granularity so the end date is valid through 23:59:59
        // Asia/Jakarta without changing the legacy datetime columns.
        foreach (['starts_at', 'ends_at'] as $field) {
            $raw = $request->input($field);
            if ($raw === null || trim((string) $raw) === '') {
                $request->merge([$field => null]);

                continue;
            }
            $parsed = $this->parseDateOnly($raw);
            $request->merge([$field => $parsed ?? trim((string) $raw)]);
        }

        $dateRules = ['nullable', 'date_format:Y-m-d'];
        $endRules = ['nullable', 'date_format:Y-m-d'];
        if ($request->filled('starts_at')) {
            $endRules[] = 'after_or_equal:starts_at';
        }

        return [
            'code' => ['required', 'string', 'max:64', 'unique:promotions,code,'.($record?->id ?? 'NULL')],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:percent,fixed'],
            'value' => ['required', 'numeric', 'min:0.01', $isPercent ? 'max:100' : 'max:999999999'],
            'minimum_purchase' => ['nullable', 'numeric', 'min:0'],
            'starts_at' => $dateRules,
            'ends_at' => $endRules,
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function validated(Request $request, ?Model $record = null): array
    {
        $data = parent::validated($request, $record);

        $timezone = config('app.timezone', 'Asia/Jakarta');
        foreach (['starts_at', 'ends_at'] as $field) {
            if (empty($data[$field])) {
                $data[$field] = null;

                continue;
            }
            $date = Carbon::createFromFormat('Y-m-d', $data[$field], $timezone);
            $data[$field] = $field === 'starts_at' ? $date->startOfDay() : $date->endOfDay();
        }

        return $data;
    }

    private function parseDateOnly(mixed $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }
        $value = trim($raw);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
        }
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $value, $m)) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];

            return checkdate($month, $day, $year)
                ? sprintf('%04d-%02d-%02d', $year, $month, $day)
                : null;
        }

        return null;
    }

    public function bulkArchive(Request $request, BulkArchiveService $archiver): RedirectResponse|JsonResponse
    {
        $parsed = $archiver->parseIds($request);
        if ($parsed['ids'] === []) {
            return $this->bulkError($request, 'Pilih minimal satu voucher untuk diarsipkan.');
        }
        if (count($parsed['ids']) > BulkArchiveService::MAX_IDS) {
            return $this->bulkError($request, 'Maksimal '.BulkArchiveService::MAX_IDS.' voucher per permintaan.');
        }

        $user = $request->user();
        $result = $archiver->archive(Promotion::class, $parsed['ids'], function (Promotion $promotion) use ($user) {
            if (! $user?->belongsToBranch($promotion->branch_id)) {
                return $promotion->code.' bukan milik cabang Anda.';
            }
            if (! $promotion->is_active) {
                return $promotion->code.' sudah nonaktif.';
            }
            // Archive only: promotion_usages and existing orders stay intact.
            $promotion->update(['is_active' => false]);

            return null;
        });

        return $this->bulkSuccess($request, $archiver, $result, 'voucher', 'voucher');
    }
}
