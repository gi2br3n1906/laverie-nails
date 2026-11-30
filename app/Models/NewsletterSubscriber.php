<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NewsletterSubscriber extends Model
{
    /** @var list<string> */
    protected $fillable = ['email', 'user_id', 'subscribed_at', 'redeemed_at', 'redeemed_order_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'subscribed_at' => 'datetime',
            'redeemed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function redeemedOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'redeemed_order_id');
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'customer_email', 'email');
    }

    /** @param Builder<NewsletterSubscriber> $query */
    public function scopeEligibleForFirstOrderDiscount(Builder $query): Builder
    {
        return $query->whereNull('redeemed_at');
    }

    public function isEligibleForFirstOrderDiscount(?int $userId = null, ?string $email = null): bool
    {
        if ($this->redeemed_at !== null) {
            return false;
        }

        if ($userId === null && ($email === null || trim($email) === '')) {
            return false;
        }

        $orders = Order::query()->whereNotIn('payment_status', ['failed', 'expired']);

        return ! $orders->where(function (Builder $query) use ($userId, $email): void {
            if ($userId !== null) {
                $query->where('user_id', $userId);
            }

            if ($email !== null) {
                $method = $userId === null ? 'where' : 'orWhere';
                $query->{$method}(fn (Builder $emailQuery) => $emailQuery->whereRaw('LOWER(customer_email) = ?', [mb_strtolower(trim($email))]));
            }
        })->exists();
    }
}
