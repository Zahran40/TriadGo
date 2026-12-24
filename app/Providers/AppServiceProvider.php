<?php

namespace App\Providers;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use App\Models\CheckoutOrder;
use App\Observers\CheckoutOrderObserver;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;

class AppServiceProvider extends ServiceProvider
{
    private const TEST_COMMANDS = '/^(test:|simulate:|midtrans:test|app:fix-cart)/';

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
        // Register observers
        CheckoutOrder::observe(CheckoutOrderObserver::class);

        // Email over HTTPS, for hosting that blocks SMTP (MAIL_MAILER=brevo)
        Mail::extend('brevo', fn () => (new BrevoTransportFactory(null, HttpClient::create()))
            ->create(new Dsn('brevo+api', 'default', config('services.brevo.key'))));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->user_id ?: $request->ip()));

        if ($this->app->isProduction()) {
            URL::forceScheme('https');

            // migrate:fresh, db:wipe and similar would erase the live data
            DB::prohibitDestructiveCommands();

            // The test commands create or change real orders
            Event::listen(function (CommandStarting $event) {
                if (preg_match(self::TEST_COMMANDS, (string) $event->command)) {
                    throw new \RuntimeException("The command {$event->command} is for development only.");
                }
            });
        }
    }
}
