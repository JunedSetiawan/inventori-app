<?php

namespace App\Http\Controllers;

use App\Models\Inventori;
use App\Models\Purchase;
use App\Models\Sales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public const LOW_STOCK = 10;

    private const CHART_DAYS = 14;

    /**
     * Show a report dashboard scoped to the user's role.
     *
     * Super admin and manager see every transaction; sales and purchase staff
     * see only the transactions they created.
     */
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $seesAll = $user->isSuperAdmin() || $user->isManager();
        $showSales = $seesAll || $user->isSales();
        $showPurchases = $seesAll || $user->isPurchase();

        $today = Carbon::today();
        $periodStart = $today->copy()->subDays(29);
        $previousStart = $today->copy()->subDays(59);
        $chartStart = $today->copy()->subDays(self::CHART_DAYS - 1);

        $scope = fn (string $table) => function ($query) use ($seesAll, $user, $table) {
            if (! $seesAll) {
                $query->where("$table.user_id", $user->id);
            }
        };

        $sales = $showSales ? $this->summary('sales', 'sales_details', 'sales_id', $scope('sales'), $periodStart, $previousStart) : null;
        $purchases = $showPurchases ? $this->summary('purchases', 'purchase_details', 'purchase_id', $scope('purchases'), $periodStart, $previousStart) : null;

        $days = collect(range(0, self::CHART_DAYS - 1))->map(fn ($i) => $chartStart->copy()->addDays($i)->toDateString());
        $salesDaily = $showSales ? $this->daily('sales', 'sales_details', 'sales_id', $scope('sales'), $chartStart) : collect();
        $purchasesDaily = $showPurchases ? $this->daily('purchases', 'purchase_details', 'purchase_id', $scope('purchases'), $chartStart) : collect();
        $chart = $days->map(fn ($day) => [
            'date' => $day,
            'sales' => (float) ($salesDaily[$day] ?? 0),
            'purchases' => (float) ($purchasesDaily[$day] ?? 0),
        ]);

        $topItems = $showSales
            ? DB::table('sales_details')
                ->join('sales', 'sales.id', '=', 'sales_details.sales_id')
                ->join('inventories', 'inventories.id', '=', 'sales_details.inventori_id')
                ->where($scope('sales'))
                ->where('sales.date', '>=', $periodStart->toDateString())
                ->groupBy('inventories.id', 'inventories.name')
                ->select('inventories.name', DB::raw('SUM(sales_details.qty) as qty'), DB::raw('SUM(sales_details.qty * sales_details.price) as revenue'))
                ->orderByDesc('qty')
                ->limit(5)
                ->get()
            : collect();

        $lowStock = Inventori::orderBy('stock')->orderBy('name')->limit(6)->get(['name', 'stock']);

        $stock = [
            'items' => Inventori::count(),
            'units' => (int) Inventori::sum('stock'),
            'value' => (float) Inventori::sum(DB::raw('stock * price')),
            'low' => Inventori::where('stock', '<=', self::LOW_STOCK)->count(),
        ];

        $recent = collect();
        if ($showSales) {
            $recent = $recent->merge($this->recent(Sales::query(), 'salesDetail', 'Sale', $seesAll, $user->id));
        }
        if ($showPurchases) {
            $recent = $recent->merge($this->recent(Purchase::query(), 'purchaseDetail', 'Purchase', $seesAll, $user->id));
        }
        $recent = $recent->sortByDesc('sort')->take(8)->values();

        return view('dashboard', [
            'seesAll' => $seesAll,
            'sales' => $sales,
            'purchases' => $purchases,
            'chart' => $chart,
            'topItems' => $topItems,
            'lowStock' => $lowStock,
            'stock' => $stock,
            'recent' => $recent,
            'lowStockLimit' => self::LOW_STOCK,
        ]);
    }

    /**
     * Totals for the last 30 days and the 30 days before, for the trend badge.
     */
    private function summary(string $table, string $details, string $key, callable $scope, Carbon $periodStart, Carbon $previousStart): array
    {
        $total = fn (Carbon $from, ?Carbon $to) => (float) DB::table($details)
            ->join($table, "$table.id", '=', "$details.$key")
            ->where($scope)
            ->where("$table.date", '>=', $from->toDateString())
            ->when($to, fn ($q) => $q->where("$table.date", '<', $to->toDateString()))
            ->sum(DB::raw("$details.qty * $details.price"));

        $current = $total($periodStart, null);
        $previous = $total($previousStart, $periodStart);

        return [
            'total' => $current,
            'count' => DB::table($table)->where($scope)->where('date', '>=', $periodStart->toDateString())->count(),
            'change' => $previous > 0 ? round(($current - $previous) / $previous * 100) : null,
        ];
    }

    private function daily(string $table, string $details, string $key, callable $scope, Carbon $from)
    {
        return DB::table($details)
            ->join($table, "$table.id", '=', "$details.$key")
            ->where($scope)
            ->where("$table.date", '>=', $from->toDateString())
            ->groupBy("$table.date")
            ->select("$table.date as day", DB::raw("SUM($details.qty * $details.price) as total"))
            ->pluck('total', 'day')
            ->mapWithKeys(fn ($total, $day) => [substr($day, 0, 10) => $total]);
    }

    private function recent(Builder $query, string $relation, string $type, bool $seesAll, int $userId)
    {
        return $query->with(['user:id,name', $relation])
            ->when(! $seesAll, fn ($q) => $q->where('user_id', $userId))
            ->latest('date')->latest('id')
            ->limit(8)
            ->get()
            ->map(fn ($trx) => [
                'type' => $type,
                'number' => $trx->number,
                'date' => $trx->date,
                'user' => $trx->user?->name,
                'items' => $trx->{$relation}->sum('qty'),
                'total' => $trx->{$relation}->sum(fn ($d) => $d->qty * $d->price),
                'url' => route($type === 'Sale' ? 'sales.show' : 'purchase.show', $trx->id),
                'sort' => $trx->date . sprintf('%010d', $trx->id),
            ]);
    }
}
