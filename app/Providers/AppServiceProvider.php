<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Measurement;
use App\Models\User;
use App\Policies\MeasurementPolicy;
use App\Services\CartService;
use App\ValueObjects\CartOwner;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Measurement::class, MeasurementPolicy::class);

        Gate::define('access-admin', static fn (User $user): bool => $user->hasRole(UserRole::Admin));

        ViewFacade::composer('components.storefront.navbar', function (View $view): void {
            $view->with(
                'cartQuantity',
                app(CartService::class)->quantity(CartOwner::fromRequest(request())),
            );
        });

        ViewFacade::composer(['components.storefront.navbar', 'components.storefront.footer'], function (View $view): void {
            $attributes = request()->attributes;

            if (! $attributes->has('shopCategories')) {
                $attributes->set('shopCategories', Category::query()->orderBy('id')->get(['id', 'name', 'slug']));
            }

            $view->with('shopCategories', $attributes->get('shopCategories'));
        });
    }
}
