<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryMode;
use App\Models\Courier;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\DeliveryForCourier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Who delivers what (F-123, F-124). A confirmed order enters the queue of the zone of its commune; depending on
 * the setting it is given at once to the active courier of the zone with the fewest open deliveries, or waits for
 * the first courier of the zone who takes it. The back-office can always give it to someone else. A courier only
 * ever sees the orders of their zones that nobody took, and their own.
 */
class DeliveryDispatcher
{
    public const AUTOMATIC = 'automatique';

    public const FIRST_TO_ACCEPT = 'premier';

    public function mode(): string
    {
        return Setting::get('delivery.assignment_mode') === self::AUTOMATIC ? self::AUTOMATIC : self::FIRST_TO_ACCEPT;
    }

    /**
     * Orders waiting in the queue of the courier's zones.
     *
     * @return Builder<Order>
     */
    public function queueFor(Courier $courier): Builder
    {
        $zones = $courier->zones()->pluck('delivery_zones.id');

        return $this->waiting()->whereHas('commune', fn (Builder $query) => $query->whereIn('delivery_zone_id', $zones));
    }

    /**
     * Everything a courier may open: their own orders and the queue of their zones.
     *
     * @return Builder<Order>
     */
    public function visibleTo(Courier $courier): Builder
    {
        return Order::query()->where(fn (Builder $query) => $query
            ->where('courier_id', $courier->getKey())
            ->orWhereIn('id', $this->queueFor($courier)->select('orders.id')));
    }

    /**
     * A confirmed order (or one given back) is dispatched according to the mode.
     */
    public function enqueue(Order $order): void
    {
        if ($order->courier_id !== null || ! $order->delivery_mode->usesCouriers() || ! in_array($order->status, Courier::OPEN_STATUSES, true)) {
            return;
        }

        if ($this->mode() === self::AUTOMATIC && $this->assignAutomatically($order)) {
            return;
        }

        Notification::send(
            $this->couriersOfZone($order)->with('user')->get()->map->user,
            new DeliveryForCourier($order, DeliveryForCourier::WAITING),
        );
    }

    /**
     * The courier of the zone with the fewest open deliveries (the oldest account on a tie), or none.
     */
    public function assignAutomatically(Order $order): ?Courier
    {
        $courier = $this->couriersOfZone($order)->withCount('openOrders')->orderBy('open_orders_count')->orderBy('id')->first();

        if ($courier) {
            $this->assign($order, $courier);
        }

        return $courier;
    }

    /**
     * "Je prends cette livraison": the order row is locked, so of two couriers accepting at once only the first
     * one gets it.
     *
     * @throws DispatchException
     */
    public function accept(Order $order, Courier $courier): Order
    {
        return DB::transaction(function () use ($order, $courier): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->getKey());

            if ($locked->courier_id !== null) {
                throw new DispatchException($locked->courier_id === $courier->getKey()
                    ? 'Cette livraison est déjà la vôtre.'
                    : 'Un autre livreur vient de prendre cette livraison.');
            }

            if (! $this->queueFor($courier)->whereKey($locked->getKey())->exists()) {
                throw new DispatchException('Cette commande n’est plus à livrer dans vos zones.');
            }

            $this->give($locked, $courier, $courier->user);

            return $locked;
        });
    }

    /**
     * Gives the order to a courier (automatic dispatch or back-office), who is told by SMS.
     *
     * @throws DispatchException
     */
    public function assign(Order $order, Courier $courier, ?User $by = null): Order
    {
        if ($courier->isSuspended()) {
            throw new DispatchException('Ce livreur est suspendu.');
        }

        if (! in_array($order->status, Courier::OPEN_STATUSES, true)) {
            throw new DispatchException('Cette commande n’est plus à livrer.');
        }

        if (! $order->delivery_mode->usesCouriers()) {
            throw new DispatchException('Cette commande est expédiée vers l’intérieur : elle ne passe pas par un livreur.');
        }

        $this->give($order, $courier, $by);
        Notification::route('sms', $courier->user->phone)->notify(new DeliveryForCourier($order, DeliveryForCourier::ASSIGNED));

        return $order;
    }

    /**
     * Takes the order back from its courier (suspension, back-office) and puts it in the queue again.
     */
    public function release(Order $order, ?User $by = null): void
    {
        $courier = $order->courier;
        $order->forceFill(['courier_id' => null, 'assigned_at' => null])->save();

        activity('livraisons')->performedOn($order)->causedBy($by)
            ->withProperties(['livreur' => $courier?->name()])
            ->log("Commande {$order->number} retirée au livreur");

        $this->enqueue($order);
    }

    private function give(Order $order, Courier $courier, ?User $by): void
    {
        $order->forceFill(['courier_id' => $courier->getKey(), 'assigned_at' => now()])->save();

        activity('livraisons')->performedOn($order)->causedBy($by)
            ->withProperties(['livreur' => $courier->name()])
            ->log("Commande {$order->number} confiée à {$courier->name()}");
    }

    /**
     * Orders waiting for a courier, all zones: the delivery dashboard's queue.
     *
     * @return Builder<Order>
     */
    public function unassigned(): Builder
    {
        return $this->waiting();
    }

    /**
     * Available couriers to give an order to, those of its zone first, each with their deliveries in progress
     * (for the back-office's courier pickers).
     *
     * @return array<string, array<int, string>>
     */
    public function courierOptions(Order $order): array
    {
        $zone = $order->commune?->delivery_zone_id;
        $couriers = Courier::query()->available()->with(['user', 'zones'])->withCount('openOrders')->get();
        $label = fn (Courier $courier) => "{$courier->name()} ({$courier->open_orders_count} en cours)";

        [$ofZone, $others] = $couriers->partition(fn (Courier $courier) => $courier->zones->contains('id', $zone));

        return array_filter([
            'Zone de la commande' => $ofZone->mapWithKeys(fn (Courier $courier) => [$courier->id => $label($courier)])->all(),
            'Autres livreurs' => $others->mapWithKeys(fn (Courier $courier) => [$courier->id => $label($courier)])->all(),
        ]);
    }

    /**
     * Couriers who can take several orders at once (back-office bulk assignment): the available ones, with their zones
     * and their open deliveries, the least busy first.
     *
     * @return array<int, string>
     */
    public function bulkCourierOptions(): array
    {
        return Courier::query()->available()->with(['user', 'zones'])->withCount('openOrders')->get()
            ->sortBy([['open_orders_count', 'asc'], ['id', 'asc']])
            ->mapWithKeys(fn (Courier $courier) => [$courier->id => $courier->name()
                .($courier->zones->isNotEmpty() ? ' · '.$courier->zones->pluck('name')->join(', ') : '')
                ." ({$courier->open_orders_count} en cours)"])
            ->all();
    }

    /**
     * @return Builder<Order>
     */
    private function waiting(): Builder
    {
        // Orders shipped to the interior travel by carrier, never with the Abidjan couriers.
        return Order::query()->whereNull('courier_id')->whereIn('status', Courier::OPEN_STATUSES)->where('delivery_mode', DeliveryMode::Abidjan);
    }

    /**
     * @return Builder<Courier>
     */
    private function couriersOfZone(Order $order): Builder
    {
        $zone = $order->commune?->delivery_zone_id;

        return Courier::query()->available()->whereHas('zones', fn (Builder $query) => $query->whereKey($zone ?? 0));
    }
}
