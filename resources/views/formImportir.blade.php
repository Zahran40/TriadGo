<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>TriadGo - Checkout</title>
    @vite('resources/css/app.css')
    <script src="https://cdn.tailwindcss.com"></script>
    @include('layouts.theme')

    <!-- Payment Gateway Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        primary: '#2563eb',
                        accent: '#f97316',
                        darkblue: '#1e3a8a',
                    }
                },
            },
        }
    </script>

    <style>
        /* Custom radio styling */
        .custom-radio input[type="radio"] {
            appearance: none;
            -webkit-appearance: none;
            background-color: #fff;
            margin: 0;
            font: inherit;
            width: 1.25rem;
            height: 1.25rem;
            border: 2px solid #cbd5e1;
            border-radius: 9999px;
            display: grid;
            place-content: center;
            transition: border-color 0.2s;
            box-shadow: none;
        }

        .dark .custom-radio input[type="radio"] {
            background-color: #1e293b;
            border-color: #334155;
        }

        .custom-radio input[type="radio"]:checked {
            border-color: #2563eb;
            background-color: #2563eb;
        }

        .custom-radio input[type="radio"]:checked::before {
            content: '';
            display: block;
            width: 0.75rem;
            height: 0.75rem;
            border-radius: 9999px;
            background: white;
            margin: auto;
        }

    </style>
</head>

