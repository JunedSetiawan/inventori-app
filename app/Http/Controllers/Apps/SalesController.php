<?php

namespace App\Http\Controllers\Apps;

use App\Http\Controllers\Controller;
use App\Models\Inventori;
use App\Models\Sales;
use App\Tables\Sale;
use App\Tables\SaleHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use ProtoneMedia\Splade\Facades\Toast;

class SalesController extends Controller
{
    /**
     * Display the sales index page.
     */
    public function index(): View
    {
        $this->spladeTitle('Sales');
        $this->authorize('viewAny', Sales::class);

        return view('pages.sales.index', [
            'sales' => Sale::class,
        ]);
    }

    /**
     * Display the form for creating a new sales record.
     */
    public function create(): View
    {
        $this->spladeTitle('Create Sales');
        $this->authorize('create', Sales::class);

        return view('pages.sales.create');
    }

    /**
     * Store a new sale and take the items out of stock.
     *
     * Everything runs in one transaction: if any item lacks stock, nothing is saved.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Sales::class);
        $data = $this->validateSale($request);

        DB::transaction(function () use ($data) {
            $sales = Sales::create([
                'date' => $data['date'],
                'user_id' => auth()->id(),
            ]);

            $this->addItems($sales, $data['field']);
        });

        Toast::message('Data Sales Successfully Added')->autoDismiss(5);

        return redirect()->route('sales.index');
    }

    /**
     * Display the details of a sales record.
     */
    public function show(Sales $sales): View
    {
        $this->spladeTitle('Detail Sales');
        $this->authorize('viewAny', Sales::class);

        return view('pages.sales.show', [
            'sale' => $sales->load('salesDetail.inventori', 'user'),
        ]);
    }

    /**
     * Edit a sales record.
     */
    public function edit(Sales $sales): View
    {
        $this->spladeTitle('Edit Sales');
        $this->authorize('update', $sales);

        return view('pages.sales.edit', [
            'sale' => $sales->load('salesDetail'),
        ]);
    }

    /**
     * Replace the items of a sale, keeping its original owner.
     *
     * The old items go back into stock first; if the new items lack stock the
     * whole change is rolled back.
     */
    public function update(Request $request, Sales $sales): RedirectResponse
    {
        $this->authorize('update', $sales);
        $data = $this->validateSale($request);

        DB::transaction(function () use ($sales, $data) {
            $this->returnItemsToStock($sales);
            $sales->salesDetail()->delete();

            $sales->update(['date' => $data['date']]);
            $this->addItems($sales, $data['field']);
        });

        Toast::message('Data Sales Successfully Updated')->autoDismiss(5);

        return redirect()->route('sales.index');
    }

    /**
     * Delete a sales record and put its items back into stock.
     */
    public function destroy(Sales $sales): RedirectResponse
    {
        $this->authorize('delete', $sales);

        DB::transaction(function () use ($sales) {
            $this->returnItemsToStock($sales);
            $sales->delete();
        });

        Toast::message('Data Sales Successfully Deleted')->autoDismiss(5);

        return redirect()->route('sales.index');
    }

    /**
     * Display the sales made by the current user.
     */
    public function history(): View
    {
        $this->spladeTitle('Sales History');
        $this->authorize('viewAny', Sales::class);

        return view('pages.sales.history', [
            'sales' => SaleHistory::class,
        ]);
    }

    private function validateSale(Request $request): array
    {
        return $request->validate([
            'date' => ['required', 'date'],
            'field' => ['required', 'array', 'min:1'],
            'field.*.inventori_id' => ['required', 'exists:inventories,id'],
            'field.*.qty' => ['required', 'integer', 'min:1'],
            'field.*.price' => ['required', 'numeric', 'min:0'],
        ]);
    }

    /**
     * Create the sale lines and take each item out of stock.
     *
     * @throws ValidationException when an item does not have enough stock
     */
    private function addItems(Sales $sales, array $lines): void
    {
        foreach (array_values($lines) as $i => $line) {
            $inventori = Inventori::lockForUpdate()->find($line['inventori_id']);

            if ($inventori->stock < $line['qty']) {
                Toast::warning("Stock of {$inventori->name} is not enough")->autoDismiss(5);

                throw ValidationException::withMessages([
                    "field.$i.qty" => "Only {$inventori->stock} {$inventori->name} left in stock.",
                ]);
            }

            $sales->salesDetail()->create([
                'inventori_id' => $inventori->id,
                'qty' => $line['qty'],
                'price' => $line['price'],
            ]);

            $inventori->decrement('stock', $line['qty']);
        }
    }

    private function returnItemsToStock(Sales $sales): void
    {
        foreach ($sales->salesDetail as $detail) {
            Inventori::whereKey($detail->inventori_id)->increment('stock', $detail->qty);
        }
    }
}
