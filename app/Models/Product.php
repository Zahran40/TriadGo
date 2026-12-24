<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Services\ImageOptimizer;
use App\Services\Uploads;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * @property int $product_id
 * @property int $user_id
 * @property string $product_name
 * @property string $product_description
 * @property string $category
 * @property float $price
 * @property int $stock_quantity
 * @property string $product_sku
 * @property float $weight
 * @property string $country_of_origin
 * @property string|null $product_image
 * @property string $status
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Product extends Model
{
    use HasFactory;

    protected $primaryKey = 'product_id';

    // Ready to use in JSON for the website and the mobile app
    protected $appends = ['image_url'];

    protected $fillable = [
        'user_id',
        'product_name',
        'product_description',
        'category',
        'price',
        'stock_quantity',
        'product_sku',
        'weight',
        'country_of_origin',
        'product_image',
        'status', // pending, approved, rejected, archived
    ];

    protected $attributes = [
        'status' => 'pending'
    ];

    /**
     * Boot method - Auto generate SKU sebelum create
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($product) {
            if (empty($product->product_sku)) {
                $product->product_sku = static::generateSKU();
            }
        });

        // Runs for every way an admin can review a product
        static::updated(function ($product) {
            if ($product->wasChanged('status') && in_array($product->status, ['approved', 'rejected'])) {
                $product->notifyReviewResult();
            }
        });
    }

    /**
     * Generate auto increment SKU dengan format TD-XXX
     */
    public static function generateSKU()
    {
        // Cari SKU terakhir dengan format TD-XXX
        $lastProduct = static::where('product_sku', 'LIKE', 'TD-%')
            ->orderByRaw('CAST(SUBSTRING(product_sku, 4) AS UNSIGNED) DESC')
            ->first();

        if ($lastProduct) {
            // Extract nomor dari SKU terakhir (TD-20 -> 20)
            $lastNumber = (int) str_replace('TD-', '', $lastProduct->product_sku);
            $newNumber = $lastNumber + 1;
        } else {
            // Jika belum ada produk, mulai dari 1
            $newNumber = 1;
        }

        return 'TD-' . $newNumber;
    }

    private function notifyReviewResult(): void
    {
        Notification::createNotification(
            $this->user_id,
            $this->status === 'approved' ? 'Product Approved' : 'Product Rejected',
            $this->status === 'approved'
                ? "\"{$this->product_name}\" is now visible in the catalog."
                : "\"{$this->product_name}\" was not approved. Please check the product information.",
            Notification::TYPE_PRODUCT_STATUS,
            $this->product_id,
            'product'
        );

        if ($this->status !== 'approved') {
            return;
        }

        // Importers whose request led to this product can only open it from now on
        ProductRequest::where('product_id', $this->product_id)->get()
            ->each(fn ($request) => Notification::createNotification(
                $request->importir_user_id,
                'Requested Product Available',
                "\"{$this->product_name}\" may match your request: \"{$request->request_text}\"",
                Notification::TYPE_PRODUCT_ADDED,
                $this->product_id,
                'product'
            ));
    }

    public function getImageUrlAttribute(): string
    {
        if (!$this->product_image) {
            return asset('images/no-image.svg');
        }

        return str_starts_with($this->product_image, 'http') ? $this->product_image : asset($this->product_image);
    }

    /**
     * Save an uploaded product image and return the path for product_image
     */
    public static function storeImage(UploadedFile $image, int $userId): string
    {
        $name = 'product_' . $userId . '_' . time() . '_' . Str::random(6) . '.' . $image->extension();

        return app(Uploads::class)->store($image, 'products', $name, ImageOptimizer::PRODUCT_MAX_SIDE);
    }

    /**
     * Delete the product, or archive it when it is part of an order (order history needs it)
     */
    public function removeFromSale(): bool
    {
        if (CheckoutOrder::containsProduct([$this->product_id])) {
            Cart::where('product_id', $this->product_id)->delete();

            return $this->update(['status' => 'archived']);
        }

        app(Uploads::class)->delete($this->product_image);

        return (bool) $this->delete();
    }

    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Get status with proper formatting
     */
    public function getStatusBadgeAttribute()
    {
        $statusColors = [
            'pending' => 'bg-yellow-100 text-yellow-800',
            'approved' => 'bg-green-100 text-green-800',
            'rejected' => 'bg-red-100 text-red-800',
            'archived' => 'bg-gray-100 text-gray-800',
        ];

        return $statusColors[$this->status] ?? 'bg-gray-100 text-gray-800';
    }

    /**
     * Relationship: Product belongs to User
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function comments()
    {
        return $this->hasMany(Comment::class, 'product_id', 'product_id')
            ->orderBy('created_at', 'desc');
    }

    /**
     * Get average rating dari komentar
     */
    public function getAverageRatingAttribute()
    {
        return $this->comments()->avg('rating') ?? 0;
    }

    /**
     * Get total komentar
     */
    public function getTotalCommentsAttribute()
    {
        return $this->comments()->count();
    }
}
