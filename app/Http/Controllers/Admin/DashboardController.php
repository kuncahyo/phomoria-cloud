<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\PaymentTransaction;
use App\Models\Photo;
use App\Models\PhotoSession;
use App\Models\User;
use App\Models\VoucherRedemption;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $period = $request->query('period', '30d');
        if (!in_array($period, ['today', '7d', '30d', 'year'], true)) {
            $period = '30d';
        }

        $end = now()->endOfDay();
        $start = match ($period) {
            'today' => now()->startOfDay(),
            '7d' => now()->subDays(6)->startOfDay(),
            'year' => now()->startOfYear(),
            default => now()->subDays(29)->startOfDay(),
        };
        $days = $start->diffInDays($end) + 1;
        $previousEnd = $start->copy()->subSecond();
        $previousStart = $previousEnd->copy()->subDays($days - 1)->startOfDay();

        $selectedUserId = null;
        if ($user->isSuperAdmin() && $request->filled('user_id')) {
            $selectedUserId = User::query()->whereKey($request->integer('user_id'))->value('id');
            abort_unless($selectedUserId, 404);
        } elseif (!$user->isSuperAdmin()) {
            $selectedUserId = $user->id;
        }

        $scope = function ($query) use ($selectedUserId) {
            if ($selectedUserId) {
                $query->where('user_id', $selectedUserId);
            }
            return $query;
        };

        $sessions = $scope(PhotoSession::query());
        $transactions = $scope(PaymentTransaction::query());
        $voucherRedemptions = $scope(VoucherRedemption::query());
        $devices = $scope(Device::query());
        $availableDevices = (clone $devices)->orderBy('computer_name')->get(['id', 'computer_name', 'report_alias']);
        $selectedDeviceId = null;
        if ($request->filled('device_id')) {
            $selectedDeviceId = (clone $devices)->whereKey($request->integer('device_id'))->value('id');
        }
        $photos = Photo::query()->whereHas('session', function (Builder $query) use ($selectedUserId) {
            if ($selectedUserId) $query->where('user_id', $selectedUserId);
        });

        $sessionCount = (clone $sessions)->whereBetween('created_at', [$start, $end])->count();
        $previousSessions = (clone $sessions)->whereBetween('created_at', [$previousStart, $previousEnd])->count();
        $revenue = (clone $transactions)->where('status', 'PAID')->whereBetween('paid_at', [$start, $end])->sum('amount')
            + (clone $voucherRedemptions)->where('status', 'completed')->where('voucher_type', 'active')->whereBetween('completed_at', [$start, $end])->sum(DB::raw('ROUND(amount * (100 - COALESCE(discount_percent, 0)) / 100)'));
        $previousRevenue = (clone $transactions)->where('status', 'PAID')->whereBetween('paid_at', [$previousStart, $previousEnd])->sum('amount')
            + (clone $voucherRedemptions)->where('status', 'completed')->where('voucher_type', 'active')->whereBetween('completed_at', [$previousStart, $previousEnd])->sum(DB::raw('ROUND(amount * (100 - COALESCE(discount_percent, 0)) / 100)'));
        $secretVoucherCount = (clone $voucherRedemptions)->where('status', 'completed')->where('voucher_type', 'secret')->whereBetween('completed_at', [$start, $end])->count();
        $photoCount = (clone $photos)->whereBetween('photos.created_at', [$start, $end])->count();
        $deviceCount = (clone $devices)->count();
        $onlineCount = (clone $devices)->where('status', 'ACTIVE')->where('last_online', '>=', now()->subMinutes(10))->count();

        $sessionTrend = (clone $sessions)->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->whereBetween('created_at', [$start, $end])->groupByRaw('DATE(created_at)')->pluck('total', 'day');
        $paymentRevenueTrend = (clone $transactions)->selectRaw('DATE(paid_at) as day, SUM(amount) as total')
            ->where('status', 'PAID')->whereBetween('paid_at', [$start, $end])->whereNotNull('paid_at')
            ->groupByRaw('DATE(paid_at)')->pluck('total', 'day');
        $voucherRevenueTrend = (clone $voucherRedemptions)->selectRaw('DATE(completed_at) as day, SUM(ROUND(amount * (100 - COALESCE(discount_percent, 0)) / 100)) as total')
            ->where('status', 'completed')->where('voucher_type', 'active')->whereBetween('completed_at', [$start, $end])
            ->whereNotNull('completed_at')->groupByRaw('DATE(completed_at)')->pluck('total', 'day');
        $revenueTrend = [];
        foreach ($paymentRevenueTrend as $day => $amount) $revenueTrend[$day] = (int) $amount;
        foreach ($voucherRevenueTrend as $day => $amount) $revenueTrend[$day] = ($revenueTrend[$day] ?? 0) + (int) $amount;

        $labels = [];
        $sessionSeries = [];
        $revenueSeries = [];
        foreach (CarbonPeriod::create($start->copy()->startOfDay(), '1 day', $end->copy()->startOfDay()) as $date) {
            $key = $date->toDateString();
            $labels[] = $date->translatedFormat('d M');
            $sessionSeries[] = (int) ($sessionTrend[$key] ?? 0);
            $revenueSeries[] = (int) ($revenueTrend[$key] ?? 0);
        }

        $deviceSessions = (clone $sessions)->selectRaw('device_id, COUNT(*) as sessions')
            ->whereBetween('created_at', [$start, $end])->groupBy('device_id')->pluck('sessions', 'device_id');
        $paymentDeviceRevenue = (clone $transactions)->selectRaw('device_id, SUM(ROUND(amount * (100 - COALESCE(discount_percent, 0)) / 100)) as revenue')
            ->where('status', 'PAID')->whereBetween('paid_at', [$start, $end])
            ->groupBy('device_id')->pluck('revenue', 'device_id');
        $voucherDeviceRevenue = (clone $voucherRedemptions)->selectRaw('device_id, SUM(amount) as revenue')
            ->where('status', 'completed')->where('voucher_type', 'active')->whereBetween('completed_at', [$start, $end])
            ->groupBy('device_id')->pluck('revenue', 'device_id');
        $deviceRevenue = [];
        foreach ($paymentDeviceRevenue as $deviceId => $amount) $deviceRevenue[$deviceId] = (int) $amount;
        foreach ($voucherDeviceRevenue as $deviceId => $amount) $deviceRevenue[$deviceId] = ($deviceRevenue[$deviceId] ?? 0) + (int) $amount;

        $topDevices = (clone $devices)->get()->map(function (Device $device) use ($deviceSessions, $deviceRevenue) {
            $device->period_sessions = (int) ($deviceSessions[$device->id] ?? 0);
            $device->period_revenue = (int) ($deviceRevenue[$device->id] ?? 0);
            $device->is_online = $device->status === 'ACTIVE'
                && $device->last_online
                && $device->last_online->gte(now()->subMinutes(10));
            return $device;
        })->sortByDesc('period_revenue')->take(8)->values();

        $revenueDevices = $topDevices->filter(fn (Device $device) => $device->period_revenue > 0)->values();

        $recentPaymentsQuery = (clone $transactions)->with('device')
            ->whereBetween('created_at', [$start, $end]);
        $recentVouchersQuery = (clone $voucherRedemptions)->with('device')
            ->where('status', 'completed')->whereBetween('completed_at', [$start, $end]);
        if ($selectedDeviceId) {
            $recentPaymentsQuery->where('device_id', $selectedDeviceId);
            $recentVouchersQuery->where('device_id', $selectedDeviceId);
        }
        $recentPayments = $recentPaymentsQuery->latest()->limit(8)->get()
            ->map(fn ($item) => (object) ['device' => $item->device, 'amount' => $item->amount, 'status' => $item->status, 'created_at' => $item->created_at, 'source' => 'payment']);
        $recentVouchers = $recentVouchersQuery
            ->latest('completed_at')->limit(8)->get()
            ->map(fn ($item) => (object) [
                'device' => $item->device,
                'amount' => $item->voucher_type === 'secret'
                    ? 0
                    : (int) round($item->amount * (100 - (int) ($item->discount_percent ?? 0)) / 100),
                'status' => $item->voucher_type === 'secret' ? 'SECRET' : 'VOUCHER',
                'created_at' => $item->completed_at,
                'source' => 'voucher',
            ]);
        $recentTransactions = $recentPayments->concat($recentVouchers)->sortByDesc('created_at')->take(8)->values();
        $recentSessions = (clone $sessions)->with('device')
            ->whereBetween('created_at', [$start, $end])
            ->latest()->limit(8)->get();

        $growth = $previousRevenue > 0
            ? (($revenue - $previousRevenue) / $previousRevenue) * 100
            : null;

        return view('admin.dashboard', [
            'period' => $period,
            'start' => $start,
            'end' => $end,
            'users' => $user->isSuperAdmin() ? User::orderBy('name')->get(['id', 'name', 'email']) : collect(),
            'selectedUserId' => $selectedUserId,
            'availableDevices' => $availableDevices,
            'selectedDeviceId' => $selectedDeviceId,
            'isSuperAdmin' => $user->isSuperAdmin(),
            'sessionCount' => $sessionCount,
            'previousSessions' => $previousSessions,
            'secretVoucherCount' => $secretVoucherCount,
            'revenue' => (int) $revenue,
            'previousRevenue' => (int) $previousRevenue,
            'photoCount' => $photoCount,
            'deviceCount' => $deviceCount,
            'onlineCount' => $onlineCount,
            'growth' => $growth,
            'chartLabels' => $labels,
            'sessionSeries' => $sessionSeries,
            'revenueSeries' => $revenueSeries,
            'topDevices' => $topDevices,
            'revenueDevices' => $revenueDevices,
            'recentTransactions' => $recentTransactions,
            'recentSessions' => $recentSessions,
        ]);
    }
}
