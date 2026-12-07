<?php

namespace App\Http\Controllers;

use App\Models\HargaSilinda;
use App\Models\SilindaCommodity;
use App\Models\SilindaSetting;
use App\Services\SilindaSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SilindaController extends Controller
{
    public function index(Request $request): Response
    {
        $today = now('Asia/Jakarta')->toDateString();

        $availableDates = HargaSilinda::query()
            ->select('date')
            ->distinct()
            ->orderByDesc('date')
            ->limit(60)
            ->pluck('date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->values()
            ->all();

        $requestedDate = trim((string) $request->query('date', ''));
        $selectedDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDate)
            ? $requestedDate
            : ($availableDates[0] ?? $today);

        $managedCommodities = SilindaCommodity::query()
            ->orderBy('order')
            ->orderBy('id')
            ->get();

        $activeCommodities = $managedCommodities->where('is_active', true)->values();

        $records = HargaSilinda::query()
            ->where('location_id', SilindaSyncService::DEFAULT_LOCATION_ID)
            ->whereDate('date', $selectedDate)
            ->get()
            ->keyBy('commodity_id');

        $prevDate = HargaSilinda::query()
            ->where('location_id', SilindaSyncService::DEFAULT_LOCATION_ID)
            ->whereDate('date', '<', $selectedDate)
            ->max('date');

        $prevRecords = $prevDate
            ? HargaSilinda::query()
                ->where('location_id', SilindaSyncService::DEFAULT_LOCATION_ID)
                ->whereDate('date', $prevDate)
                ->get()
                ->keyBy('commodity_id')
            : collect();

        $rows = $activeCommodities->map(function (SilindaCommodity $comm) use ($records, $prevRecords): array {
            /** @var HargaSilinda|null $rec */
            $rec = $records->get($comm->commodity_id);
            /** @var HargaSilinda|null $prev */
            $prev = $prevRecords->get($comm->commodity_id);

            $price = $rec ? (float) $rec->price : null;
            $prevPrice = $prev ? (float) $prev->price : null;
            $diff = ($price !== null && $prevPrice !== null && $prevPrice > 0 && $price > 0)
                ? $price - $prevPrice
                : null;

            return [
                'id' => $rec?->id,
                'silinda_commodity_id' => $comm->id,
                'commodity_id' => $comm->commodity_id,
                'commodity_name' => $comm->name,
                'unit' => $comm->unit,
                'image_url' => $comm->image_url,
                'price' => $price,
                'prev_price' => $prevPrice,
                'diff' => $diff,
                'synced_at' => $rec?->synced_at
                    ? $rec->synced_at->copy()->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB'
                    : null,
            ];
        })->values();

        $commoditiesPayload = $managedCommodities->map(fn (SilindaCommodity $c): array => [
            'id' => $c->id,
            'commodity_id' => (int) $c->commodity_id,
            'name' => $c->name,
            'unit' => $c->unit,
            'image' => $c->image,
            'image_url' => $c->image_url,
            'order' => (int) $c->order,
            'is_active' => (bool) $c->is_active,
        ])->values();

        $lastSyncedAt = HargaSilinda::max('synced_at');
        $setting = SilindaSetting::getOrCreate();
        $scheduleLabel = $setting->auto_sync_enabled
            ? "{$setting->sync_time} WIB (Setiap Hari)"
            : "Nonaktif ({$setting->sync_time} WIB)";

        return Inertia::render('silinda/index', [
            'selectedDate' => $selectedDate,
            'prevDate' => $prevDate ? Carbon::parse($prevDate)->toDateString() : null,
            'availableDates' => $availableDates,
            'rows' => $rows,
            'commodities' => $commoditiesPayload,
            'scheduleSetting' => [
                'auto_sync_enabled' => (bool) $setting->auto_sync_enabled,
                'sync_time' => $setting->sync_time ?: '12:30',
                'push_token' => $setting->push_token,
                'last_auto_sync_date' => $setting->last_auto_sync_date?->format('Y-m-d'),
                'last_auto_sync_status' => $setting->last_auto_sync_status,
                'last_auto_sync_message' => $setting->last_auto_sync_message,
            ],
            'statistics' => [
                'total_records' => HargaSilinda::count(),
                'today_count' => HargaSilinda::whereDate('date', $today)->where('price', '>', 0)->count(),
                'selected_count' => $rows->filter(fn (array $r) => ($r['price'] ?? 0) > 0)->count(),
                'total_commodities' => $activeCommodities->count(),
                'managed_count' => $managedCommodities->count(),
                'location_label' => 'Pasar Indramayu (ID: '.SilindaSyncService::DEFAULT_LOCATION_ID.')',
                'schedule_label' => $scheduleLabel,
                'last_synced_at' => $lastSyncedAt
                    ? Carbon::parse($lastSyncedAt)->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB'
                    : null,
            ],
        ]);
    }

    public function updateSchedule(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'auto_sync_enabled' => ['required', 'boolean'],
            'sync_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
        ], [
            'sync_time.required' => 'Jam sinkronisasi wajib diisi.',
            'sync_time.regex' => 'Format jam harus HH:MM (contoh: 12:30).',
        ]);

        $setting = SilindaSetting::getOrCreate();
        $enabled = $request->boolean('auto_sync_enabled');

        $setting->update([
            'auto_sync_enabled' => $enabled,
            'sync_time' => $validated['sync_time'],
        ]);

        $msg = $enabled
            ? "Jadwal otomatis Silinda disimpan: setiap hari pukul {$validated['sync_time']} WIB."
            : 'Sinkronisasi otomatis harian Silinda dinonaktifkan.';

        return back()->with('success', $msg);
    }

    public function regenerateToken(): RedirectResponse
    {
        $setting = SilindaSetting::getOrCreate();
        $setting->update([
            'push_token' => Str::random(48),
        ]);

        return back()->with('success', 'Token Push Silinda berhasil diperbarui.');
    }

    public function sync(Request $request, SilindaSyncService $syncService): RedirectResponse
    {
        @set_time_limit(120);

        $today = now('Asia/Jakarta')->toDateString();
        $validated = $request->validate([
            'begin' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $begin = $validated['begin'] ?? $today;
        $end = $validated['end'] ?? $begin;

        $result = $syncService->syncDateRange($begin, $end);

        if ($result['ok']) {
            return back()->with('success', $result['message']);
        }

        return back()->with('error', $result['message']);
    }

    public function storeCommodity(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'commodity_id' => ['required', 'integer', 'min:1', Rule::unique('silinda_commodities', 'commodity_id')],
            'name' => ['required', 'string', 'max:150'],
            'unit' => ['required', 'string', 'max:30'],
            'order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'max:2048'],
        ], [
            'commodity_id.required' => 'ID Komoditas Silinda wajib diisi.',
            'commodity_id.unique' => 'ID Komoditas Silinda sudah terdaftar.',
            'name.required' => 'Nama komoditas wajib diisi.',
            'unit.required' => 'Satuan wajib diisi.',
            'image.image' => 'File harus berupa gambar (JPG/PNG/WebP).',
            'image.max' => 'Ukuran gambar maksimal 2 MB.',
        ]);

        $order = isset($validated['order']) && $validated['order'] !== null && $validated['order'] !== ''
            ? (int) $validated['order']
            : ((int) SilindaCommodity::max('order') + 1);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('silinda-commodities', 'public');
        }

        $item = SilindaCommodity::create([
            'commodity_id' => (int) $validated['commodity_id'],
            'name' => trim($validated['name']),
            'unit' => trim($validated['unit']),
            'image' => $imagePath,
            'order' => $order,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', "Komoditas Silinda '{$item->name}' berhasil ditambahkan.");
    }

    public function updateCommodity(Request $request, SilindaCommodity $silindaCommodity): RedirectResponse
    {
        $validated = $request->validate([
            'commodity_id' => [
                'required',
                'integer',
                'min:1',
                Rule::unique('silinda_commodities', 'commodity_id')->ignore($silindaCommodity->id),
            ],
            'name' => ['required', 'string', 'max:150'],
            'unit' => ['required', 'string', 'max:30'],
            'order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
        ], [
            'commodity_id.required' => 'ID Komoditas Silinda wajib diisi.',
            'commodity_id.unique' => 'ID Komoditas Silinda sudah terdaftar.',
            'name.required' => 'Nama komoditas wajib diisi.',
            'unit.required' => 'Satuan wajib diisi.',
            'image.image' => 'File harus berupa gambar (JPG/PNG/WebP).',
            'image.max' => 'Ukuran gambar maksimal 2 MB.',
        ]);

        if ($request->boolean('remove_image')) {
            if ($silindaCommodity->image && Storage::disk('public')->exists($silindaCommodity->image)) {
                Storage::disk('public')->delete($silindaCommodity->image);
            }
            $silindaCommodity->image = null;
        } elseif ($request->hasFile('image')) {
            if ($silindaCommodity->image && Storage::disk('public')->exists($silindaCommodity->image)) {
                Storage::disk('public')->delete($silindaCommodity->image);
            }
            $silindaCommodity->image = $request->file('image')->store('silinda-commodities', 'public');
        }

        $silindaCommodity->commodity_id = (int) $validated['commodity_id'];
        $silindaCommodity->name = trim($validated['name']);
        $silindaCommodity->unit = trim($validated['unit']);
        $silindaCommodity->order = isset($validated['order']) && $validated['order'] !== null && $validated['order'] !== ''
            ? (int) $validated['order']
            : $silindaCommodity->order;
        $silindaCommodity->is_active = $request->boolean('is_active', $silindaCommodity->is_active);
        $silindaCommodity->save();

        return back()->with('success', "Komoditas Silinda '{$silindaCommodity->name}' berhasil diperbarui.");
    }

    public function destroyCommodity(SilindaCommodity $silindaCommodity): RedirectResponse
    {
        $name = $silindaCommodity->name;

        if ($silindaCommodity->image && Storage::disk('public')->exists($silindaCommodity->image)) {
            Storage::disk('public')->delete($silindaCommodity->image);
        }

        $silindaCommodity->delete();

        return back()->with('success', "Komoditas Silinda '{$name}' berhasil dihapus.");
    }
}
