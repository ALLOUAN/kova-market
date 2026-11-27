<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use App\Services\Cart\CartManager;
use App\Services\Catalog\BundleOffers;
use App\Services\Catalog\QuantityOffers;
use App\Services\Sms\LogSmsGateway;
use App\Services\Sms\NullSmsGateway;
use App\Services\Sms\SmsGateway;
use App\Services\Storefront\CatalogService;
use App\Services\Storefront\Comparison;
use App\Services\Storefront\ConfigOverrides;
use App\Services\Storefront\NavigationService;
use App\Services\Storefront\Wishlist;
use App\Services\WhatsApp\CloudWhatsAppGateway;
use App\Services\WhatsApp\LogWhatsAppGateway;
use App\Services\WhatsApp\NullWhatsAppGateway;
use App\Services\WhatsApp\TwilioWhatsAppGateway;
use App\Services\WhatsApp\WhatsAppGateway;
use App\View\Composers\StorefrontLayoutComposer;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(CatalogService::class);
        $this->app->scoped(NavigationService::class);
        $this->app->scoped(CartManager::class);
        $this->app->scoped(Wishlist::class);
        $this->app->scoped(Comparison::class);
        // Quantity offers read once per request, whatever the number of products priced.
        $this->app->scoped(QuantityOffers::class);
        $this->app->scoped(BundleOffers::class);

        // Preproduction holds real customers after the monthly restore test (F-173): its e-mails and SMS are only
        // written to the log, whatever its .env says.
        if ($this->app->environment('staging')) {
            config(['mail.default' => 'log', 'services.sms.driver' => 'log', 'services.whatsapp.driver' => 'log']);
        }

        // WhatsApp Business (F-134): Meta's Cloud API once its keys are set, the log file locally.
        $this->app->singleton(WhatsAppGateway::class, fn () => match (config('services.whatsapp.driver')) {
            'cloud' => new CloudWhatsAppGateway(
                (string) config('services.whatsapp.token'),
                (string) config('services.whatsapp.phone_number_id'),
                (string) config('services.whatsapp.api_version'),
                (string) config('whatsapp.language'),
            ),
            'twilio' => new TwilioWhatsAppGateway(
                (string) config('services.whatsapp.twilio.sid'),
                (string) config('services.whatsapp.twilio.token'),
                (string) config('services.whatsapp.twilio.from'),
            ),
            'log' => new LogWhatsAppGateway,
            'null', null => new NullWhatsAppGateway,
            default => throw new InvalidArgumentException('Pilote WhatsApp inconnu : '.config('services.whatsapp.driver')),
        });

        // SMS provider chosen by configuration (F-131); real providers are added to this match.
        $this->app->singleton(SmsGateway::class, fn () => match (config('services.sms.driver')) {
            'log' => new LogSmsGateway(config('services.sms.sender')),
            // env() turns SMS_DRIVER=null into a real null.
            'null', null => new NullSmsGateway,
            default => throw new InvalidArgumentException('Fournisseur SMS inconnu : '.config('services.sms.driver')),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Production is served over HTTPS only (F-140): generated links and redirects never fall back to http.
        URL::forceHttps($this->app->isProduction());

        // Store name and texts edited in the back-office, for the queued SMS and e-mails too (F-111).
        ConfigOverrides::apply();

        View::composer('layouts.storefront', StorefrontLayoutComposer::class);

        // The storefront theme is built on Bootstrap 5.
        Paginator::useBootstrapFive();

        // The guest cart joins the customer's cart at sign-in (also right after sign-up).
        Event::listen(Login::class, fn (Login $event) => $event->user instanceof User
            ? app(CartManager::class)->mergeGuestCartInto($event->user)
            : null);

        // So do the visitor's favourites.
        Event::listen(Login::class, fn (Login $event) => $event->user instanceof User && app()->bound('request')
            ? app(Wishlist::class)->mergeInto($event->user, request()->cookie(Wishlist::COOKIE))
            : null);

        // Super-admins hold every back-office permission, including the ones added later.
        Gate::before(fn (User $user) => $user->hasRole(Role::SuperAdmin->value) ? true : null);

        // API v1 (F-160): 60 requests a minute per customer, or per address for guests.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        // A suspended account (F-122) loses its API tokens' access like its sessions.
        Sanctum::authenticateAccessTokensUsing(fn (PersonalAccessToken $token, bool $isValid) => $isValid
            && ! ($token->tokenable instanceof User && $token->tokenable->isSuspended()));

        // @money($amount) formats an amount in the store currency, e.g. "15 000 FCFA".
        Blade::directive('money', fn (string $amount) => "<?php echo e(\\App\\Support\\Money::format($amount)); ?>");
    }
}
