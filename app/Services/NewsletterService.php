<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\NewsletterSubscriber;
use App\Models\Order;

class NewsletterService
{
    public function discountFor(?int $userId, ?string $email, int $subtotal): int
    {
        if ($subtotal < 1) {
            return 0;
        }

        $normalizedEmail = mb_strtolower(trim((string) $email));
        $subscriber = NewsletterSubscriber::query()
            ->eligibleForFirstOrderDiscount()
            ->where('email', $normalizedEmail)
            ->first();

        if ($subscriber === null || ! $subscriber->isEligibleForFirstOrderDiscount($userId, $normalizedEmail)
            || $this->hasOrderHistory($userId, $normalizedEmail)) {
            return 0;
        }

        return intdiv($subtotal, 10);
    }

    public function eligibleEmail(?int $userId, ?string $email): ?string
    {
        $normalizedEmail = mb_strtolower(trim((string) $email));
        if ($normalizedEmail === '') {
            return null;
        }

        $subscriber = NewsletterSubscriber::query()
            ->eligibleForFirstOrderDiscount()
            ->where('email', $normalizedEmail)
            ->first();

        return $subscriber !== null && $subscriber->isEligibleForFirstOrderDiscount($userId, $normalizedEmail)
            && ! $this->hasOrderHistory($userId, $normalizedEmail)
            ? $normalizedEmail
            : null;
    }

    public function hasOrderHistory(?int $userId, ?string $email): bool
    {
        $query = Order::query()->whereNotIn('payment_status', ['failed', 'expired']);

        if ($userId !== null) {
            $query->where(function ($orders) use ($userId, $email): void {
                $orders->where('user_id', $userId);
                if ($email !== null) {
                    $orders->orWhereRaw('LOWER(customer_email) = ?', [mb_strtolower(trim($email))]);
                }
            });
        } elseif ($email !== null) {
            $query->whereRaw('LOWER(customer_email) = ?', [mb_strtolower(trim($email))]);
        } else {
            return false;
        }

        return $query->exists();
    }

    /** @return array{email: string|null, discount: int} */
    public function recordContext(?int $userId, ?string $email, int $subtotal): array
    {
        $email = $this->eligibleEmail($userId, $email);

        return ['email' => $email, 'discount' => $email === null ? 0 : intdiv(max(0, $subtotal), 10)];
    }
}
