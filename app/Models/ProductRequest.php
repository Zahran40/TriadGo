<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $importir_user_id
 * @property string $request_text
 * @property string $status
 * @property int|null $eksportir_user_id
 * @property int|null $product_id
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property \Carbon\Carbon|null $approved_at
 * @property \Carbon\Carbon|null $rejected_at
 */
class ProductRequest extends Model
{
    use HasFactory;

    protected $table = 'product_requests'; 
    protected $fillable = [
        'importir_user_id',
        'request_text',
        'status',
        'eksportir_user_id',
        'product_id',
        'approved_at',
        'rejected_at'
    ];

    protected $casts = [
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime'
    ];

    // Status constants
    const STATUS_PENDING = 'pending';
    const STATUS_APPROVED = 'approved';
    const STATUS_REJECTED = 'rejected';
    const STATUS_FULFILLED = 'fulfilled';

    // Relationships
    public function importir()
    {
        return $this->belongsTo(User::class, 'importir_user_id', 'user_id');
    }

    public function eksportir()
    {
         return $this->belongsTo(User::class, 'eksportir_user_id', 'user_id');
    }

    public function product()
    {
       return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    // Exporters who declined; the request stays open for the others
    public function declinedBy()
    {
        return $this->belongsToMany(User::class, 'product_request_declines', 'product_request_id', 'eksportir_user_id', 'id', 'user_id')
            ->withTimestamps();
    }

    public function scopeOpenFor($query, int $eksportirUserId)
    {
        return $query->where('status', self::STATUS_PENDING)
            ->whereDoesntHave('declinedBy', fn ($q) => $q->where('users.user_id', $eksportirUserId));
    }

    // Methods

    /**
     * Returns false when another exporter was faster
     */
    public function approve($eksportirUserId, $productId = null): bool
    {
        $claimed = static::whereKey($this->id)->where('status', self::STATUS_PENDING)->update([
            'status' => self::STATUS_APPROVED,
            'eksportir_user_id' => $eksportirUserId,
            'product_id' => $productId,
            'approved_at' => now()
        ]);
        $this->refresh();

        return $claimed === 1;
    }

    public function markAsFulfilled()
    {
        $this->update([
            'status' => self::STATUS_FULFILLED
        ]);
    }
}
