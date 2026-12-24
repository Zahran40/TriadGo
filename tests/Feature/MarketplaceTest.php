<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CheckoutOrder;
use App\Models\Notification;
use App\Models\Product;
use App\Models\ProductRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The money, stock and permission rules of the marketplace
 */
class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    private User $importer;
    private User $exporter;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['midtrans.server_key' => 'test-key', 'midtrans.is_production' => false]);
        Http::preventStrayRequests();
        Http::fake([
            '*/v2/charge' => Http::response(['status_code' => '201', 'transaction_status' => 'pending',
                'va_numbers' => [['bank' => 'bca', 'va_number' => '12345']]], 201),
            '*/expire' => Http::response(['status_code' => '407']),
            '*/status' => Http::response(['status_code' => '404'], 404),
        ]);

        $this->importer = $this->user('impor');
        $this->exporter = $this->user('ekspor');
        $this->product = $this->product($this->exporter);
    }

    private function user(string $role): User
    {
        static $n = 0;
        $n++;

        return User::create(['name' => "User {$n}", 'email' => "user{$n}@example.com", 'country' => 'Indonesia',
            'phone' => "0812345678{$n}", 'password' => 'password123', 'role' => $role]);
    }

    private function product(User $owner, array $data = []): Product
    {
        return Product::create($data + ['user_id' => $owner->user_id, 'product_name' => 'Coffee', 'product_description' => 'Beans',
            'category' => 'Others', 'price' => 10.55, 'stock_quantity' => 5, 'weight' => 1, 'country_of_origin' => 'Indonesia', 'status' => 'approved']);
    }

    private function billing(): array
    {
        return ['name' => 'Budi', 'email' => 'budi@example.com', 'phone' => '0812', 'address' => 'Street 1',
            'city' => 'Medan', 'state' => 'Sumut', 'zip_code' => '20131', 'country' => 'Indonesia'];
    }

    private function checkout(int $quantity = 2, array $extra = []): CheckoutOrder
    {
        $this->actingAs($this->importer)->postJson('/cart/add', ['product_id' => $this->product->product_id, 'quantity' => $quantity])->assertOk();
        $response = $this->postJson('/checkout/process', $extra + $this->billing())->assertOk();

        return CheckoutOrder::where('order_id', $response->json('order_id'))->firstOrFail();
    }

    private function notifyPayment(CheckoutOrder $order, string $status = 'settlement', string $key = 'test-key', string $attempt = '')
    {
        $data = ['order_id' => $order->order_id . $attempt, 'status_code' => '200', 'gross_amount' => '1.00',
            'transaction_status' => $status, 'transaction_id' => 'trx-1'];

        return $this->postJson('/api/midtrans/notification', $data + [
            'signature_key' => hash('sha512', $data['order_id'] . '200' . '1.00' . $key),
        ]);
    }

    public function test_prices_come_from_the_server(): void
    {
        $order = $this->checkout(2, ['total_amount' => 1, 'currency' => 'IDR', 'subtotal' => 1]);

        $this->assertSame('USD', $order->currency);
        $this->assertEquals(21.10, $order->subtotal);
        $this->assertEquals(48.21, $order->total_amount); // 21.10 + 25 shipping + 2.11 tax
    }

    public function test_payment_notification_needs_a_valid_signature_and_reduces_stock_once(): void
    {
        $order = $this->checkout(2);

        $this->notifyPayment($order, key: 'wrong')->assertForbidden();
        $this->assertSame('pending', $order->fresh()->status);

        $this->notifyPayment($order)->assertOk();
        $this->notifyPayment($order)->assertOk(); // Midtrans may send it twice

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame('processing', $order->fresh()->shipping_status);
        $this->assertSame(3, (int) $this->product->fresh()->stock_quantity);
        $this->assertSame(0, Cart::count());

        $this->notifyPayment($order, 'expire'); // a late message must not undo the payment
        $this->assertSame('paid', $order->fresh()->status);
    }

    public function test_cannot_buy_more_than_the_stock_or_an_unapproved_product(): void
    {
        $this->actingAs($this->importer)->postJson('/cart/add', ['product_id' => $this->product->product_id, 'quantity' => 6])->assertStatus(422);

        $hidden = $this->product($this->exporter, ['status' => 'pending']);
        $this->postJson('/cart/add', ['product_id' => $hidden->product_id, 'quantity' => 1])->assertStatus(422);
        $this->get('/detailproductimportir/' . $hidden->product_id)->assertNotFound();
    }

    public function test_orders_are_private(): void
    {
        $order = $this->checkout();
        $this->notifyPayment($order);

        foreach (['/transactions/', '/invoice/', '/checkout/success/'] as $path) {
            $this->actingAs($this->importer)->get($path . $order->order_id)->assertOk();
            $this->actingAs($this->user('impor'))->get($path . $order->order_id)->assertNotFound();
        }
        $this->actingAs($this->exporter)->get('/invoice/' . $order->order_id)->assertOk();
        $this->actingAs($this->user('ekspor'))->get('/eksportir/transactions/' . $order->order_id)->assertNotFound();
        $this->actingAs($this->user('ekspor'))->get('/invoice/' . $order->order_id)->assertNotFound();
    }

    public function test_exporter_ships_only_paid_orders_and_only_forward(): void
    {
        $order = $this->checkout();
        $url = "/eksportir/transactions/{$order->order_id}/update-status";

        $this->actingAs($this->exporter)->postJson($url, ['shipping_status' => 'shipped'])->assertStatus(422);
        $this->notifyPayment($order);
        $this->actingAs($this->exporter)->postJson($url, ['shipping_status' => 'shipped'])->assertOk();
        $this->postJson($url, ['shipping_status' => 'processing'])->assertStatus(422);
        $this->assertSame('shipped', $order->fresh()->shipping_status);
        $this->assertSame(1, Notification::where('user_id', $this->importer->user_id)->where('related_type', 'order')->count());
    }

    public function test_new_products_wait_for_an_admin(): void
    {
        $this->actingAs($this->exporter)->postJson('/product/store', ['product_name' => 'Tea', 'product_description' => 'Leaves', 'category' => 'Others',
            'price' => 5, 'stock_quantity' => 3, 'weight' => 1, 'country_of_origin' => 'Indonesia', 'status' => 'approved'])->assertOk();

        $this->assertSame('pending', Product::where('product_name', 'Tea')->value('status'));
        $this->putJson("/product/{$this->product($this->user('ekspor'))->product_id}/update-field", ['field' => 'price', 'value' => 1])->assertNotFound();
    }

    public function test_only_buyers_can_review(): void
    {
        $url = "/product/{$this->product->product_id}/comment";
        $review = ['comment_text' => 'Very good coffee', 'rating' => 5];

        $this->actingAs($this->importer)->postJson($url, $review)->assertForbidden();
        $this->notifyPayment($this->checkout());
        $this->actingAs($this->importer)->postJson($url, $review)->assertOk();
        $this->postJson($url, $review)->assertStatus(400);
    }

    public function test_product_request_flow(): void
    {
        $this->actingAs($this->importer)->postJson('/importir/request', ['request_text' => 'Need cinnamon'])->assertOk();
        $request = ProductRequest::firstOrFail();
        $other = $this->user('ekspor');

        // One exporter declines, another can still accept it
        $this->actingAs($other)->postJson("/eksportir/requests/{$request->id}/reject")->assertOk();
        $this->actingAs($this->exporter)->postJson("/eksportir/requests/{$request->id}/approve")->assertOk();
        $this->actingAs($other)->postJson("/eksportir/requests/{$request->id}/approve")->assertStatus(409);

        $this->actingAs($this->exporter)->get('/formeksportir?request=' . $request->id)->assertOk()->assertSee('Need cinnamon');
        $this->postJson('/product/store', ['product_name' => 'Cinnamon', 'product_description' => 'Sticks', 'category' => 'Others', 'price' => 5,
            'stock_quantity' => 3, 'weight' => 1, 'country_of_origin' => 'Indonesia', 'request_id' => $request->id])->assertOk();
        $product = Product::where('product_name', 'Cinnamon')->firstOrFail();
        $this->assertSame($product->product_id, $request->fresh()->product_id);

        $product->update(['status' => 'approved']);
        $this->assertTrue(Notification::where('user_id', $this->importer->user_id)->where('related_id', $product->product_id)->exists());
        $this->actingAs($this->user('impor'))->deleteJson("/requests/{$request->id}")->assertNotFound();
    }

    public function test_login_is_limited_and_roles_are_separated(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $response = $this->post('/login', ['email' => $this->importer->email, 'password' => 'wrong']);
        }
        $response->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $this->importer->email, 'password' => 'password123']);
        $this->assertGuest();

        $this->postJson('/sign-up/data', ['name' => 'X', 'email' => 'x@example.com', 'country' => 'Indonesia', 'phone' => '081299999999',
            'password' => 'password123', 'password_confirmation' => 'password123', 'role' => 'admin'])->assertStatus(422);
        $this->actingAs($this->importer)->get('/ekspor')->assertNotFound();
        $this->get('/admin1')->assertForbidden();
    }

    public function test_changing_the_email_and_deleting_the_account_need_the_password(): void
    {
        $this->notifyPayment($this->checkout());
        $data = ['name' => 'New', 'email' => 'new@example.com', 'phone' => '081277777777', 'country' => 'Indonesia'];

        $this->actingAs($this->importer)->putJson('/profile/update', $data)->assertStatus(422);
        $this->putJson('/profile/update', $data + ['current_password' => 'password123'])->assertOk();
        $this->deleteJson('/profile/delete', ['current_password' => 'wrong'])->assertStatus(422);
        $this->deleteJson('/profile/delete', ['current_password' => 'password123'])->assertOk();

        // The order stays for the exporter's records, without the account's personal data
        $this->assertSame(1, CheckoutOrder::count());
        $this->assertSame('Deleted user', User::find($this->importer->user_id)->name);
    }

    public function test_security_headers(): void
    {
        $this->get('/login')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_payment_page_and_switching_the_method(): void
    {
        $order = $this->checkout();
        $url = "/pay/{$order->order_id}";

        $this->get($url)->assertOk()->assertSee('Payment method');
        $this->postJson($url, ['method' => 'free'])->assertStatus(422);
        $this->postJson($url, ['method' => 'bca'])->assertOk()->assertJsonPath('charge.codes', ['Virtual account number' => '12345']);
        $this->postJson($url, ['method' => 'bni'])->assertOk();
        $this->assertSame("{$order->order_id}-P2", $order->fresh()->payment_gateway_order_id);

        // The first attempt ends: the order is still open. The second one is paid.
        $this->notifyPayment($order, 'expire', attempt: '-P1')->assertOk();
        $this->assertNotNull($order->fresh()->payment_details['charge']);
        $this->notifyPayment($order, 'deny', attempt: '-P2')->assertOk();
        $this->assertSame('pending', $order->fresh()->status);
        $this->notifyPayment($order, attempt: '-P2')->assertOk();
        $this->assertSame('paid', $order->fresh()->status);
        $this->postJson($url, ['method' => 'bca'])->assertStatus(409);
    }

    public function test_payment_page_is_only_for_the_buyer_or_a_signed_link(): void
    {
        $order = $this->checkout();
        $link = $order->paymentUrl();

        $this->actingAs($this->user('impor'));
        $this->get("/pay/{$order->order_id}")->assertNotFound();
        $this->postJson("/pay/{$order->order_id}", ['method' => 'bca'])->assertNotFound();
        $this->get($link)->assertOk();
        $this->get(str_replace('signature=', 'signature=0', $link))->assertNotFound();
    }

    public function test_the_ship_moves_from_port_to_port(): void
    {
        $order = $this->checkout(1, ['country' => 'Japan']);
        $this->notifyPayment($order);
        $url = "/eksportir/transactions/{$order->order_id}/update-status";
        $ports = array_column($order->fresh()->voyage()['ports'], 'code');
        $this->assertSame(['IDJKT', 'JPTYO'], [$ports[0], end($ports)]);

        $this->actingAs($this->exporter)->postJson($url, ['shipping_status' => 'in_transit', 'port' => $ports[1]])->assertStatus(422); // not departed
        $this->postJson($url, ['shipping_status' => 'shipped'])->assertOk();
        $this->assertSame(0, $order->fresh()->voyage()['current']);
        $this->postJson($url, ['shipping_status' => 'in_transit', 'port' => 'NLRTM'])->assertStatus(422); // not on this route
        $this->postJson($url, ['shipping_status' => 'in_transit', 'port' => $ports[1]])->assertOk();
        $this->postJson($url, ['shipping_status' => 'in_transit', 'port' => $ports[0]])->assertStatus(422); // not backwards
        $this->assertSame(1, $order->fresh()->voyage()['current']);
        $this->assertSame(2, Notification::where('user_id', $this->importer->user_id)->count());

        $this->actingAs($this->importer)->get("/transactions/{$order->order_id}/tracking")->assertOk()->assertSee('The ship is here');
    }

    public function test_every_pair_of_countries_has_a_route(): void
    {
        $routes = app(\App\Services\SeaRoute::class);
        $japan = array_column($routes->between('Japan', 'Thailand')['ports'], 'code');
        $dutch = array_column($routes->between('Netherlands', 'Indonesia')['ports'], 'code');

        $this->assertSame(['JPTYO', 'THLCH'], [$japan[0], end($japan)]);
        $this->assertSame(['NLRTM', 'IDJKT'], [$dutch[0], end($dutch)]);
        $this->assertContains('EGPSD', $dutch); // through the Suez Canal
        $this->assertNull($routes->between('Atlantis', 'Japan'));
        foreach (\App\Services\SeaRoute::countries() as $country) {
            $this->assertNotEmpty($routes->between($country, $country === 'Japan' ? 'Brazil' : 'Japan')['path'], $country);
        }
    }

    public function test_lists_in_the_address_do_not_break_pages(): void
    {
        $this->actingAs($this->importer);
        foreach (['/catalog?search[]=x', '/catalog?country[]=x', '/transactions?status[]=x&search[]=x'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_midtrans_gets_the_public_address_of_this_site(): void
    {
        $order = $this->checkout();
        $sent = fn (?string $url) => Http::assertSent(fn ($r) => str_ends_with($r->url(), '/charge') && ($r->header('X-Override-Notification')[0] ?? null) === $url);

        config(['app.url' => 'http://localhost']);
        $this->postJson("/pay/{$order->order_id}", ['method' => 'bca'])->assertOk();
        $sent(null);

        config(['app.url' => 'https://triadgo.example']);
        $this->postJson("/pay/{$order->order_id}", ['method' => 'bni'])->assertOk();
        $sent('https://triadgo.example/api/midtrans/notification');
    }

    public function test_the_buyer_gets_one_email_when_the_payment_succeeds(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        config(['mail.order_copy' => 'shop@example.com']);
        $order = $this->checkout();
        \Illuminate\Support\Facades\Mail::assertNothingSent();

        $this->notifyPayment($order)->assertOk();
        $this->notifyPayment($order)->assertOk();

        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\PaymentReceived::class, 1);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\PaymentReceived::class, function ($mail) {
            $mail->assertSeeInHtml('Payment successful')->assertSeeInHtml('$48.21')->assertSeeInText('Coffee');

            return $mail->hasTo('budi@example.com') && $mail->hasBcc('shop@example.com');
        });
    }
}
