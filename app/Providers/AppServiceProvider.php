<?php

namespace App\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        Blade::directive('userTime', function (string $expression): string {
            return "<?php echo \\App\\Helpers\\TimeHelper::toUserTz($expression); ?>";
        });

        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }
    }
}
