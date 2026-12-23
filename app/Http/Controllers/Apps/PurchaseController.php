<?php

namespace App\Http\Controllers\Apps;

use App\Http\Controllers\Controller;
use App\Models\Inventori;
use App\Models\Purchase;
use App\Tables\PurchaseHistory;
use App\Tables\Purchases;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use ProtoneMedia\Splade\Facades\Toast;

class PurchaseController extends Controller
{
    /**
     * Display the purchase index page.
     */
    public function index(): View
    {
        $this->spladeTitle('Purchase');
        $this->authorize('viewAny', Purchase::class);

        return view('pages.purchase.index', [
            'purchases' => Purchases::class,
        ]);
    }

    /**
     * Display the form for creating a new purchase.
     */
    public function create(): View
    {
        $this->spladeTitle('Create Purchase');
        $this->authorize('create', Purchase::class);

        return view('pages.purchase.create');
    }

    /**
     * Store a new purchase and add the items to stock.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Purchase::class);
        $data = $this->validatePurchase($request);

        DB::transaction(function () use ($data) {
            $purchase = Purchase::create([
                'date' => $data['date'],
                'user_id' => auth()->id(),
            ]);

            $this->addItems($purchase, $data['field']);
        });

        Toast::message('Data Purchase Successfully Added')->autoDismiss(5);

        return redirect()->route('purchase.index');
    }

    /**
     * Display the details of a purchase.
     */
    public function show(Purchase $purchase): View
    {
        $this->spladeTitle('Detail Purchase');
        $this->authorize('viewAny', Purchase::class);

        return view('pages.purchase.show', [
            'purchase' => $purchase->load('purchaseDetail.inventori', 'user'),
        ]);
    }

    /**
     * Edit a purchase.
     */
    public function edit(Purchase $purchase): View
    {
        $this->spladeTitle('Edit Purchase');
        $this->authorize('update', $purchase);

        return view('pages.purchase.edit', [
            'purchase' => $purchase->load('purchaseDetail'),
        ]);
    }

    /**
     * Replace the items of a purchase, keeping its original owner.
     *
     * The old items are taken out of stock first, which is refused when they
     * have already been sold; the whole change is then rolled back.
     */
    public function update(Request $request, Purchase $purchase): RedirectResponse
    {
        $this->authorize('update', $purchase);
        $data = $this->validatePurchase($request);

        DB::transaction(function () use ($purchase, $data) {
            $this->removeItemsFromStock($purchase);
            $purchase->purchaseDetail()->delete();

            $purchase->update(['date' => $data['date']]);
            $this->addItems($purchase, $data['field']);
        });

        Toast::message('Data Purchase Successfully Updated')->autoDismiss(5);

        return redirect()->route('purchase.index');
    }

    /**
     * Delete a purchase and take its items back out of stock.
     */
    public function destroy(Purchase $purchase): RedirectResponse
    {
        $this->authorize('delete', $purchase);

        try {
            DB::transaction(function () use ($purchase) {
                $this->removeItemsFromStock($purchase);
                $purchase->delete();
            });
        } catch (ValidationException $e) {
            return redirect()->route('purchase.index');
        }

        Toast::message('Data Purchase Successfully Deleted')->autoDismiss(5);

        return redirect()->route('purchase.index');
    }

    /**
     * Display the purchases made by the current user.
     */
    public function history(): View
    {
        $this->spladeTitle('History Purchase');
        $this->authorize('viewAny', Purchase::class);

        return view('pages.purchase.history', [
            'purchases' => PurchaseHistory::class,
        ]);
    }

    private function validatePurchase(Request $request): array
    {
        return $request->validate([
            'date' => ['required', 'date'],
            'field' => ['required', 'array', 'min:1'],
            'field.*.inventori_id' => ['required', 'exists:inventories,id'],
            'field.*.qty' => ['required', 'integer', 'min:1'],
            'field.*.price' => ['required', 'numeric', 'min:0'],
        ]);
    }

    private function addItems(Purchase $purchase, array $lines): void
    {
        foreach ($lines as $line) {
            $purchase->purchaseDetail()->create([
                'inventori_id' => $line['inventori_id'],
                'qty' => $line['qty'],
                'price' => $line['price'],
            ]);

            Inventori::whereKey($line['inventori_id'])->increment('stock', $line['qty']);
        }
    }

    /**
     * Take the purchased items out of stock again.
     *
     * @throws ValidationException when part of an item has already been sold
     */
    private function removeItemsFromStock(Purchase $purchase): void
    {
        foreach ($purchase->purchaseDetail as $detail) {
            $inventori = Inventori::lockForUpdate()->find($detail->inventori_id);

            if ($inventori->stock < $detail->qty) {
                Toast::warning("{$inventori->name} from this purchase has already been sold, so it cannot be removed")->autoDismiss(5);

                throw ValidationException::withMessages([
                    'field' => "Only {$inventori->stock} {$inventori->name} left in stock, {$detail->qty} would be removed.",
                ]);
            }

            $inventori->decrement('stock', $detail->qty);
        }
    }
}
