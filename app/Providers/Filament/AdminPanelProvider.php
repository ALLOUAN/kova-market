<?php

namespace App\Providers\Filament;

use App\Enums\Permission;
use App\Filament\Auth\AppAuthentication;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\DeliveryDashboard;
use App\Filament\Pages\Finances;
use App\Filament\Pages\Maintenance;
use App\Filament\Pages\Settings;
use App\Filament\Resources\NewsletterCampaigns\NewsletterCampaignResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Support\InitialsAvatar;
use App\Http\Middleware\EnsureTwoFactorForSensitiveRoles;
use App\Models\Cart;
use App\Notifications\AdminLoginCode;
use App\Services\Cart\AbandonedCarts;
use App\Services\Orders\SalesFigures;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Auth\MultiFactor\Pages\SetUpRequiredMultiFactorAuthentication;
use Filament\Forms\Components\OneTimeCodeInput;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function register(): void
    {
        parent::register();

        // "Par page" of every back-office list: from one row at a time (one order per page) up to a hundred.
        Table::configureUsing(fn (Table $table) => $table
            ->paginationPageOptions([1, 5, 10, 25, 50, 100])
            ->defaultPaginationPageOption(10));

        // Local testing aid: show the current code of the local test secret (.env) on the authenticator-app code fields
        // only; the fields of a code sent by e-mail (recognised by their labels) expect the code of the e-mail.
        if ($this->app->isLocal()) {
            OneTimeCodeInput::configureUsing(fn (OneTimeCodeInput $input) => $input
                ->hint(function (OneTimeCodeInput $component): ?string {
                    $emailCodeLabels = array_map(fn (string $key): string => __("filament-panels::auth/multi-factor/email/{$key}.code.label"), [
                        'provider.login_form', 'actions/set-up.modal.form', 'actions/disable.modal.form',
                    ]);

                    if (in_array($component->getLabel(), $emailCodeLabels, true)) {
                        return null;
                    }

                    $code = app(AppAuthentication::class)->getCurrentTestCode();

                    return $code ? 'Code de test (local) : '.$code : null;
                })
                ->hintColor('warning'));
        }
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path(config('admin.path'))
            // "Relancer sur WhatsApp" (Paniers abandonnés): records the reminder, then opens WhatsApp with the message.
            ->authenticatedRoutes(fn () => Route::get('paniers-abandonnes/{cart}/whatsapp', function (Cart $cart, AbandonedCarts $carts) {
                abort_unless(auth()->user()->can(Permission::ManageOrders->value), 403);
                $url = $carts->whatsappUrl($cart->load('user', 'items.variant.product'));
                abort_if($url === null, 404);
                $carts->markReminded($cart);

                return redirect()->away($url);
            })->name('abandoned-carts.whatsapp'))
            ->brandName(config('storefront.name'))
            // The logo's colours (night blue, green, gold): public/assets/admin/kova-admin.css.
            ->brandLogo(asset('assets/images/logo/kova-market.webp'))
            ->darkModeBrandLogo(asset('assets/images/logo/kova-market-dark.webp'))
            ->brandLogoHeight('3.25rem')
            ->favicon(asset(config('storefront.favicon')))
            ->login(Login::class)
            ->profile()
            // Authenticator-app codes, mandatory for super-admins and managers (F-100). The requirement is
            // switched on for the panel; the middleware narrows it down to those roles.
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
                // Or the 6-digit code sent to the account's e-mail, at once and valid 10 minutes.
                EmailAuthentication::make()->codeNotification(AdminLoginCode::class)->codeExpiryMinutes(10),
            ], isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(EnsureTwoFactorForSensitiveRoles::class)
            ->colors([
                // Orange of the logo ("MARKET" and the cart): #F85000 at 400; buttons use 600 (#B83A00) and hover 500 (#CC4400),
                // both AA with white text, otherwise Filament falls back to a pale shade with dark text.
                'primary' => array_map(Color::convertToOklch(...), [
                    50 => '#fff4ec', 100 => '#ffe8da', 200 => '#ffcfb0', 300 => '#ffab7a', 400 => '#f85000', 500 => '#cc4400',
                    600 => '#b83a00', 700 => '#a33400', 800 => '#852b05', 900 => '#6c250a', 950 => '#3a1002',
                ]),
                'gray' => Color::Slate,
            ])
            // Back-office alerts (new and cancelled orders), refreshed every 30 seconds.
            ->userMenuItems(self::quickActions())
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => '<link rel="stylesheet" href="'.e(asset('assets/admin/kova-admin.css').'?v='.@filemtime(public_path('assets/admin/kova-admin.css'))).'">')
            ->defaultAvatarProvider(InitialsAvatar::class)
            // New-order alerts: sound in the open back-office, notifications on the team's devices.
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.push.head'))
            // Chart plugins (total in the doughnut, crosshair), before Filament draws its charts.
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => '<script src="'.e(asset('assets/admin/kova-charts.js').'?v='.@filemtime(public_path('assets/admin/kova-charts.js'))).'"></script>')
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.push.config'))
            // User menu: who is signed in, above "Profil".
            ->renderHook(PanelsRenderHook::USER_MENU_PROFILE_BEFORE, fn () => view('filament.user-menu.header'))
            // Sign-in and required two-factor set-up: the brand shapes behind the card, the help and the steps in it.
            ->renderHook(PanelsRenderHook::SIMPLE_LAYOUT_START, fn () => view('filament.auth.login-shapes'), scopes: [Login::class, SetUpRequiredMultiFactorAuthentication::class])
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_END, fn () => view('filament.auth.mfa-steps'), scopes: SetUpRequiredMultiFactorAuthentication::class)
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn () => view('filament.auth.login-help'), scopes: Login::class)
            ->navigationGroups(['Ventes', 'Catalogue', 'Promotions', 'Livraison', 'Contenus', 'Administration'])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            // Dashboard: App\Filament\Pages\Dashboard (found with the other pages), widgets from App\Filament\Widgets.
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    /**
     * Shortcuts of the user menu (avatar, top right), in two groups under "Profil": everyday work, then the store's
     * settings. Each one shows only to those allowed to open it.
     *
     * @return list<array<string, Action>>
     */
    private static function quickActions(): array
    {
        $can = fn (Permission $permission): bool => (bool) auth()->user()?->can($permission->value);

        return [
            [
                'storefront' => Action::make('storefront')
                    ->label('Voir la boutique')
                    // Marks the group, titled "Raccourcis" by kova-admin.css (.kum-*).
                    ->extraAttributes(['class' => 'kum-group-shortcuts'])
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (): string => route('home'), shouldOpenInNewTab: true),
                'orders' => Action::make('orders')
                    ->label('Commandes à traiter')
                    ->icon(Heroicon::OutlinedShoppingBag)
                    ->badge(fn (): ?int => app(SalesFigures::class)->toHandle() ?: null)
                    ->badgeColor('warning')
                    ->url(fn (): string => OrderResource::getUrl('index', ['tab' => 'to_handle']))
                    ->visible(fn (): bool => $can(Permission::ViewOrders)),
                'product' => Action::make('product')
                    ->label('Ajouter un produit')
                    ->icon(Heroicon::OutlinedPlus)
                    ->url(fn (): string => ProductResource::getUrl('create'))
                    ->visible(fn (): bool => $can(Permission::ManageCatalog)),
                'delivery' => Action::make('delivery')
                    ->label('Livraisons')
                    ->icon(Heroicon::OutlinedTruck)
                    ->url(fn (): string => DeliveryDashboard::getUrl())
                    ->visible(fn (): bool => DeliveryDashboard::canAccess()),
                'finances' => Action::make('finances')
                    ->label('Finances')
                    ->icon(Heroicon::OutlinedChartBarSquare)
                    ->url(fn (): string => Finances::getUrl())
                    ->visible(fn (): bool => Finances::canAccess()),
                'campaign' => Action::make('campaign')
                    ->label('Nouvelle campagne e-mail')
                    ->icon(Heroicon::OutlinedMegaphone)
                    ->url(fn (): string => NewsletterCampaignResource::getUrl('create'))
                    ->visible(fn (): bool => $can(Permission::ManagePromotions)),
            ],
            [
                'settings' => Action::make('settings')
                    ->label('Paramètres de la boutique')
                    ->extraAttributes(['class' => 'kum-group-admin'])
                    ->icon(Heroicon::OutlinedCog6Tooth)
                    ->url(fn (): string => Settings::getUrl())
                    ->visible(fn (): bool => Settings::canAccess()),
                'maintenance' => Action::make('maintenance')
                    ->label('Maintenance')
                    ->icon(Heroicon::OutlinedWrenchScrewdriver)
                    ->badge(fn (): ?string => Maintenance::getNavigationBadge())
                    ->badgeColor('danger')
                    ->url(fn (): string => Maintenance::getUrl())
                    ->visible(fn (): bool => Maintenance::canAccess()),
            ],
        ];
    }
}
