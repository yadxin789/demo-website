<?php

declare(strict_types=1);

namespace App\Modules\Ec\Providers;

use App\Modules\Ec\Http\Middleware\AuthorizeEcPermission;
use App\Modules\Ec\Http\Middleware\EnsureEcPost;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class EcServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $configPath = base_path('config/ec.php');
        if (is_file($configPath)) {
            $this->mergeConfigFrom($configPath, 'ec');
        }
    }

    public function boot(): void
    {
        if (! config('products.products.ec.enabled', false)) {
            return;
        }

        Route::aliasMiddleware('ec.permission', AuthorizeEcPermission::class);
        Route::aliasMiddleware('ec.post', EnsureEcPost::class);
        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'ec');
        Paginator::useBootstrapFive();
    }
}