<body class="min-h-screen flex flex-col bg-gray-50 dark:bg-slate-900">

    @include('layouts.navbarimportir')

    <main class="flex-grow container mx-auto px-4 py-6">
        <div class="max-w-7xl mx-auto">
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-8">
                <h1 class="text-3xl font-bold text-blue-900 dark:text-blue-100">Checkout</h1>
                <a href="{{ route('catalog') }}"
                    class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg transition-all">
                    Continue Shopping
                </a>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                <!-- Order Summary Section -->
                <div class="bg-white dark:bg-slate-800 rounded-lg shadow-lg p-6">
                    <h2 class="text-xl font-semibold text-blue-900 dark:text-blue-100 mb-6">Order Summary</h2>

                    <!-- Cart Items Container -->
                    <div id="cartItemsContainer" class="space-y-4 mb-6">
                        <!-- Cart items will be loaded here -->
                        <div class="animate-pulse">
                            <div class="h-4 bg-gray-300 dark:bg-gray-600 rounded mb-2"></div>
                            <div class="h-4 bg-gray-300 dark:bg-gray-600 rounded w-3/4"></div>
                        </div>
                    </div>

                    <!-- Empty Cart Message -->
                    <div id="emptyCartMessage" class="text-center py-8 hidden">
                        <div class="text-6xl mb-4">🛒</div>
                        <h3 class="text-xl font-semibold text-gray-700 dark:text-gray-300 mb-2">Your cart is empty</h3>
                        <p class="text-gray-500 dark:text-gray-400 mb-4">Add some products to your cart to continue with
                            checkout</p>
                        <a href="{{ route('catalog') }}"
                            class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2 rounded-lg transition-all">
                            Browse Products
                        </a>
                    </div>

                    <!-- Pricing Breakdown -->
                    <div id="pricingBreakdown" class="border-t border-gray-200 dark:border-gray-600 pt-4 hidden">
                        <div class="flex justify-between items-center mb-2">
                            <span class="text-gray-600 dark:text-gray-300">Subtotal:</span>
                            <span id="subtotalAmount"
                                class="font-semibold text-blue-900 dark:text-blue-100">$0.00</span>
                        </div>
                        <div class="flex justify-between items-center mb-2">
                            <span class="text-gray-600 dark:text-gray-300">Shipping:</span>
                            <span id="shippingAmount"
                                class="font-semibold text-blue-900 dark:text-blue-100">$25.00</span>
                        </div>
                        <div class="flex justify-between items-center mb-2">
                            <span class="text-gray-600 dark:text-gray-300">Tax (10%):</span>
                            <span id="taxAmount" class="font-semibold text-blue-900 dark:text-blue-100">$0.00</span>
                        </div>
                        <div class="border-t border-gray-200 dark:border-gray-600 pt-2 mt-2">
                            <div class="flex justify-between items-center">
                                <span class="text-lg font-bold text-blue-900 dark:text-blue-100">Total:</span>
                                <span id="totalAmount"
                                    class="text-lg font-bold text-blue-600 dark:text-blue-400">$25.00</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Billing Information Section -->
                <div class="bg-white dark:bg-slate-800 rounded-lg shadow-lg p-6">
                    <h2 class="text-xl font-semibold text-blue-900 dark:text-blue-100 mb-6">Billing Information</h2>

                    <form id="checkoutForm" class="space-y-4">
                        <!-- Personal Information -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Full Name
                                    *</label>
                                <input type="text" id="fullName" name="fullName" required
                                    class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2"
                                    value="{{ Auth::user()->name ?? '' }}">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Email
                                    *</label>
                                <input type="email" id="email" name="email" required
                                    class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2"
                                    value="{{ Auth::user()->email ?? '' }}">
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Phone Number
                                *</label>
                            <input type="tel" id="phone" name="phone" required
                                class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2"
                                value="{{ Auth::user()->phone ?? '' }}">
                        </div>

                        <!-- Shipping Address -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Address
                                *</label>
                            <textarea id="address" name="address" required rows="3"
                                class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2"></textarea>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">City
                                    *</label>
                                <input type="text" id="city" name="city" required
                                    class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2">
                            </div>
                            <div>
                                <label
                                    class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">State/Province
                                    *</label>
                                <input type="text" id="state" name="state" required
                                    class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2">
                            </div>
                            <div>
                                <label
                                    class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">ZIP/Postal
                                    Code *</label>
                                <input type="text" id="zipCode" name="zipCode" required
                                    class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2">
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Country
                                *</label>
                            <select id="country" name="country" required
                                class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2">
                                <option value="">Select Country</option>
                                @foreach (\App\Services\SeaRoute::countries() as $country)
                                    <option value="{{ $country }}">{{ $country }}</option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Order Notes -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Order Notes
                                (Optional)</label>
                            <textarea id="orderNotes" name="orderNotes" rows="3"
                                class="w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2"
                                placeholder="Any special instructions for your order..."></textarea>
                        </div>

                        <!-- Submit Button -->
                        <div class="pt-6">
                            <button type="submit" id="proceedToPaymentBtn"
                                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 px-6 rounded-lg transition-all disabled:opacity-50 disabled:cursor-not-allowed">
                                <span id="proceedBtnText">Continue to Payment</span>
                                <span id="proceedBtnLoader" class="hidden">Processing...</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="bg-blue-900 dark:bg-slate-900 text-blue-100 py-6 mt-auto">
        <div class="container mx-auto px-6 text-center">
            <p>© {{ date('Y') }} TriadGO. All rights reserved. | Secure payments powered by Midtrans</p>
        </div>
    </footer>

    <!-- JavaScript -->
    <script>
        let cartItems = [];
        const byId = (id) => document.getElementById(id);
        const money = (value) => '$' + Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        // Items, stock and totals always come from the server
        function showCart({ cart_items, totals }) {
            cartItems = cart_items;
            const empty = cartItems.length === 0;
            byId('emptyCartMessage').classList.toggle('hidden', !empty);
            byId('pricingBreakdown').classList.toggle('hidden', empty);
            byId('subtotalAmount').textContent = money(totals.subtotal);
            byId('shippingAmount').textContent = money(totals.shipping_cost);
            byId('taxAmount').textContent = money(totals.tax_amount);
            byId('totalAmount').textContent = money(totals.total_amount);

            const blocked = cartItems.some((item) => !available(item));
            byId('proceedToPaymentBtn').disabled = empty || blocked;
            byId('cartItemsContainer').innerHTML = cartItems.map((item) => {
                const p = item.product;
                return `
                <div class="flex flex-wrap items-center gap-4 p-4 border border-gray-200 rounded-lg">
                    <img src="${escapeHtml(p.image_url)}" alt="" class="w-16 h-16 object-cover rounded-lg">
                    <div class="flex-1 min-w-0">
                        <h3 class="font-semibold text-blue-900">${escapeHtml(p.product_name)}</h3>
                        <p class="text-sm text-gray-600">${escapeHtml(p.country_of_origin)} &middot; ${escapeHtml(p.weight)} kg &middot; ${money(p.price)} each</p>
                        ${available(item) ? '' : `<p class="text-sm text-red-600">${p.status === 'approved' ? `Only ${escapeHtml(p.stock_quantity)} left in stock` : 'No longer available'}. Change the quantity or remove it.</p>`}
                        <div class="flex items-center gap-3 mt-2">
                            <input type="number" min="1" max="${escapeHtml(p.stock_quantity)}" value="${escapeHtml(item.quantity)}" data-quantity="${escapeHtml(item.id)}"
                                aria-label="Quantity" class="border border-gray-300 rounded" style="width: 90px; padding: .35rem .6rem">
                            <button type="button" data-remove="${escapeHtml(item.id)}" class="text-red-600 hover:underline text-sm">Remove</button>
                        </div>
                    </div>
                    <p class="font-semibold text-blue-900">${money(p.price * item.quantity)}</p>
                </div>`;
            }).join('');
        }
        const available = (item) => item.product.status === 'approved' && item.quantity <= item.product.stock_quantity;

        const loadCart = () => site.get('/cart').then(showCart).catch((error) => site.error(error.message));
        const changeCart = (request) => request
            .then(() => window.dispatchEvent(new CustomEvent('cartUpdated')))
            .catch((error) => site.error(error.message))
            .finally(loadCart);

        byId('cartItemsContainer').addEventListener('change', (e) => {
            if (e.target.dataset.quantity) {
                changeCart(site.send(`/cart/${e.target.dataset.quantity}`, { quantity: Math.max(1, parseInt(e.target.value) || 1) }, 'PATCH'));
            }
        });
        byId('cartItemsContainer').addEventListener('click', (e) => {
            if (e.target.dataset.remove) changeCart(site.send(`/cart/${e.target.dataset.remove}`, null, 'DELETE'));
        });

        function setLoading(loading) {
            byId('proceedToPaymentBtn').disabled = loading;
            byId('proceedBtnText').classList.toggle('hidden', loading);
            byId('proceedBtnLoader').classList.toggle('hidden', !loading);
        }

        byId('checkoutForm').addEventListener('submit', (e) => {
            e.preventDefault();
            const form = new FormData(e.target);
            setLoading(true);
            site.send('/checkout/process', {
                name: form.get('fullName'), email: form.get('email'), phone: form.get('phone'),
                address: form.get('address'), city: form.get('city'), state: form.get('state'),
                zip_code: form.get('zipCode'), country: form.get('country'), notes: form.get('orderNotes'),
            })
                .then((data) => { location.href = data.pay_url; })
                .catch((error) => { site.error(error.message); setLoading(false); loadCart(); });
        });

        document.addEventListener('DOMContentLoaded', loadCart);
    </script>
</body>

</html>