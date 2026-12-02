<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\OrderStatusException;
use App\Services\Orders\OrderStatusManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Cancels orders named by their number, as the "Annuler" button of the back-office does (stock put back on sale,
 * history kept, in the name of a super-admin), then with --supprimer moves them to the trash (restorable).
 *
 *   php artisan orders:cancel KM-261130-0040 KM-261130-0041 --motif="Commande de test" --supprimer
 */
#[Signature('orders:cancel {numbers* : Numéros des commandes (KM-…)} {--motif= : Motif de l’annulation} {--supprimer : Mettre ensuite à la corbeille} {--revenir : Revenir d’abord en arrière (commande livrée par erreur)}')]
#[Description('Cancel orders by number (stock put back), and optionally move them to the trash')]
class CancelOrders extends Command
{
    public function handle(OrderStatusManager $statuses): int
    {
        $reason = trim((string) $this->option('motif'));

        if ($reason === '') {
            $this->error('Indiquez le motif : --motif="…"');

            return self::FAILURE;
        }

        $admin = User::role(Role::SuperAdmin->value)->orderBy('id')->first();

        if (! $admin) {
            $this->error('Aucun super-admin pour signer l’annulation.');

            return self::FAILURE;
        }

        $failed = false;

        foreach ($this->argument('numbers') as $number) {
            $order = Order::query()->where('number', $number)->first();

            if (! $order) {
                $this->error("$number : introuvable (ou déjà à la corbeille).");
                $failed = true;

                continue;
            }

            if ($order->status !== OrderStatus::Cancelled) {
                try {
                    // --revenir: an order gone too far (e.g. marked delivered by mistake) goes back step by step, as
                    // with "Revenir à l'étape précédente" (a delivery undone takes its cash back out), until it can
                    // be cancelled.
                    while ($this->option('revenir') && ! $order->canBecome(OrderStatus::Cancelled) && $statuses->mayRollBack($order, $admin)) {
                        $statuses->rollBack($order, $admin, $reason);
                        $order->refresh();
                        $this->line("$number : revenue à « {$order->status->getLabel()} ».");
                    }

                    $statuses->move($order, OrderStatus::Cancelled, $admin, $reason);
                } catch (OrderStatusException $exception) {
                    $this->error("$number : ".$exception->getMessage());
                    $failed = true;

                    continue;
                }
            }

            if ($this->option('supprimer')) {
                $order->refresh()->delete();
            }

            $this->info("$number : annulée".($this->option('supprimer') ? ' et mise à la corbeille' : '').'.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
