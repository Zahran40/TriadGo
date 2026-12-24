<?php

namespace Tests\Feature;

use App\Models\CheckoutOrder;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['midtrans.server_key' => 'test-key', 'midtrans.is_production' => false]);
        Http::preventStrayRequests();
        Http::fake([
            '*/snap/v1/transactions' => Http::response(['token' => 'snap-token'], 201),
            '*/status' => Http::response(['status_code' => '404'], 404),
        ]);
    }

    private function user(string $role): User
    {
        static $n = 0;
        $n++;

        return User::create(['name' => "Api {$n}", 'email' => "api{$n}@example.com", 'country' => 'Indonesia',
            'phone' => "0822345678{$n}", 'password' => 'password123', 'role' => $role]);
    }

    /** Real tokens, exactly like the app sends them */
    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test')->plainTextToken);
    }

    private function product(User $owner): Product
    {
        return Product::create(['user_id' => $owner->user_id, 'product_name' => 'Coffee', 'product_description' => 'Beans', 'category' => 'Others',
            'price' => 10, 'stock_quantity' => 5, 'weight' => 1, 'country_of_origin' => 'Indonesia', 'status' => 'approved']);
    }

    public function test_login_logout(): void
    {
        $user = $this->user('impor');
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong'])->assertStatus(422);
        $token = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password123'])
            ->assertOk()->assertJsonPath('user.role', 'impor')->assertJsonMissingPath('user.password')->json('token');

        $this->withToken($token)->getJson('/api/me')->assertOk();
        $this->postJson('/api/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_guest_and_wrong_role_get_json_errors(): void
    {
        $this->get('/api/me')->assertUnauthorized()->assertJsonStructure(['message']);
        $this->as($this->user('impor'))->get('/api/exporter/home')->assertForbidden()->assertJsonStructure(['message']);
        $this->as($this->user('ekspor'))->get('/api/admin/dashboard')->assertForbidden();
        $this->as($this->user('ekspor'))->get('/api/importer/products/999')->assertForbidden();
    }

    public function test_importer_and_exporter_flow(): void
    {
        $importer = $this->user('impor');
        $exporter = $this->user('ekspor');
        $product = $this->product($exporter);

        $this->as($importer)->getJson('/api/importer/home')->assertOk()->assertJsonCount(1, 'products');
        $list = $this->getJson('/api/importer/products?search=coff')->assertOk()->assertJsonPath('total', 1);
        $this->assertStringNotContainsString($exporter->email, $list->getContent()); // no private data of sellers
        $this->getJson("/api/importer/products/{$product->product_id}")->assertOk()->assertJsonPath('can_review', false);

        $this->postJson('/api/importer/cart', ['product_id' => $product->product_id, 'quantity' => 2])->assertOk()->assertJsonPath('totals.total_amount', 47);
        $id = $this->postJson('/api/importer/checkout', ['name' => 'Budi', 'email' => 'b@example.com', 'phone' => '0812', 'address' => 'Street',
            'city' => 'Medan', 'state' => 'Sumut', 'zip_code' => '20131', 'country' => 'Indonesia'])->assertOk()->json('order_id');
        $this->getJson("/api/importer/orders/{$id}")->assertOk()->assertJsonPath('order.status', 'pending')
            ->assertJsonPath('pay_url', fn ($url) => str_contains($url, '/pay/') && str_contains($url, 'signature='));
        $this->getJson('/api/importer/orders')->assertOk()->assertJsonPath('counts.pending', 1);
        $this->as($this->user('impor'))->getJson("/api/importer/orders/{$id}")->assertNotFound();

        $this->as($exporter)->getJson("/api/exporter/orders/{$id}")->assertOk()->assertJsonPath('order.items_total', 20);
        $this->postJson("/api/exporter/orders/{$id}/shipping", ['shipping_status' => 'shipped'])->assertStatus(422);
        CheckoutOrder::where('order_id', $id)->first()->markAsPaid('trx');
        $this->postJson("/api/exporter/orders/{$id}/shipping", ['shipping_status' => 'shipped'])->assertOk();

        $dates = $this->as($importer)->getJson("/api/importer/orders/{$id}")->assertOk()->assertJsonPath('order.shipping_status', 'shipped')->json('order.shipping_dates');
        $this->assertArrayHasKey('shipped', $dates);
        $this->postJson("/api/importer/products/{$product->product_id}/comments", ['comment_text' => 'Really good beans', 'rating' => 5])->assertOk();
        $this->getJson('/api/notifications')->assertOk()->assertJsonPath('0.related_type', 'order');

        $this->as($exporter)->getJson('/api/exporter/home')->assertOk()->assertJsonPath('total_reviews', 1);
        $this->getJson('/api/exporter/reviews')->assertOk()->assertJsonPath('reviews.0.product.name', 'Coffee');
        $this->getJson('/api/exporter/products')->assertOk()->assertJsonCount(1, 'products');
        $this->getJson("/api/exporter/products/{$product->product_id}")->assertOk()->assertJsonCount(1, 'comments');
        $this->getJson('/api/exporter/orders?payment_status=paid')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/users/' . $importer->user_id)->assertOk()->assertJsonPath('user.email', $importer->email);
    }

    public function test_requests(): void
    {
        $importer = $this->user('impor');
        $id = $this->as($importer)->postJson('/api/importer/requests', ['request_text' => 'Need cinnamon'])->assertOk()->json('id');
        $exporter = $this->user('ekspor');
        $this->as($exporter)->getJson('/api/exporter/requests')->assertOk()->assertJsonCount(1, 'open');
        $this->postJson("/api/exporter/requests/{$id}/approve")->assertOk();
        $this->getJson('/api/exporter/requests')->assertJsonCount(0, 'open')->assertJsonCount(1, 'mine');
        $this->as($importer)->getJson('/api/importer/requests')->assertJsonPath('approved.0.exporter.name', $exporter->name);
    }

    public function test_admin(): void
    {
        $product = $this->product($this->user('ekspor'));
        $product->update(['status' => 'pending']);

        $this->as($this->user('admin'))->getJson('/api/admin/dashboard')->assertOk()->assertJsonPath('products.pending', 1);
        $this->getJson('/api/admin/products?status=pending')->assertOk()->assertJsonPath('total', 1);
        $this->postJson("/api/admin/products/{$product->product_id}/review", ['status' => 'approved'])->assertOk();
        $this->assertSame('approved', $product->fresh()->status);
        $this->getJson('/api/admin/users')->assertOk();
        $this->getJson('/api/admin/orders')->assertOk();
    }

    public function test_closing_the_account_revokes_tokens(): void
    {
        $user = $this->user('impor');
        $this->as($user)->deleteJson('/api/profile', ['current_password' => 'password123'])->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
