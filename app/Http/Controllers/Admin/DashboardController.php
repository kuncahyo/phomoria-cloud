<?php

namespace App\\Http\\Controllers\\Admin;

use App\\Http\\Controllers\\Controller;
use App\\Models\\Device;
use App\\Models\\PaymentTransaction;
use App\\Models\\Photo;
use App\\Models\\PhotoSession;
use App\\Models\\User;
use Carbon\\Carbon;
use Carbon\\CarbonPeriod;
use Illuminate\\Database\\Eloquent\\Builder;
use Illuminate\\Http\\Request;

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
        $devices = $scope(Device::query());
        $photos = Photo::query()->whereHas('session', function (Builder $query) use ($selectedUserId) {
            if ($selectedUserId) $query->where('user_id', $selectedUserId);
        });

        $sessionCount = (clone $sessions)->whereBetween('created_at', [$start, $end])->count();
        $previousSessions = (clone $sessions)->whereBetween('created_at', [$previousStart, $previousEnd])->count();
        $revenue = (clone $transactions)->where('status', 'PAID')->whereBetween('paid_at', [$start, $end])->sum('amount');
        $previousRevenue = (clone $transactions)->where('status', 'PAID')->whereBetween('paid_at', [$previousStart, $previousEnd])->sum('amount');
        $photoCount = (clone $photos)->whereBetween('photos.created_at', [$start, $end])->count();
        $deviceCount = (clone $devices)->count();
        $onlineCount = (clone $devices)->where('status', 'ACTIVE')->where('last_online', '>=', now()->subMinutes(10))->count();

        $sessionTrend = (clone $sessions)->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->whereBetween('created_at', [$start, $end])->groupByRaw('DATE(created_at)')->pluck('total', 'day');
        $revenueTrend = (clone $transactions)->selectRaw('DATE(paid_at) as day, SUM(amount) as total')
            ->where('status', 'PAID')->whereBetween('paid_at', [$start, $end])->whereNotNull('paid_at')
            ->groupByRaw('DATE(paid_at)')->pluck('total', 'day');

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
        $deviceRevenue = (clone $transactions)->selectRaw('device_id, SUM(amount) as revenue')
            ->where('status', 'PAID')->whereBetween('paid_at', [$start, $end])
            ->groupBy('device_id')->pluck('revenue', 'device_id');

        $topDevices = (clone $devices)->get()->map(function (Device $device) use ($deviceSessions, $deviceRevenue) {
            $device->period_sessions = (int) ($deviceSessions[$device->id] ?? 0);
            $device->period_revenue = (int) ($deviceRevenue[$device->id] ?? 0);
            $device->is_online = $device->status === 'ACTIVE'
                && $device->last_online
                && $device->last_online->gte(now()->subMinutes(10));
            return $device;
        })->sortByDesc('period_revenue')->take(8)->values();

        $recentTransactions = (clone $transactions)->with('device')
            ->whereBetween('created_at', [$start, $end])
            ->latest()->limit(8)->get();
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
            'isSuperAdmin' => $user->isSuperAdmin(),
            'sessionCount' => $sessionCount,
            'previousSessions' => $previousSessions,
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
            'recentTransactions' => $recentTransactions,
            'recentSessions' => $recentSessions,
        ]);
    }
}
