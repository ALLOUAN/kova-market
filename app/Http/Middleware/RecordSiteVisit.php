<?php

namespace App\Http\Middleware;

use App\Services\Storefront\SiteAudience;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Counts the storefront pages people see (App\Services\Storefront\SiteAudience): a full page shown (GET, 200, HTML),
 * not the back-office, the courier app, the background calls, the payment returns or the team itself. A failure
 * to record never stops the page.
 */
class RecordSiteVisit
{
    private const SKIPPED = ['livreur', 'livreur/*', 'paiement/*', 'webhooks/*', 'up', 'sitemap.xml', 'robots.txt'];

    public function __construct(private SiteAudience $audience) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($this->counts($request, $response)) {
            try {
                $this->audience->record($request);
            } catch (Throwable) {
                // The audience is a nice-to-have: the page is served whatever happens here.
            }
        }

        return $response;
    }

    private function counts(Request $request, Response $response): bool
    {
        $admin = trim((string) config('admin.path'), '/');

        return $request->isMethod('GET')
            && $response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && ! $request->expectsJson()
            && ! $request->headers->has('X-Livewire')
            && $request->header('Purpose') !== 'prefetch'
            && ! $request->is(self::SKIPPED)
            && ! $request->is($admin, $admin.'/*')
            && ! $request->routeIs('*livewire.*')
            && ! $this->isTeam($request);
    }

    /** Someone of the team (back-office access) browsing the shop. */
    private function isTeam(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && method_exists($user, 'canAccessPanel') && $user->canAccessPanel(Filament::getPanel('admin'));
    }
}
