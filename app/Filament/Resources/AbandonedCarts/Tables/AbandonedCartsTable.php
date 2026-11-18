<?php

namespace App\Filament\Resources\AbandonedCarts\Tables;

use App\Enums\Permission;
use App\Filament\Support\CsvExport;
use App\Models\Cart;
use App\Models\CartItem;
use App\Services\Cart\AbandonedCarts;
use App\Support\Money;
use App\Support\PhoneNumber;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class AbandonedCartsTable
{
    public static function configure(Table $table): Table
    {
        $carts = app(AbandonedCarts::class);

        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('customer')
                    ->label('Client')
                    ->state(fn (Cart $record) => $carts->contact($record)['name'] ?: 'Visiteur anonyme')
                    ->description(fn (Cart $record) => ($phone = $carts->contact($record)['phone']) ? PhoneNumber::format($phone) : ($carts->contact($record)['email'] ?: 'Aucun contact laissé'))
                    ->weight('bold'),
                TextColumn::make('articles')
                    ->label('Articles')
                    ->state(fn (Cart $record) => $record->items->map(fn (CartItem $item) => $item->quantity.' × '.($item->variant?->product?->name ?? 'Article retiré'))->all())
                    ->listWithLineBreaks()
                    ->limitList(3)
                    ->expandableLimitedList()
                    // One article per line, never cut inside its name.
                    ->extraAttributes(['style' => 'white-space: nowrap']),
                TextColumn::make('value')
                    ->label('Montant')
                    ->state(fn (Cart $record) => $carts->value($record))
                    ->formatStateUsing(fn (int $state) => Money::format($state))
                    ->weight('semibold'),
                TextColumn::make('checkout_started_at')
                    ->label('Étape')
                    ->state(fn (Cart $record) => $record->checkout_started_at ? 'Formulaire de commande' : 'Panier')
                    ->badge()
                    ->color(fn (string $state) => $state === 'Panier' ? 'gray' : 'warning'),
                TextColumn::make('updated_at')
                    ->label('Dernière activité')
                    ->since()
                    ->dateTimeTooltip('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('reminded_at')
                    ->label('Relancé')
                    ->since()
                    ->placeholder('Pas encore')
                    ->description(fn (Cart $record) => $record->reminders_count > 1 ? $record->reminders_count.' relances' : null)
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('whatsapp')
                    ->label(fn (Cart $record) => $record->reminded_at ? 'Relancer à nouveau' : 'Relancer')
                    ->tooltip('Ouvre WhatsApp avec le message de relance prêt à envoyer')
                    ->icon('heroicon-o-chat-bubble-oval-left-ellipsis')
                    ->color('success')
                    ->button()
                    ->visible(fn (Cart $record) => $carts->whatsappUrl($record) !== null && auth()->user()->can(Permission::ManageOrders->value))
                    ->url(fn (Cart $record) => route('filament.admin.abandoned-carts.whatsapp', $record), shouldOpenInNewTab: true),
                Action::make('preview')
                    ->label('Aperçu du message')
                    ->icon('heroicon-o-eye')
                    ->iconButton()
                    ->color('gray')
                    ->visible(fn (Cart $record) => $carts->whatsappUrl($record) !== null)
                    ->modalHeading('Message envoyé à ce client')
                    ->modalContent(fn (Cart $record) => str(e($carts->message($record)))->replace("\n", '<br>')->wrap('<p style="white-space:normal;line-height:1.6">', '</p>')->toHtmlString())
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fermer'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    CsvExport::metaAudienceAction('audience-paniers-abandonnes', fn (Cart $cart) => [...$carts->contact($cart), 'city' => 'abidjan']),
                    CsvExport::bulkAction(
                        'exportSelected',
                        'Exporter la sélection (CSV)',
                        'paniers-abandonnes',
                        ['Client', 'Téléphone', 'E-mail', 'Articles', 'Montant (FCFA)', 'Dernière activité', 'Relancé le', 'Lien du panier'],
                        fn (Cart $cart) => [
                            $carts->contact($cart)['name'],
                            ($phone = $carts->contact($cart)['phone']) ? PhoneNumber::format($phone) : '',
                            $carts->contact($cart)['email'],
                            $carts->articles($cart),
                            $carts->value($cart),
                            $cart->updated_at?->format('d/m/Y H:i'),
                            $cart->reminded_at?->format('d/m/Y H:i'),
                            $carts->resumeUrl($cart),
                        ],
                    ),
                    BulkAction::make('markReminded')
                        ->label('Marquer comme relancés')
                        ->icon('heroicon-o-check')
                        ->action(function (Collection $records) use ($carts): void {
                            $records->each(fn (Cart $cart) => $carts->markReminded($cart));
                            Notification::make()->title($records->count().' panier(s) marqué(s) comme relancé(s)')->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('emptySelected')
                        ->label('Vider ces paniers')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->visible(fn () => auth()->user()->can(Permission::ManageOrders->value))
                        ->requiresConfirmation()
                        ->modalDescription('Les articles de ces paniers sont retirés : ils sortent de la liste. Les clients ne retrouveront plus ces articles dans leur panier.')
                        ->action(function (Collection $records): void {
                            $records->each(fn (Cart $cart) => $cart->items()->delete());
                            Notification::make()->title($records->count().' panier(s) vidé(s)')->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ])->label('Actions sur la sélection')->button(),
            ])
            ->emptyStateIcon('heroicon-o-shopping-cart')
            ->emptyStateHeading('Aucun panier abandonné ici')
            ->emptyStateDescription('Les paniers laissés sans commande apparaissent ici après le délai choisi dans « Message de relance ».');
    }
}
