<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MobileController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\ContactusController;
use App\Http\Controllers\EksportirTransactionController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\UserProfileController;
use Illuminate\Support\Facades\Route;

// API of the Android app. Same controllers and rules as the website, with a token instead of a session.
Route::name('api.')->group(function () {
    Route::get('welcome', [MobileController::class, 'welcome']);
    Route::post('login', [AuthController::class, 'login']);
    Route::post('register', [RegisterController::class, 'store'])->middleware('throttle:10,1');
    Route::post('contact-us', [ContactusController::class, 'storeContactUs'])->middleware('throttle:5,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead']);
        Route::post('notifications/{id}/read', [NotificationController::class, 'markAsRead']);

        Route::middleware('role.protect:impor,ekspor')->group(function () {
            Route::put('profile', [UserProfileController::class, 'update']);
            Route::post('profile/picture', [UserProfileController::class, 'uploadProfilePicture']);
            Route::delete('profile', [UserProfileController::class, 'destroy']);
            Route::get('users/{userId}', [MobileController::class, 'profile']);
        });

        Route::middleware('role.protect:impor')->prefix('importer')->group(function () {
            Route::get('home', [MobileController::class, 'importerHome']);
            Route::get('products', [MobileController::class, 'catalog']);
            Route::get('products/{id}', [MobileController::class, 'product']);
            Route::post('products/{productId}/comments', [CommentController::class, 'store']);

            Route::get('cart', [CartController::class, 'index']);
            Route::post('cart', [CartController::class, 'add']);
            Route::patch('cart/{id}', [CartController::class, 'update']);
            Route::delete('cart/{id}', [CartController::class, 'remove']);
            Route::post('checkout', [CheckoutController::class, 'process']);

            Route::get('orders', [MobileController::class, 'orders']);
            Route::get('orders/{orderId}', [MobileController::class, 'order']);

            Route::get('requests', [MobileController::class, 'importerRequests']);
            Route::post('requests', [RequestController::class, 'storeImportirRequest']);
            Route::delete('requests/{id}', [RequestController::class, 'deleteRequest']);
        });

        Route::middleware('role.protect:ekspor')->prefix('exporter')->group(function () {
            Route::get('home', [MobileController::class, 'exporterHome']);
            Route::get('products', [MobileController::class, 'exporterProducts']);
            Route::post('products', [ProductController::class, 'store']);
            Route::get('products/{id}', [MobileController::class, 'exporterProduct']);
            Route::put('products/{id}/field', [ProductController::class, 'updateField']);
            Route::delete('products/{id}', [ProductController::class, 'destroy']);
            Route::get('reviews', [MobileController::class, 'exporterReviews']);

            Route::get('orders', [MobileController::class, 'exporterOrders']);
            Route::get('orders/{orderId}', [MobileController::class, 'exporterOrder']);
            Route::post('orders/{orderId}/shipping', [EksportirTransactionController::class, 'updateShippingStatus']);

            Route::get('requests', [MobileController::class, 'exporterRequests']);
            Route::post('requests/{id}/approve', [RequestController::class, 'approveRequest']);
            Route::post('requests/{id}/reject', [RequestController::class, 'rejectRequest']);
        });

        Route::middleware('role.protect:admin')->prefix('admin')->group(function () {
            Route::get('dashboard', [AdminController::class, 'dashboard']);
            Route::get('products', [AdminController::class, 'products']);
            Route::post('products/{id}/review', [AdminController::class, 'review']);
            Route::get('orders', [AdminController::class, 'orders']);
            Route::get('orders/{orderId}', [AdminController::class, 'order']);
            Route::get('users', [AdminController::class, 'users']);
        });
    });
});
