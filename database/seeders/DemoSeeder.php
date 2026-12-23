<?php

namespace Database\Seeders;

use App\Models\Inventori;
use App\Models\Purchase;
use App\Models\Sales;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Fictional demo data: inventory items plus 20 days of sales and purchases.
 *
 * Needs the users from UserSeeder. It is not idempotent; to start over run
 * `php artisan migrate:fresh --seed` and then `php artisan db:seed --class=DemoSeeder`.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $salesUsers = User::where('role', 'sales')->pluck('id')->all();
        $purchaseUsers = User::where('role', 'purchase')->pluck('id')->all();

        if (! $salesUsers || ! $purchaseUsers) {
            $this->command->error('Run UserSeeder first: no sales or purchase users found.');

            return;
        }

        $items = [
            ['Kertas HVS A4 70gsm (rim)', 52000, 120],
            ['Tinta Printer Epson 003 Hitam', 85000, 40],
            ['Mouse Wireless Logitech M170', 145000, 35],
            ['Keyboard USB Standar', 95000, 28],
            ['Flashdisk 32GB', 75000, 60],
            ['Kabel HDMI 1.5m', 45000, 50],
            ['Stapler HD-10', 18000, 80],
            ['Pulpen Gel Hitam (box)', 36000, 70],
            ['Map Plastik Kancing', 3500, 300],
            ['Spidol Whiteboard', 9000, 150],
            ['Hardisk Eksternal 1TB', 825000, 12],
            ['Monitor LED 22 inch', 1450000, 8],
        ];

        $inventories = [];
        foreach ($items as [$name, $price, $stock]) {
            $inventories[] = Inventori::create([
                'code' => (string) Str::uuid(),
                'name' => $name,
                'price' => $price,
                'stock' => $stock,
            ]);
        }

        // Fixed seed so every run produces the same transactions.
        mt_srand(7);

        for ($day = 20; $day >= 1; $day--) {
            $date = now()->subDays($day)->toDateString();

            // A restock every third day, bought at 85% of the selling price.
            if ($day % 3 === 0) {
                $purchase = Purchase::create([
                    'date' => $date,
                    'user_id' => $purchaseUsers[$day % count($purchaseUsers)],
                ]);

                foreach (array_rand($inventories, 2) as $i) {
                    $qty = mt_rand(5, 20);
                    $purchase->purchaseDetail()->create([
                        'inventori_id' => $inventories[$i]->id,
                        'qty' => $qty,
                        'price' => round($inventories[$i]->price * 0.85),
                    ]);
                    $inventories[$i]->increment('stock', $qty);
                }
            }

            $sale = Sales::create([
                'date' => $date,
                'user_id' => $salesUsers[$day % count($salesUsers)],
            ]);

            foreach (array_rand($inventories, mt_rand(1, 3) + 1) as $i) {
                $qty = mt_rand(1, 6);

                // Same rule as SalesController: never sell more than the stock.
                if ($inventories[$i]->stock < $qty) {
                    continue;
                }

                $sale->salesDetail()->create([
                    'inventori_id' => $inventories[$i]->id,
                    'qty' => $qty,
                    'price' => $inventories[$i]->price,
                ]);
                $inventories[$i]->decrement('stock', $qty);
            }

            if (! $sale->salesDetail()->exists()) {
                $sale->delete();
            }
        }
    }
}
