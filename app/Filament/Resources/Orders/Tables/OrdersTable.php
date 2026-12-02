<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Enums\DeliveryMode;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Permission;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Delivery\DeliveryDispatcher;
use App\Services\Delivery\DispatchException;
use App\Services\Finance\FinancePeriod;
use App\Services\Orders\OrderStatusException;
use App\Services\Orders\OrderStatusManager;
use App\Support\Money;
use App\Support\OrderShare;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Newest first; orders of the same second keep the order they were placed in.
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('created_at')->orderByDesc('id'))
            ->columns([
                TextColumn::make('number')->label('Commande')->searchable()->weight('bold'),
                TextColumn::make('created_at')->label('Date')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('customer_name')
                    ->label('Client')
                    ->searchable()
                    ->description(fn (Order $record) => $record->formattedPhone()),
                TextColumn::make('phone')->label('Téléphone')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('commune_name')->label('Destination')
                    ->formatStateUsing(fn (Order $record) => $record->destinationLabel())
                    ->description(fn (Order $record) => $record->zone_name),
                // Products (after discounts) and delivery fees, then the total; the footer sums the orders shown (filters).
                TextColumn::make('products')
                    ->label('Produits')
                    ->state(fn (Order $record) => $record->total - $record->shipping_fee)
                    ->formatStateUsing(fn (int $state) => Money::format($state))
                    ->summarize(Summarizer::make()->label('Produits')->using(fn (QueryBuilder $query) => (int) $query->sum(DB::raw('total - shipping_fee')))->formatStateUsing(fn ($state) => Money::format((int) $state)))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('shipping_fee')
                    ->label('Livraison')
                    ->formatStateUsing(fn (int $state) => Money::format($state))
                    ->summarize(Sum::make()->label('Frais')->formatStateUsing(fn ($state) => Money::format((int) $state)))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('total')
                    ->label('Total')
                    ->formatStateUsing(fn (int $state) => Money::format($state))
                    ->summarize(Sum::make()->label('Total')->formatStateUsing(fn ($state) => Money::format((int) $state)))
                    ->sortable(),
                TextColumn::make('payment_method')->label('Mode de paiement')->badge()->color('gray')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('payment_status')->label('Paiement')->badge(),
                TextColumn::make('status')->label('Statut')->badge(),
                TextColumn::make('courier.user.name')->label('Livreur')->placeholder('—')->toggleable(),
            ])
            ->filters([
                // Handled: delivered or cancelled, nothing left to do on them.
                TernaryFilter::make('handled')
                    ->label('Traitement')
                    ->placeholder('Toutes')
                    ->trueLabel('Traitées (livrées ou annulées)')
                    ->falseLabel('À traiter (en cours)')
                    ->queries(
                        true: fn (Builder $query) => $query->whereIn('status', [OrderStatus::Delivered, OrderStatus::Cancelled]),
                        false: fn (Builder $query) => $query->whereNotIn('status', [OrderStatus::Delivered, OrderStatus::Cancelled]),
                    ),
                TrashedFilter::make()
                    ->label('Corbeille')
                    ->placeholder('Sans les supprimées')
                    ->trueLabel('Avec les supprimées')
                    ->falseLabel('Supprimées seulement'),
                SelectFilter::make('courier_id')
                    ->label('Livreur')
                    ->relationship('courier.user', 'name'),
                Filter::make('unassigned')
                    ->label('Sans livreur (à livrer)')
                    ->query(fn (Builder $query) => $query->whereNull('courier_id')->whereIn('status', Courier::OPEN_STATUSES)),
                SelectFilter::make('status')->label('Statut')->options(OrderStatus::class)->multiple(),
                SelectFilter::make('payment_status')->label('Paiement')->options(PaymentStatus::class),
                SelectFilter::make('payment_method')->label('Mode de paiement')->options(PaymentMethod::class),
                SelectFilter::make('delivery_mode')->label('Mode de livraison')->options(DeliveryMode::class),
                SelectFilter::make('zone_name')
                    ->label('Zone')
                    ->options(fn () => Order::query()->distinct()->orderBy('zone_name')->pluck('zone_name', 'zone_name')->all()),
                // Order date: a ready-made period (today, this week...) or chosen dates.
                Filter::make('period')
                    ->schema([
                        Select::make('preset')->label('Période')->placeholder('Dates choisies')->options(array_diff_key(FinancePeriod::PRESETS, ['custom' => true])),
                        DatePicker::make('from')->label('Du'),
                        DatePicker::make('until')->label('Au'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if (filled($data['preset'] ?? null)) {
                            $period = FinancePeriod::make($data['preset']);

                            return $query->whereBetween('created_at', [$period->from, $period->to]);
                        }

                        return $query
                            ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDate('created_at', '>=', $date))
                            ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDate('created_at', '<=', $date));
                    })
                    ->indicateUsing(function (array $data): ?string {
                        if (filled($data['preset'] ?? null)) {
                            return FinancePeriod::PRESETS[$data['preset']] ?? null;
                        }

                        return match (true) {
                            filled($data['from'] ?? null) && filled($data['until'] ?? null) => 'Du '.Carbon::parse($data['from'])->format('d/m/Y').' au '.Carbon::parse($data['until'])->format('d/m/Y'),
                            filled($data['from'] ?? null) => 'Depuis le '.Carbon::parse($data['from'])->format('d/m/Y'),
                            filled($data['until'] ?? null) => 'Jusqu’au '.Carbon::parse($data['until'])->format('d/m/Y'),
                            default => null,
                        };
                    }),
            ])
            ->recordActions([
                ViewAction::make()->label('Ouvrir'),
                self::shareAction(),
            ])
            ->toolbarActions([
                self::processSelected(),
                self::assignSelected(),
                self::deleteSelected(),
                self::restoreSelected(),
            ])
            // Handled orders stand out: delivered in green, cancelled greyed (styles in kova-admin.css).
            ->recordClasses(fn (Order $record) => match ($record->status) {
                OrderStatus::Delivered => 'kova-order-row kova-order-row--delivered',
                OrderStatus::Cancelled => 'kova-order-row kova-order-row--cancelled',
                default => null,
            })
            ->emptyStateHeading('Aucune commande');
    }

    /**
     * "Traiter la sélection": every selected order moves on to its next step, or step by step up to the status
     * chosen (stock, payment on delivery and customer messages as for one order). An order that cannot get there
     * (cancelled, delivered, waiting for its online payment...) stays as it is and is counted apart.
     */
    private static function processSelected(): BulkAction
    {
        return BulkAction::make('processSelected')
            ->label('Traiter la sélection')
            ->icon('heroicon-o-check-circle')
            ->color('primary')
            ->visible(fn () => auth()->user()->can(Permission::ManageOrders->value))
            ->modalHeading('Traiter les commandes sélectionnées')
            ->modalSubmitActionLabel('Traiter')
            ->schema([
                Select::make('target')
                    ->label('Passer les commandes à')
                    ->options([
                        'next' => 'L’étape suivante de chaque commande',
                        OrderStatus::Confirmed->value => 'Confirmée',
                        OrderStatus::Preparing->value => 'En préparation',
                        OrderStatus::OutForDelivery->value => 'En livraison (ou expédiée pour l’intérieur)',
                        OrderStatus::Delivered->value => 'Livrée',
                    ])
                    ->default('next')
                    ->selectablePlaceholder(false)
                    ->helperText('Chaque commande passe par toutes les étapes jusqu’au statut choisi ; le client est prévenu comme pour une commande traitée seule.')
                    ->required(),
            ])
            ->action(function (Collection $records, array $data): void {
                $statuses = app(OrderStatusManager::class);
                $user = auth()->user();
                $target = $data['target'] === 'next' ? null : OrderStatus::from($data['target']);
                $moved = 0;
                $skipped = [];

                foreach ($records->sortBy('created_at') as $order) {
                    try {
                        $steps = self::process($order, $target, $statuses, $user);
                    } catch (OrderStatusException $exception) {
                        $skipped[] = $order->number.' : '.$exception->getMessage();

                        continue;
                    }

                    $steps > 0 ? $moved++ : $skipped[] = $order->number.' : déjà traitée ou rien à faire';
                }

                $notification = Notification::make()->title($moved.' commande(s) traitée(s)');
                $skipped === []
                    ? $notification->success()
                    : $notification->warning()->body(count($skipped).' laissée(s) en l’état — '.implode(' ; ', array_slice($skipped, 0, 5)).(count($skipped) > 5 ? '…' : ''));
                $notification->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    /**
     * "Confier à un livreur": the selected orders go to one courier, each with its message as when given one by one.
     * An order the courier cannot take (shipped to the interior, delivered, cancelled, already his) is left aside and
     * named in the summary.
     */
    private static function assignSelected(): BulkAction
    {
        return BulkAction::make('assignSelected')
            ->label('Confier à un livreur')
            ->icon('heroicon-o-truck')
            ->color('gray')
            ->visible(fn () => auth()->user()->can(Permission::ManageOrders->value))
            ->modalHeading('Confier les commandes sélectionnées à un livreur')
            ->modalDescription('Le livreur reçoit chaque commande dans son espace, avec un message. Une commande déjà confiée à un autre livreur lui est retirée.')
            ->modalSubmitActionLabel('Confier')
            ->schema([
                Select::make('courier_id')
                    ->label('Livreur')
                    ->helperText('Les livreurs disponibles, les moins chargés en premier.')
                    ->options(fn () => app(DeliveryDispatcher::class)->bulkCourierOptions())
                    ->searchable()
                    ->required(),
                Toggle::make('confirm_received')
                    ->label('Confirmer d’abord les commandes reçues')
                    ->helperText('Une commande doit être confirmée avant de partir avec un livreur. Décoché, les commandes encore « Reçue » sont laissées de côté.')
                    ->default(true),
            ])
            ->action(function (Collection $records, array $data): void {
                $dispatcher = app(DeliveryDispatcher::class);
                $statuses = app(OrderStatusManager::class);
                $courier = Courier::with('user')->findOrFail($data['courier_id']);
                $given = 0;
                $skipped = [];

                foreach ($records->sortBy('created_at') as $order) {
                    if ($order->courier_id === $courier->id) {
                        $skipped[] = $order->number.' : déjà à ce livreur';

                        continue;
                    }

                    if ($order->status === OrderStatus::Received) {
                        if (! ($data['confirm_received'] ?? false)) {
                            $skipped[] = $order->number.' : pas encore confirmée';

                            continue;
                        }

                        try {
                            $order = $statuses->move($order, OrderStatus::Confirmed, auth()->user());
                        } catch (OrderStatusException $exception) {
                            $skipped[] = $order->number.' : '.$exception->getMessage();

                            continue;
                        }
                    }

                    try {
                        $dispatcher->assign($order, $courier, auth()->user());
                        $given++;
                    } catch (DispatchException $exception) {
                        $skipped[] = $order->number.' : '.$exception->getMessage();
                    }
                }

                $notification = Notification::make()->title("{$given} commande(s) confiée(s) à {$courier->name()}");
                $skipped === []
                    ? $notification->success()
                    : $notification->warning()->body(count($skipped).' laissée(s) de côté — '.implode(' ; ', array_slice($skipped, 0, 5)).(count($skipped) > 5 ? '…' : ''));
                $notification->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    /**
     * Moves one order forward, one step at a time, up to the target (the next step only without target).
     * Returns the number of steps taken.
     *
     * @throws OrderStatusException
     */
    public static function process(Order $order, ?OrderStatus $target, OrderStatusManager $statuses, User $user): int
    {
        $steps = 0;

        // Rank of a status in the order's flow; shipped (interior) and out for delivery (Abidjan) are the same stage.
        $rank = function (Order $order, OrderStatus $status): int {
            $flow = array_map(fn (OrderStatus $step) => $step === OrderStatus::Shipped ? OrderStatus::OutForDelivery : $step, $order->delivery_mode->flow());
            $index = array_search($status === OrderStatus::Shipped ? OrderStatus::OutForDelivery : $status, $flow, true);

            return $index === false ? PHP_INT_MAX : $index;
        };
        $reached = fn (Order $order) => $order->status === OrderStatus::Cancelled || $rank($order, $order->status) >= $rank($order, $target);

        while ($steps < 6 && ($target === null ? $steps === 0 : ! $reached($order))) {
            $next = collect($statuses->availableSteps($order, $user))->first(fn (OrderStatus $status) => $status !== OrderStatus::Cancelled);

            if ($next === null) {
                if ($steps === 0 && $order->nextStatuses() !== []) {
                    throw new OrderStatusException('étape suivante non permise pour le moment');
                }

                break;
            }

            $order = $statuses->move($order, $next, $user);
            $steps++;
        }

        return $steps;
    }

    /**
     * "Supprimer la sélection": cancelled orders only, moved to the trash (soft delete, "Restaurer" brings them back).
     * Delivered or ongoing orders stay: they carry the takings, the stock and the couriers' cash.
     */
    /**
     * "Partager sur WhatsApp": the order written out, WhatsApp opened to pick who receives it (App\Support\OrderShare).
     * Also at the top of an order's page.
     */
    public static function shareAction(): Action
    {
        return Action::make('shareWhatsApp')
            ->label('Partager')
            ->tooltip('Partager la commande sur WhatsApp')
            ->icon('heroicon-o-share')
            ->color('success')
            ->url(fn (Order $record) => OrderShare::url($record), shouldOpenInNewTab: true);
    }

    private static function deleteSelected(): BulkAction
    {
        return BulkAction::make('deleteSelected')
            ->label('Supprimer la sélection')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->visible(fn () => OrderResource::canDeleteAny())
            ->requiresConfirmation()
            ->modalHeading('Supprimer les commandes sélectionnées ?')
            ->modalDescription('Seules les commandes annulées sont supprimées ; elles vont dans la corbeille (filtre « Corbeille ») et peuvent être restaurées. Les commandes livrées ou en cours ne sont pas touchées.')
            ->modalSubmitActionLabel('Supprimer')
            ->action(function (Collection $records): void {
                [$cancelled, $kept] = $records->partition(fn (Order $order) => $order->status === OrderStatus::Cancelled && ! $order->trashed());
                $cancelled->each(fn (Order $order) => $order->delete());

                $notification = Notification::make()->title($cancelled->count().' commande(s) supprimée(s)');
                $kept->isEmpty()
                    ? $notification->success()
                    : $notification->warning()->body($kept->count().' commande(s) non annulée(s) laissée(s) en place : annulez une commande avant de la supprimer.');
                $notification->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    private static function restoreSelected(): BulkAction
    {
        return BulkAction::make('restoreSelected')
            ->label('Restaurer la sélection')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('gray')
            ->visible(fn () => OrderResource::canDeleteAny())
            ->action(function (Collection $records): void {
                $trashed = $records->filter(fn (Order $order) => $order->trashed());
                $trashed->each(fn (Order $order) => $order->restore());
                Notification::make()->title($trashed->count().' commande(s) restaurée(s)')->success()->send();
            })
            ->deselectRecordsAfterCompletion();
    }
}
