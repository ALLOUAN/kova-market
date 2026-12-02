<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AbandonedCartWhatsAppController;
use Closure;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Laravel\SerializableClosure\SerializableClosure;
use ReflectionFunction;
use ReflectionParameter;
use Tests\TestCase;

/**
 * In production the routes are cached (php artisan optimize): a route answered by a closure is written down from
 * its source code and read back. A closure declared on the same line as another came back as the wrong one ("Relancer
 * sur WhatsApp" answered an error 500). Each closure route goes through that round trip here, in memory only.
 */
class RouteCacheTest extends TestCase
{
    public function test_every_closure_route_comes_back_from_the_cache_as_itself(): void
    {
        $closures = collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => ($route->getAction('uses') ?? null) instanceof Closure)
            // The store's own closures (packages build theirs differently).
            ->filter(fn (Route $route) => str_starts_with((string) (new ReflectionFunction($route->getAction('uses')))->getFileName(), base_path('app'))
                || str_starts_with((string) (new ReflectionFunction($route->getAction('uses')))->getFileName(), base_path('routes')));

        foreach ($closures as $route) {
            $original = $route->getAction('uses');
            $restored = unserialize(serialize(new SerializableClosure($original)))->getClosure();

            $this->assertSame(
                $this->signature($original),
                $this->signature($restored),
                "La route {$route->uri()} ne revient pas identique du cache des routes.",
            );
        }
    }

    public function test_the_abandoned_cart_whatsapp_reminder_is_answered_by_its_controller(): void
    {
        $route = Router::getRoutes()->getByName('filament.admin.abandoned-carts.whatsapp');

        $this->assertSame(AbandonedCartWhatsAppController::class, $route->getActionName());
    }

    /**
     * @return array{string, list<string>}
     */
    private function signature(Closure $closure): array
    {
        $function = new ReflectionFunction($closure);

        return [(string) $function->getReturnType(), array_map(fn (ReflectionParameter $parameter) => $parameter->getName(), $function->getParameters())];
    }
}
