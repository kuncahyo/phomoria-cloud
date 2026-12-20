<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\PaymentTransaction;
use App\Models\PhotoSession;
use App\Models\PrintRecord;
use App\Models\User;
use App\Models\VoucherRedemption;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    private function selectedUserId(Request $request): ?int
    {
        if (!$request->user()->isSuperAdmin()) {
            return (int) $request->user()->id;
        }

        return $request->filled('user_id') ? (int) $request->input('user_id') : null;
    }

    private function dateRange(Request $request): array
    {
        $start = $request->filled('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : now()->startOfMonth();
        $end = $request->filled('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : now()->endOfDay();

        if ($start->gt($end)) {
            abort(422, 'Tanggal awal tidak boleh melewati tanggal akhir.');
        }

        return [$start, $end];
    }

    private function baseQuery(Request $request, string $model)
    {
        $query = $model::query();
        $userId = $this->selectedUserId($request);
        if ($userId) $query->where('user_id', $userId);
        if ($request->filled('device_id')) $query->where('device_id', $request->integer('device_id'));
        return $query;
    }

    private function reportData(Request $request): array
    {
        [$start, $end] = $this->dateRange($request);
        $userId = $this->selectedUserId($request);
        $deviceId = $request->filled('device_id') ? $request->integer('device_id') : null;

        $payments = PaymentTransaction::query()->where('status', 'PAID')
            ->whereBetween('paid_at', [$start, $end]);
        $vouchers = VoucherRedemption::query()->where('status', 'completed')
            ->where('voucher_type', 'active')->whereBetween('completed_at', [$start, $end]);
        $prints = PrintRecord::query()->where('status', 'printed')
            ->whereBetween('printed_at', [$start, $end]);

        if ($userId) {
            $payments->where('user_id', $userId);
            $vouchers->where('user_id', $userId);
            $prints->where('user_id', $userId);
        }
        if ($deviceId) {
            $payments->where('device_id', $deviceId);
            $vouchers->where('device_id', $deviceId);
            $prints->where('device_id', $deviceId);
        }

        $paymentRevenue = (clone $payments)->sum('amount');
        $voucherRevenue = (clone $vouchers)->selectRaw('COALESCE(SUM(amount * (100 - discount_percent) / 100), 0) as total')->value('total') ?? 0;
        $printCount = (clone $prints)->sum('quantity');
        $paperCost = (clone $prints)->selectRaw('COALESCE(SUM(quantity * paper_cost_per_print), 0) as total')->value('total') ?? 0;

        $dailyRevenue = DB::query()->fromSub(
            (clone $payments)->selectRaw('DATE(paid_at) as day, amount')->unionAll(
                (clone $vouchers)->selectRaw('DATE(completed_at) as day, (amount * (100 - discount_percent) / 100) as amount')
            ),
            'revenue_rows'
        )->selectRaw('day, SUM(amount) as total')->groupBy('day')->orderByDesc('total')->get();

        $hourly = DB::query()->fromSub(
            (clone $payments)->selectRaw('HOUR(paid_at) as hour, amount')->unionAll(
                (clone $vouchers)->selectRaw('HOUR(completed_at) as hour, (amount * (100 - discount_percent) / 100) as amount')
            ),
            'revenue_hours'
        )->selectRaw('hour, SUM(amount) as total')->groupBy('hour')->orderByDesc('total')->first();

        $deviceRevenue = [];
        foreach ((clone $payments)->selectRaw('device_id, SUM(amount) as total')->groupBy('device_id')->get() as $row) {
            $deviceRevenue[$row->device_id] = (int) $row->total;
        }
        foreach ((clone $vouchers)->selectRaw('device_id, SUM(amount * (100 - discount_percent) / 100) as total')->groupBy('device_id')->get() as $row) {
            $deviceRevenue[$row->device_id] = ($deviceRevenue[$row->device_id] ?? 0) + (int) $row->total;
        }
        $devicePrints = (clone $prints)->selectRaw('device_id, SUM(quantity) as quantity, SUM(quantity * paper_cost_per_print) as cost')
            ->groupBy('device_id')->get()->keyBy('device_id');
        $devicePerformance = Device::query()
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->when($deviceId, fn ($q) => $q->whereKey($deviceId))
            ->orderBy('computer_name')->get()->map(function (Device $device) use ($deviceRevenue, $devicePrints) {
                $print = $devicePrints->get($device->id);
                $device->report_revenue = (int) ($deviceRevenue[$device->id] ?? 0);
                $device->report_print_count = (int) ($print->quantity ?? 0);
                $device->report_paper_cost = (int) ($print->cost ?? 0);
                $device->report_net_after_paper = $device->report_revenue - $device->report_paper_cost;
                return $device;
            })->sortByDesc('report_net_after_paper')->values();

        $records = (clone $this->baseQuery($request, PrintRecord::class))
            ->with(['device', 'photoSession', 'creator'])
            ->whereBetween('created_at', [$start, $end])
            ->latest()->paginate(20)->withQueryString();

        // Build one normalized row per paid QRIS transaction or completed voucher redemption.
        // Print records are aggregated separately by session to avoid multiplying revenue on joins.
        $transactionType = $request->input('transaction_type', 'all');
        abort_unless(in_array($transactionType, ['all', 'qris', 'voucher', 'voucher_secret'], true), 422);

        $paidTransactions = (clone $payments)->with('device')->orderByDesc('paid_at')->get();
        $completedRedemptions = VoucherRedemption::query()
            ->where('status', 'completed')
            ->whereBetween('completed_at', [$start, $end])
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->when($deviceId, fn ($q) => $q->where('device_id', $deviceId))
            ->with(['device', 'photoSession', 'voucherCode'])
            ->get();

        $clientSessionIds = $paidTransactions->pluck('client_session_id')->filter()->unique()->values();
        $deviceIds = $paidTransactions->pluck('device_id')->filter()->unique()->values();
        $matchedSessions = PhotoSession::query()
            ->whereIn('device_id', $deviceIds)
            ->whereIn('client_session_id', $clientSessionIds)
            ->get()
            ->keyBy(fn ($session) => $session->device_id . ':' . $session->client_session_id);

        $allSessionIds = $matchedSessions->pluck('id')
            ->merge($completedRedemptions->pluck('photo_session_id'))
            ->filter()->unique()->values();
        $sessionPrintRecords = PrintRecord::query()
            ->with('creator')
            ->whereIn('photo_session_id', $allSessionIds)
            ->orderByDesc('created_at')
            ->get()
            ->groupBy('photo_session_id');
        $printCostsBySession = PrintRecord::query()
            ->where('status', 'printed')
            ->whereBetween('printed_at', [$start, $end])
            ->whereIn('photo_session_id', $allSessionIds)
            ->selectRaw('photo_session_id, SUM(quantity) as quantity, SUM(quantity * paper_cost_per_print) as cost')
            ->groupBy('photo_session_id')
            ->get()->keyBy('photo_session_id');

        $transactionRows = collect();

        if (in_array($transactionType, ['all', 'qris'], true)) {
            foreach ($paidTransactions as $payment) {
                $session = $payment->client_session_id
                    ? $matchedSessions->get($payment->device_id . ':' . $payment->client_session_id)
                    : null;
                $print = $session ? $printCostsBySession->get($session->id) : null;
                $transactionRows->push((object) [
                    'id' => 'qris-' . $payment->id,
                    'sort_time' => $payment->paid_at ?? $payment->created_at,
                    'device' => $payment->device,
                    'session_name' => $session?->frame_name ?: ($session?->session_code ?? $payment->description ?? '—'),
                    'session_code' => $session?->session_code,
                    'photo_session_id' => $session?->id,
                    'print_records' => $session ? ($sessionPrintRecords->get($session->id) ?? collect()) : collect(),
                    'type' => 'QRIS',
                    'base_amount' => (int) $payment->amount,
                    'discount_percent' => 0,
                    'revenue' => (int) $payment->amount,
                    'print_quantity' => (int) ($print->quantity ?? 0),
                    'print_cost' => (int) ($print->cost ?? 0),
                    'voucher_redemption' => null,
                ]);
            }
        }

        if (in_array($transactionType, ['all', 'voucher', 'voucher_secret'], true)) {
            foreach ($completedRedemptions as $redemption) {
                $isSecret = $redemption->voucher_type === 'secret';
                if ($transactionType === 'voucher' && $isSecret) continue;
                if ($transactionType === 'voucher_secret' && !$isSecret) continue;

                $discount = $isSecret ? 100 : (int) $redemption->discount_percent;
                $print = $redemption->photo_session_id
                    ? $printCostsBySession->get($redemption->photo_session_id)
                    : null;

                $transactionRows->push((object) [
                    'id' => 'voucher-' . $redemption->id,
                    'sort_time' => $redemption->completed_at ?? $redemption->created_at,
                    'device' => $redemption->device,
                    'session_name' => $redemption->photoSession?->frame_name
                        ?: ($redemption->photoSession?->session_code ?? $redemption->voucherCode?->code ?? '—'),
                    'session_code' => $redemption->photoSession?->session_code,
                    'photo_session_id' => $redemption->photo_session_id,
                    'print_records' => $redemption->photo_session_id ? ($sessionPrintRecords->get($redemption->photo_session_id) ?? collect()) : collect(),
                    'type' => $isSecret ? 'Voucher Secret' : 'Voucher',
                    'base_amount' => (int) $redemption->amount,
                    'discount_percent' => $discount,
                    'revenue' => $isSecret ? 0 : (int) round($redemption->amount * (100 - $discount) / 100),
                    'print_quantity' => (int) ($print->quantity ?? 0),
                    'print_cost' => (int) ($print->cost ?? 0),
                    'voucher_redemption' => $isSecret ? null : $redemption,
                ]);
            }
        }

        $transactionRows = $transactionRows->sortByDesc('sort_time')->values();

        return [
            'start' => $start,
            'end' => $end,
            'paymentRevenue' => (int) $paymentRevenue,
            'voucherRevenue' => (int) $voucherRevenue,
            'revenue' => (int) ($paymentRevenue + $voucherRevenue),
            'printCount' => (int) $printCount,
            'paperCost' => (int) $paperCost,
            'netAfterPaper' => (int) ($paymentRevenue + $voucherRevenue - $paperCost),
            'bestDay' => $dailyRevenue->first(),
            'bestHour' => $hourly,
            'devicePerformance' => $devicePerformance,
            'records' => $records,
            'transactionRows' => $transactionRows,
            'transactionType' => $transactionType,
            'devices' => Device::query()->when($userId, fn ($q) => $q->where('user_id', $userId))
                ->orderBy('computer_name')->get(),
            'users' => $request->user()->isSuperAdmin() ? User::orderBy('name')->get(['id', 'name']) : collect(),
            'selectedUserId' => $userId,
            'deviceId' => $deviceId,
            'isSuperAdmin' => $request->user()->isSuperAdmin(),
        ];
    }

    public function index(Request $request)
    {
        return view('admin.reports.index', $this->reportData($request));
    }

    public function create(Request $request)
    {
        $userId = $this->selectedUserId($request) ?? ($request->user()->isSuperAdmin() ? null : $request->user()->id);
        $users = $request->user()->isSuperAdmin() ? User::orderBy('name')->get(['id', 'name']) : collect();
        $devices = Device::query()->when($userId, fn ($q) => $q->where('user_id', $userId))->orderBy('computer_name')->get();
        return view('admin.reports.form', [
            'record' => new PrintRecord([
                'device_id' => $request->integer('device_id') ?: null,
                'photo_session_id' => $request->integer('photo_session_id') ?: null,
                'quantity' => 1, 'paper_cost_per_print' => 1000, 'status' => 'printed', 'printed_at' => now(),
            ]),
            'devices' => $devices, 'users' => $users, 'selectedUserId' => $userId,
            'isSuperAdmin' => $request->user()->isSuperAdmin(), 'editing' => false,
        ]);
    }

    public function store(Request $request)
    {
        $userId = $this->selectedUserId($request);
        if (!$userId && $request->user()->isSuperAdmin()) {
            $request->validate(['user_id' => ['required', 'exists:users,id']]);
            $userId = (int) $request->input('user_id');
        }
        $userId ??= (int) $request->user()->id;

        $data = $this->validatedRecord($request, $userId);
        $data['user_id'] = $userId;
        $data['created_by'] = $request->user()->id;
        if ($data['status'] === 'unprinted') $data['printed_at'] = null;
        PrintRecord::create($data);

        return redirect()->route('admin.reports.index', $this->returnFilters($request, $userId))
            ->with('success', 'Data cetak berhasil ditambahkan. Ringkasan laporan telah diperbarui.');
    }

    public function edit(Request $request, PrintRecord $record)
    {
        $this->authorizeRecord($request, $record);
        $devices = Device::where('user_id', $record->user_id)->orderBy('computer_name')->get();
        return view('admin.reports.form', [
            'record' => $record, 'devices' => $devices,
            'users' => $request->user()->isSuperAdmin() ? User::orderBy('name')->get(['id', 'name']) : collect(),
            'selectedUserId' => $record->user_id,
            'isSuperAdmin' => $request->user()->isSuperAdmin(), 'editing' => true,
        ]);
    }

    public function update(Request $request, PrintRecord $record)
    {
        $this->authorizeRecord($request, $record);
        $userId = $record->user_id;
        $data = $this->validatedRecord($request, $userId);
        if ($data['status'] === 'unprinted') $data['printed_at'] = null;
        $record->update($data);

        return redirect()->route('admin.reports.index', $this->returnFilters($request, $userId))
            ->with('success', 'Data cetak berhasil diperbarui. Ringkasan laporan telah dihitung ulang.');
    }

    public function destroy(Request $request, PrintRecord $record)
    {
        $this->authorizeRecord($request, $record);
        $userId = $record->user_id;
        $record->delete();

        return redirect()->route('admin.reports.index', $this->returnFilters($request, $userId))
            ->with('success', 'Data cetak berhasil dihapus. Ringkasan laporan telah dihitung ulang.');
    }

    private function authorizeRecord(Request $request, PrintRecord $record): void
    {
        abort_unless($request->user()->isSuperAdmin() || $record->user_id === $request->user()->id, 403);
    }

    private function validatedRecord(Request $request, int $userId): array
    {
        $data = $request->validate([
            'device_id' => ['nullable', 'integer', 'exists:devices,id'],
            'photo_session_id' => ['nullable', 'integer', 'exists:photo_sessions,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'paper_cost_per_print' => ['required', 'integer', 'min:0', 'max:100000000'],
            'status' => ['required', 'in:printed,unprinted'],
            'printed_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        if (!empty($data['device_id'])) {
            abort_unless(Device::where('id', $data['device_id'])->where('user_id', $userId)->exists(), 422);
        }
        if (!empty($data['photo_session_id'])) {
            $session = PhotoSession::where('id', $data['photo_session_id'])->where('user_id', $userId)->firstOrFail();
            if (!empty($data['device_id'])) abort_unless($session->device_id == $data['device_id'], 422);
        }
        if ($data['status'] === 'printed' && empty($data['printed_at'])) $data['printed_at'] = now();
        return $data;
    }

    private function returnFilters(Request $request, int $userId): array
    {
        return array_filter([
            'user_id' => $request->user()->isSuperAdmin() ? $userId : null,
            'device_id' => $request->input('device_id'),
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
        ], fn ($value) => $value !== null && $value !== '');
    }

    public function export(Request $request): StreamedResponse
    {
        $data = $this->reportData($request);
        $transactions = $data['transactionRows'];
        $records = PrintRecord::query()->with(['device', 'photoSession', 'creator'])
            ->whereBetween('created_at', [$data['start'], $data['end']])
            ->when($data['selectedUserId'], fn ($q) => $q->where('user_id', $data['selectedUserId']))
            ->when($data['deviceId'], fn ($q) => $q->where('device_id', $data['deviceId']))
            ->orderBy('created_at')->get();

        $sheets = [
            'Ringkasan' => [
                ['LAPORAN BISNIS PHOMORIA'],
                ['Periode', $data['start']->format('d-m-Y') . ' s.d. ' . $data['end']->format('d-m-Y')],
                [],
                ['Metrik', 'Nilai'],
                ['Pendapatan QRIS', $data['paymentRevenue']],
                ['Pendapatan Voucher', $data['voucherRevenue']],
                ['Total Pendapatan', $data['revenue']],
                ['Jumlah Cetak Berhasil', $data['printCount']],
                ['Biaya Kertas', $data['paperCost']],
                ['Pendapatan Setelah Biaya Kertas', $data['netAfterPaper']],
            ],
            'Detail Transaksi' => [[
                'Waktu Transaksi', 'Perangkat', 'Alias', 'Nama Sesi', 'Kode Sesi',
                'Jenis Transaksi', 'Harga Dasar', 'Diskon (%)', 'Pendapatan',
                'Jumlah Cetak', 'Biaya Cetak (Rp)',
            ]],
            'Detail Cetak' => [[
                'Waktu Input', 'Perangkat', 'Alias', 'Nama Sesi', 'ID Sesi',
                'Jumlah Lembar', 'Biaya per Lembar (Rp)', 'Total Biaya (Rp)',
                'Status', 'Waktu Cetak', 'Diinput Oleh', 'Catatan',
            ]],
        ];

        foreach ($transactions as $row) {
            $sheets['Detail Transaksi'][] = [
                $row->sort_time?->format('d-m-Y H:i') ?? '',
                $row->device?->computer_name ?? '',
                $row->device?->report_alias ?? '',
                $row->session_name,
                $row->session_code ?? '',
                $row->type,
                $row->base_amount,
                $row->discount_percent,
                $row->revenue,
                $row->print_quantity,
                $row->print_cost,
            ];
        }

        foreach ($records as $record) {
            $sheets['Detail Cetak'][] = [
                $record->created_at?->format('d-m-Y H:i') ?? '',
                $record->device?->computer_name ?? '',
                $record->device?->report_alias ?? '',
                $record->photoSession?->frame_name ?? $record->photoSession?->session_code ?? '',
                $record->photo_session_id ?? '',
                $record->quantity,
                $record->paper_cost_per_print,
                $record->status === 'printed' ? $record->quantity * $record->paper_cost_per_print : 0,
                $record->status === 'printed' ? 'Sudah Print' : 'Belum Print',
                $record->printed_at?->format('d-m-Y H:i') ?? '',
                $record->creator?->name ?? '',
                $record->note ?? '',
            ];
        }

        $xmlEscape = static fn ($value) => htmlspecialchars((string) ($value ?? ''), ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $worksheetXml = static function (array $rows) use ($xmlEscape): string {
            $xml = '<Table>';
            foreach ($rows as $row) {
                $xml .= '<Row>';
                foreach ($row as $value) {
                    $type = is_int($value) || is_float($value) || (is_string($value) && $value !== '' && is_numeric($value))
                        ? 'Number' : 'String';
                    $xml .= '<Cell><Data ss:Type="' . $type . '">' . $xmlEscape($value) . '</Data></Cell>';
                }
                $xml .= '</Row>';
            }
            return $xml . '</Table>';
        };

        $filename = 'laporan-phomoria-' . $data['start']->format('Ymd') . '-' . $data['end']->format('Ymd') . '.xls';
        return response()->streamDownload(function () use ($sheets, $worksheetXml) {
            echo '<?xml version="1.0" encoding="UTF-8"?>';
            echo '<?mso-application progid="Excel.Sheet"?>';
            echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" '
                . 'xmlns:o="urn:schemas-microsoft-com:office:office" '
                . 'xmlns:x="urn:schemas-microsoft-com:office:excel" '
                . 'xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet" '
                . 'xmlns:html="http://www.w3.org/TR/REC-html40">';
            foreach ($sheets as $name => $rows) {
                echo '<Worksheet ss:Name="' . htmlspecialchars($name, ENT_XML1 | ENT_COMPAT, 'UTF-8') . '">';
                echo $worksheetXml($rows);
                echo '</Worksheet>';
            }
            echo '</Workbook>';
        }, $filename, ['Content-Type' => 'application/vnd.ms-excel; charset=UTF-8']);
    }

    public function updateDeviceAlias(Request $request, Device $device)
    {
        abort_unless($request->user()->isSuperAdmin() || $device->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'report_alias' => ['nullable', 'string', 'max:100'],
        ]);

        $device->report_alias = filled($data['report_alias'] ?? null)
            ? trim($data['report_alias'])
            : null;
        $device->save();

        return redirect()->route('admin.reports.index', $request->only([
            'user_id', 'device_id', 'start_date', 'end_date', 'transaction_type',
        ]))->with('success', 'Alias perangkat berhasil diperbarui.');
    }

    public function updateVoucherDiscount(Request $request, VoucherRedemption $redemption)
    {
        abort_unless($request->user()->isSuperAdmin() || $redemption->user_id === $request->user()->id, 403);
        abort_unless($redemption->status === 'completed', 422, 'Hanya redemption yang sudah selesai yang dapat diubah.');
        abort_unless($redemption->voucher_type === 'active', 422, 'Voucher Secret tidak dapat diubah melalui rincian voucher.');

        $data = $request->validate([
            'discount_percent' => ['required', 'integer', 'between:0,100'],
        ]);

        $redemption->discount_percent = (int) $data['discount_percent'];
        $redemption->save();

        return redirect()->route('admin.reports.index', $request->only([
            'user_id', 'device_id', 'start_date', 'end_date', 'transaction_type',
        ]))->with('success', 'Diskon voucher pada transaksi ini berhasil diperbarui.');
    }

}
