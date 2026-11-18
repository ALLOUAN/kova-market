<?php

namespace App\Filament\Resources\Payments\Tables;

use App\Enums\TransactionStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Payments\PaymentActions;
use App\Filament\Support\CsvExport;
use App\Models\Payment;
use App\Services\Payments\CinetPayException;
use App\Services\Payments\OnlinePayments;
use App\Support\Money;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class PaymentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('order'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Lancé le')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('order.number')
                    ->label('Commande')
                    ->weight('bold')
                    ->searchable()
                    ->url(fn (Payment $record) => $record->order ? OrderResource::getUrl('view', ['record' => $record->order]) : null),
                TextColumn::make('order.customer_name')
                    ->label('Client')
                    ->searchable()
                    ->description(fn (Payment $record) => $record->order?->formattedPhone()),
                TextColumn::make('amount')->label('Montant')->formatStateUsing(fn (int $state) => Money::format($state))->sortable(),
                TextColumn::make('status')->label('Statut')->badge(),
                TextColumn::make('operator')->label('Moyen')->placeholder('—'),
                TextColumn::make('merchant_transaction_id')->label('Référence KOVA')->searchable()->copyable()->fontFamily('mono'),
                TextColumn::make('gateway_transaction_id')
                    ->label('Référence CinetPay')
                    ->searchable()
                    ->copyable()
                    ->placeholder('—')
                    ->fontFamily('mono')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('payer_phone')->label('Téléphone payeur')->searchable()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('failure_reason')->label('Motif')->placeholder('—')->wrap()->toggleable(),
                TextColumn::make('paid_at')->label('Payé le')->dateTime('d/m/Y H:i')->placeholder('—')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Statut')->options(TransactionStatus::class)->multiple(),
                SelectFilter::make('operator')
                    ->label('Moyen de paiement')
                    ->options(fn () => Payment::query()->whereNotNull('operator')->distinct()->orderBy('operator')->pluck('operator', 'operator')->all()),
                Filter::make('to_refund')
                    ->label('À rembourser (commande annulée)')
                    ->query(fn (Builder $query) => $query->toRefund()),
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from')->label('Du'),
                        DatePicker::make('until')->label('Au'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDate('created_at', '<=', $date))),
            ])
            ->recordActions([
                ViewAction::make()->label('Ouvrir'),
                ActionGroup::make([
                    PaymentActions::check(),
                    PaymentActions::refund(),
                ]),
            ])
            // Selection boxes: check several payments with CinetPay at once, or export them.
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('checkSelected')
                        ->label('Vérifier auprès de CinetPay')
                        ->icon('heroicon-o-arrow-path')
                        ->action(function (Collection $records): void {
                            $open = $records->filter(fn (Payment $payment) => $payment->status->isOpen());
                            $failed = 0;

                            foreach ($open as $payment) {
                                try {
                                    app(OnlinePayments::class)->synchronize($payment, 'back-office');
                                } catch (CinetPayException) {
                                    $failed++;
                                }
                            }

                            Notification::make()
                                ->title(($open->count() - $failed).' paiement(s) vérifié(s)')
                                ->body(collect([
                                    $records->count() > $open->count() ? ($records->count() - $open->count()).' déjà terminé(s), non vérifié(s).' : null,
                                    $failed > 0 ? "CinetPay n’a pas répondu pour {$failed} paiement(s)." : null,
                                ])->filter()->join(' ') ?: null)
                                ->color($failed > 0 ? 'warning' : 'success')
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    CsvExport::bulkAction(
                        'exportSelected',
                        'Exporter la sélection (CSV)',
                        'paiements',
                        ['Lancé le', 'Commande', 'Client', 'Montant (FCFA)', 'Statut', 'Moyen', 'Référence KOVA', 'Référence CinetPay', 'Motif', 'Payé le'],
                        fn (Payment $payment) => [
                            $payment->created_at?->format('d/m/Y H:i'),
                            $payment->order?->number,
                            $payment->order?->customer_name,
                            $payment->amount,
                            $payment->status->getLabel(),
                            $payment->operator,
                            $payment->merchant_transaction_id,
                            $payment->gateway_transaction_id,
                            $payment->failure_reason,
                            $payment->paid_at?->format('d/m/Y H:i'),
                        ],
                    ),
                ])->label('Actions sur la sélection')->button(),
            ])
            ->emptyStateHeading('Aucun paiement en ligne')
            ->emptyStateDescription('Les paiements CinetPay apparaissent ici dès qu’un client choisit le paiement en ligne.');
    }
}
