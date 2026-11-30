<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'provider',
        'provider_id',
        'roles',
        'default_size_payload',
        'phone',
        'address',
        'province_id',
        'city_id',
        'province_code',
        'province_name',
        'regency_code',
        'regency_name',
        'district_code',
        'district_name',
        'village_code',
        'village_name',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'roles' => 'array',
            'default_size_payload' => 'array',
        ];
    }

    public function hasRole(UserRole|string $role): bool
    {
        $roleValue = $role instanceof UserRole ? $role->value : $role;

        return in_array($roleValue, $this->roles ?? [], true);
    }

    public function hasPassword(): bool
    {
        return filled($this->password);
    }

    public function accountHomeRouteName(): string
    {
        return $this->hasRole(UserRole::Admin)
            ? 'admin.orders.index'
            : 'dashboard';
    }

    public function fullAddress(): string
    {
        return collect([
            $this->address,
            $this->village_name,
            $this->district_name,
            $this->regency_name,
            $this->province_name,
        ])->filter(fn (mixed $value): bool => filled($value))->implode(', ');
    }

    /** @return HasMany<Measurement, $this> */
    public function measurements(): HasMany
    {
        return $this->hasMany(Measurement::class);
    }

    /** @return HasMany<CatalogReview, $this> */
    public function catalogReviews(): HasMany
    {
        return $this->hasMany(CatalogReview::class);
    }

    /** @return HasMany<CartItem, $this> */
    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<NewsletterSubscriber, $this> */
    public function newsletterSubscriptions(): HasMany
    {
        return $this->hasMany(NewsletterSubscriber::class);
    }
}
