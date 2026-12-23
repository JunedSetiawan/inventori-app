<?php

namespace Tests\Feature;

use App\Models\Inventori;
use App\Models\Purchase;
use App\Models\Sales;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryAppTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function item(int $stock = 10, int $price = 1000): Inventori
    {
        return Inventori::create(['name' => 'Item ' . uniqid(), 'price' => $price, 'stock' => $stock]);
    }

    private function sale(User $owner, Inventori $item, int $qty): Sales
    {
        $sale = Sales::create(['date' => '2026-12-01', 'user_id' => $owner->id]);
        $sale->salesDetail()->create(['inventori_id' => $item->id, 'qty' => $qty, 'price' => $item->price]);
        $item->decrement('stock', $qty);

        return $sale;
    }

    // --- access -----------------------------------------------------------

    public function test_guests_are_redirected_to_login(): void
    {
        foreach (['/dashboard', '/inventory', '/user', '/sales', '/purchase'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_each_role_sees_only_its_menus(): void
    {
        $matrix = [
            'super-admin' => ['/inventory' => 200, '/user' => 200, '/sales' => 200, '/purchase' => 200, '/inventory/create' => 200, '/user/create' => 200],
            'manager' => ['/inventory' => 200, '/user' => 200, '/sales' => 200, '/purchase' => 200, '/inventory/create' => 403, '/user/create' => 403, '/sale/create' => 403],
            'sales' => ['/inventory' => 403, '/user' => 403, '/sales' => 200, '/purchase' => 403, '/sale/create' => 200, '/sale/history' => 200],
            'purchase' => ['/inventory' => 403, '/user' => 403, '/sales' => 403, '/purchase' => 200, '/purchases/create' => 200, '/purchases/history' => 200],
        ];

        foreach ($matrix as $role => $urls) {
            $user = $this->user($role);
            foreach ($urls as $url => $status) {
                $this->actingAs($user)->get($url)->assertStatus($status, "$role $url");
            }
        }
    }

    public function test_sales_user_cannot_edit_someone_elses_sale(): void
    {
        $item = $this->item();
        $sale = $this->sale($this->user('sales'), $item, 1);

        $this->actingAs($this->user('sales'))->get(route('sales.edit', $sale))->assertForbidden();
    }

    // --- sales ------------------------------------------------------------

    public function test_sale_with_insufficient_stock_is_not_saved_at_all(): void
    {
        $a = $this->item(10);
        $b = $this->item(1);

        $this->actingAs($this->user('sales'))->post(route('sales.store'), [
            'date' => '2026-12-01',
            'field' => [
                ['inventori_id' => $a->id, 'qty' => 3, 'price' => 1000],
                ['inventori_id' => $b->id, 'qty' => 5, 'price' => 1000],
            ],
        ])->assertSessionHasErrors();

        $this->assertSame(0, Sales::count());
        $this->assertSame(10, $a->fresh()->stock);
        $this->assertSame(1, $b->fresh()->stock);
    }

    public function test_sale_rejects_zero_or_negative_quantity(): void
    {
        $item = $this->item(10);

        $this->actingAs($this->user('sales'))->post(route('sales.store'), [
            'date' => '2026-12-01',
            'field' => [['inventori_id' => $item->id, 'qty' => -5, 'price' => 1000]],
        ])->assertSessionHasErrors('field.0.qty');

        $this->assertSame(10, $item->fresh()->stock);
    }

    public function test_sale_reduces_stock(): void
    {
        $item = $this->item(10);

        $this->actingAs($this->user('sales'))->post(route('sales.store'), [
            'date' => '2026-12-01',
            'field' => [['inventori_id' => $item->id, 'qty' => 4, 'price' => 1000]],
        ])->assertRedirect(route('sales.index'));

        $this->assertSame(6, $item->fresh()->stock);
    }

    public function test_updating_a_sale_keeps_its_owner_and_rolls_back_on_failure(): void
    {
        $item = $this->item(10);
        $owner = $this->user('sales');
        $sale = $this->sale($owner, $item, 2); // stock 8

        // Asking for more than the stock leaves everything as it was.
        $this->actingAs($this->user('super-admin'))->put(route('sales.update', $sale), [
            'date' => '2026-12-02',
            'field' => [['inventori_id' => $item->id, 'qty' => 50, 'price' => 1000]],
        ])->assertSessionHasErrors();

        $this->assertSame(8, $item->fresh()->stock);
        $this->assertSame(1, $sale->salesDetail()->count());

        $this->actingAs($this->user('super-admin'))->put(route('sales.update', $sale), [
            'date' => '2026-12-02',
            'field' => [['inventori_id' => $item->id, 'qty' => 5, 'price' => 1000]],
        ])->assertRedirect(route('sales.index'));

        $this->assertSame(5, $item->fresh()->stock);
        $this->assertSame($owner->id, $sale->fresh()->user_id);
    }

    // --- purchases --------------------------------------------------------

    public function test_deleting_a_purchase_that_was_already_sold_is_refused(): void
    {
        $item = $this->item(0);
        $buyer = $this->user('purchase');

        $this->actingAs($buyer)->post(route('purchase.store'), [
            'date' => '2026-12-01',
            'field' => [['inventori_id' => $item->id, 'qty' => 5, 'price' => 800]],
        ])->assertRedirect(route('purchase.index'));
        $this->assertSame(5, $item->fresh()->stock);

        $this->sale($this->user('sales'), $item->fresh(), 4); // stock 1

        $purchase = Purchase::first();
        $this->actingAs($buyer)->delete(route('purchase.destroy', $purchase));

        $this->assertNotNull($purchase->fresh());
        $this->assertSame(1, $item->fresh()->stock);
    }

    // --- inventory --------------------------------------------------------

    public function test_inventory_rejects_negative_numbers(): void
    {
        $this->actingAs($this->user('super-admin'))->post(route('inventory.store'), [
            'name' => 'Broken', 'price' => -1, 'stock' => -3,
        ])->assertSessionHasErrors(['price', 'stock']);

        $this->assertSame(0, Inventori::count());
    }

    public function test_inventory_used_in_a_transaction_cannot_be_deleted(): void
    {
        $item = $this->item(10);
        $this->sale($this->user('sales'), $item, 1);

        $this->actingAs($this->user('super-admin'))->delete(route('inventory.destroy', $item));

        $this->assertNotNull($item->fresh());
        $this->assertSame(1, Sales::first()->salesDetail()->count());
    }

    // --- users ------------------------------------------------------------

    public function test_user_email_must_be_unique(): void
    {
        $admin = $this->user('super-admin');
        $taken = $this->user('sales');

        $this->actingAs($admin)->post(route('user.store'), [
            'name' => 'Dup', 'email' => $taken->email, 'password' => 'password123', 'role' => 'sales',
        ])->assertSessionHasErrors('email');

        $other = $this->user('purchase');
        $this->actingAs($admin)->put(route('user.update', $other), [
            'name' => $other->name, 'email' => $taken->email, 'role' => 'purchase',
        ])->assertSessionHasErrors('email');

        // Saving a user with their own email is fine.
        $this->actingAs($admin)->put(route('user.update', $other), [
            'name' => 'Renamed', 'email' => $other->email, 'role' => 'purchase',
        ])->assertSessionHasNoErrors();
    }

    public function test_users_with_transactions_or_super_admins_cannot_be_deleted(): void
    {
        $admin = $this->user('super-admin');
        $seller = $this->user('sales');
        $this->sale($seller, $this->item(), 1);

        $this->actingAs($admin)->delete(route('user.destroy', $seller));
        $this->assertNotNull($seller->fresh());
        $this->assertSame(1, Sales::count());

        $otherAdmin = $this->user('super-admin');
        $this->actingAs($admin)->delete(route('user.destroy', $otherAdmin))->assertForbidden();

        $idle = $this->user('purchase');
        $this->actingAs($admin)->delete(route('user.destroy', $idle));
        $this->assertNull($idle->fresh());
    }

    // --- dashboard --------------------------------------------------------

    public function test_dashboard_reports_are_scoped_to_the_role(): void
    {
        $item = $this->item(50, 2000);
        $seller = $this->user('sales');
        $other = $this->user('sales');
        $mine = Sales::create(['date' => now()->toDateString(), 'user_id' => $seller->id]);
        $mine->salesDetail()->create(['inventori_id' => $item->id, 'qty' => 3, 'price' => 2000]);
        $theirs = Sales::create(['date' => now()->toDateString(), 'user_id' => $other->id]);
        $theirs->salesDetail()->create(['inventori_id' => $item->id, 'qty' => 5, 'price' => 2000]);

        $this->actingAs($seller)->get('/dashboard')->assertOk()
            ->assertSee($mine->number)->assertDontSee($theirs->number)
            ->assertSee('Rp 6.000')->assertDontSee('Purchase spending');

        $this->actingAs($this->user('manager'))->get('/dashboard')->assertOk()
            ->assertSee($mine->number)->assertSee($theirs->number)
            ->assertSee('Rp 16.000')->assertSee('Purchase spending');

        $this->actingAs($this->user('purchase'))->get('/dashboard')->assertOk()
            ->assertDontSee($mine->number)->assertDontSee('Best-selling items');
    }
}
