<?php

namespace App\Filament\Resources\AbandonedCarts\Pages;

use App\Enums\Permission;
use App\Filament\Resources\AbandonedCarts\AbandonedCartResource;
use App\Models\Setting;
use App\Services\Cart\AbandonedCarts;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListAbandonedCarts extends ListRecords
{
    protected static string $resource = AbandonedCartResource::class;

    public function getTitle(): string
    {
        return 'Paniers abandonnés';
    }

    public function getBreadcrumb(): string
    {
        return 'Liste';
    }

    public function getSubheading(): ?string
    {
        return 'Paniers laissés avec des articles, sans commande depuis plus de '.app(AbandonedCarts::class)->delayMinutes().' minutes. Relancez-les sur WhatsApp ou exportez-les vers une audience publicitaire Meta.';
    }

    public function getTabs(): array
    {
        $reachable = fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNotNull('contact_phone')->orWhereHas('user', fn (Builder $query) => $query->whereNotNull('phone')));

        return [
            'to_remind' => Tab::make('À relancer')->modifyQueryUsing(fn (Builder $query) => $reachable($query)->whereNull('reminded_at')),
            'reminded' => Tab::make('Déjà relancés')->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('reminded_at')),
            'anonymous' => Tab::make('Sans contact')->modifyQueryUsing(fn (Builder $query) => $query->whereNull('contact_phone')->where(fn (Builder $query) => $query->whereNull('user_id')->orWhereHas('user', fn (Builder $query) => $query->whereNull('phone')))),
            'all' => Tab::make('Tous'),
        ];
    }

    protected function getHeaderActions(): array
    {
        $carts = app(AbandonedCarts::class);

        return [
            // The reminder is written here, and can be rewritten at will: every next reminder uses the new text.
            Action::make('message')
                ->label('Message de relance')
                ->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->visible(fn () => auth()->user()->can(Permission::ManageOrders->value))
                ->modalHeading('Message de relance WhatsApp')
                ->modalDescription('Les mots entre accolades sont remplacés pour chaque client : '.collect(AbandonedCarts::PLACEHOLDERS)->map(fn (string $meaning, string $word) => "{$word} ({$meaning})")->join(', ').'.')
                ->modalSubmitActionLabel('Enregistrer')
                ->fillForm(fn () => ['message' => $carts->messageTemplate(), 'delay' => $carts->delayMinutes()])
                ->schema([
                    Textarea::make('message')
                        ->label('Message')
                        ->rows(9)
                        ->required()
                        ->maxLength(1000)
                        ->helperText('Gardez {lien} : il rouvre le panier du client en un clic. Les émojis sont retirés à l’envoi : WhatsApp sur ordinateur les affiche en « � ».'),
                    TextInput::make('delay')
                        ->label('Panier abandonné après')
                        ->integer()
                        ->minValue(5)
                        ->maxValue(10080)
                        ->suffix('minutes sans commande')
                        ->required(),
                ])
                ->extraModalFooterActions([
                    Action::make('reset')
                        ->label('Revenir au message proposé')
                        ->color('gray')
                        ->requiresConfirmation()
                        ->action(function (): void {
                            Setting::store(['carts.reminder_message' => null]);
                            Notification::make()->title('Message proposé rétabli')->success()->send();
                        })
                        ->cancelParentActions(),
                ])
                ->action(function (array $data): void {
                    Setting::store(['carts.reminder_message' => trim($data['message']), 'carts.abandoned_after' => (string) (int) $data['delay']]);
                    Notification::make()->title('Message de relance enregistré')->success()->send();
                }),
        ];
    }
}
