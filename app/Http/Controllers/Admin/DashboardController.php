<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Payments\PaymentService;
use App\Support\LocalTime;
use App\Support\DataScope;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(PaymentService $payments): View
    {
        // Same as the transactions page: never show a lapsed QR as "pending".
        $payments->expireLapsed();

        // Staff without "see everyone's data" get the figures of their own data.
        $scope = DataScope::current();
        $payments = fn () => $scope->payments(Payment::query());
        $accounts = fn () => $scope->accounts(PaymentAccount::query());

        $today = $payments()->where('created_at', '>=', LocalTime::startOfDay());

        $todayStats = (clone $today)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid")
            ->selectRaw("SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) as volume")
            ->selectRaw("SUM(CASE WHEN status = 'paid' THEN fee_amount ELSE 0 END) as fees")
            ->first();

        // Last 7 days (Pakistan time), oldest first, for the trend chart, the
        // mini charts on the stat cards and today's merchant ranking.
        $tz = LocalTime::TZ;
        $days = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = LocalTime::now()->subDays($i);
            $days[$d->format('Y-m-d')] = ['label' => $d->format('m-d'), 'orders' => 0, 'paid' => 0, 'volume' => 0.0];
        }
        $todayKey = LocalTime::now()->format('Y-m-d');
        $byMerchant = [];
        $statusToday = ['paid' => 0, 'pending' => 0, 'failed' => 0, 'expired' => 0];
        $since = LocalTime::now()->subDays(6)->startOfDay()->setTimezone(config('app.timezone'));
        foreach ($payments()->where('created_at', '>=', $since)->select(['id', 'merchant_id', 'created_at', 'status', 'amount'])->cursor() as $p) {
            $key = $p->created_at->timezone($tz)->format('Y-m-d');
            if (! isset($days[$key])) {
                continue;
            }
            $paid = $p->status === PaymentStatus::Paid;
            $days[$key]['orders']++;
            if ($paid) {
                $days[$key]['paid']++;
                $days[$key]['volume'] += (float) $p->amount;
            }
            if ($key === $todayKey) {
                $status = $p->status->value;
                $statusToday[$status] = ($statusToday[$status] ?? 0) + 1;
                if ($paid) {
                    $byMerchant[$p->merchant_id] = ($byMerchant[$p->merchant_id] ?? 0) + (float) $p->amount;
                }
            }
        }
        arsort($byMerchant);
        $byMerchant = array_slice($byMerchant, 0, 7, true);
        $names = Merchant::query()->whereIn('id', array_keys($byMerchant))->pluck('name', 'id');
        $ranking = collect($byMerchant)->map(fn ($volume, $id) => ['name' => $names[$id] ?? '#'.$id, 'volume' => $volume])->values();

        $trend = array_values($days);
        $yesterday = $trend[5];

        return view('admin.dashboard', [
            'periods' => $this->periods($payments),
            'trend' => $trend,
            'yesterday' => $yesterday,
            'ranking' => $ranking,
            'statusToday' => $statusToday,
            'stats' => [
                'today_total' => (int) $todayStats->total,
                'today_paid' => (int) $todayStats->paid,
                'today_volume' => (float) $todayStats->volume,
                'today_fees' => (float) $todayStats->fees,
                'success_rate' => $todayStats->total ? round($todayStats->paid / $todayStats->total * 100, 1) : 0,
                'pending' => $payments()->where('status', PaymentStatus::Pending->value)->where('expires_at', '>', now())->count(),
                'active_accounts' => $accounts()->usable()->count(),
                'total_accounts' => $accounts()->count(),
                'merchants' => $scope->merchants(Merchant::query())->where('is_active', true)->count(),
            ],
            'recent' => $payments()->with('merchant')->latest('id')->limit(10)->get(),
            'attention' => $accounts()->where('decode_status', '!=', 'decoded')->latest('id')->limit(5)->get(),
        ]);
    }

    /**
     * Today, the last 7 days, this month and this year (Pakistan time), in one
     * query: orders, paid orders, paid volume, fees and success rate.
     *
     * @param  \Closure(): \Illuminate\Database\Eloquent\Builder  $payments
     * @return array<string, array{label: string, range: string, total: int, paid: int, volume: float, fees: float, rate: float}>
     */
    private function periods(\Closure $payments): array
    {
        $now = LocalTime::now();
        $utc = config('app.timezone');
        $periods = [
            'today' => [__('Today'), $now->copy()->startOfDay(), $now->translatedFormat('j M')],
            'week' => [__('Last 7 days'), $now->copy()->subDays(6)->startOfDay(), $now->copy()->subDays(6)->translatedFormat('j M').' – '.$now->translatedFormat('j M')],
            'month' => [__('This month'), $now->copy()->startOfMonth(), $now->translatedFormat('F Y')],
            'year' => [__('This year'), $now->copy()->startOfYear(), $now->format('Y')],
        ];

        $query = $payments()->toBase()->where('created_at', '>=', min(array_column($periods, 1))->copy()->setTimezone($utc));
        foreach ($periods as $key => [, $from]) {
            $since = $from->copy()->setTimezone($utc);
            $query->selectRaw("SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as {$key}_total", [$since])
                ->selectRaw("SUM(CASE WHEN created_at >= ? AND status = 'paid' THEN 1 ELSE 0 END) as {$key}_paid", [$since])
                ->selectRaw("SUM(CASE WHEN created_at >= ? AND status = 'paid' THEN amount ELSE 0 END) as {$key}_volume", [$since])
                ->selectRaw("SUM(CASE WHEN created_at >= ? AND status = 'paid' THEN fee_amount ELSE 0 END) as {$key}_fees", [$since]);
        }
        $row = (array) $query->first();

        $out = [];
        foreach ($periods as $key => [$label, , $range]) {
            $total = (int) ($row["{$key}_total"] ?? 0);
            $paid = (int) ($row["{$key}_paid"] ?? 0);
            $out[$key] = [
                'label' => $label,
                'range' => $range,
                'total' => $total,
                'paid' => $paid,
                'volume' => (float) ($row["{$key}_volume"] ?? 0),
                'fees' => (float) ($row["{$key}_fees"] ?? 0),
                'rate' => $total ? round($paid / $total * 100, 1) : 0.0,
            ];
        }

        return $out;
    }
}
