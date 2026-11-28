<?php

namespace App\Filament\Resources\Transactions\Tables;

use App\Models\Notification as UserNotification;
use App\Models\Transaction;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification as FilamentNotification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Stripe\StripeClient;

class TransactionsTable
{
    protected const STATUS_LABELS = [
        'pending' => 'En attente',
        'paid' => 'Payée',
        'completed' => 'Terminée',
        'cancelled' => 'Annulée',
        'refunded' => 'Remboursée',
    ];

    protected const SHIPPING_LABELS = [
        'pending' => 'À expédier',
        'shipped' => 'Expédiée',
        'received' => 'Reçue',
        'hand_delivered' => 'Remise en main propre',
        'exchanged' => 'Échangée',
        'given' => 'Donnée',
    ];

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (\Illuminate\Database\Eloquent\Builder $query) => $query->with(['listing:id,title', 'seller:id,name', 'buyer:id,name']))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Date')
                    ->date('d/m/Y')
                    ->description(fn (Transaction $record) => $record->created_at?->format('H:i'))
                    ->sortable(),
                TextColumn::make('listing.title')
                    ->label('Annonce')
                    ->limit(30)
                    ->weight('bold')
                    // Une seule recherche : article, vendeur ou acheteur.
                    ->searchable(query: fn ($query, string $search) => $query->where(fn ($q) => $q
                        ->whereHas('listing', fn ($l) => $l->where('title', 'like', "%{$search}%"))
                        ->orWhereHas('seller', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                        ->orWhereHas('buyer', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))))
                    ->description(fn (Transaction $record) => ($record->lot_id ? '🛍️ Lot n° ' . $record->lot_id . ' · ' : '') . ($record->seller->name ?? '?') . ' → ' . ($record->buyer->name ?? ($record->estDeclaree() ? 'acheteur inconnu' : '?'))),
                TextColumn::make('origine')
                    ->label('Origine')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => \App\Support\OrigineVente::LIBELLES[$state ?? 'normale'] ?? $state)
                    ->color(fn (?string $state) => \App\Support\OrigineVente::COULEURS[$state ?? 'normale'] ?? 'gray')
                    ->url(fn (Transaction $record) => $record->live_session_id ? route('live.show', $record->live_session_id) : null, true)
                    ->tooltip(fn (Transaction $record) => $record->live_session_id ? 'Voir le live n° ' . $record->live_session_id : null),
                TextColumn::make('amount')
                    ->label('Montant')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 2, ',', ' ') . ' €')
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => self::STATUS_LABELS[$state] ?? $state)
                    ->color(fn (?string $state) => match ($state) {
                        'paid' => 'info',
                        'completed' => 'success',
                        'refunded' => 'danger',
                        'cancelled' => 'gray',
                        default => 'warning',
                    })
                    ->description(fn (Transaction $record) => match ($record->delivery_method) {
                        'colissimo' => '📦 Colissimo',
                        'relay' => '🏪 Point relais',
                        'hand_delivery' => '🤝 Main propre',
                        default => $record->delivery_method,
                    }),
                TextColumn::make('fiabilite')
                    ->label('Fiabilité')
                    ->state(fn (Transaction $record) => $record->fiabiliteLibelle())
                    ->badge()
                    ->color(fn (Transaction $record) => Transaction::FIABILITES[$record->fiabilite()][1])
                    ->tooltip(fn (Transaction $record) => Transaction::FIABILITES[$record->fiabilite()][2]),
                TextColumn::make('shipping_status')
                    ->label('Livraison')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => self::SHIPPING_LABELS[$state] ?? $state)
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('id')
                    ->label('N°')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('origine')
                    ->label('Origine de la vente')
                    ->options(\App\Support\OrigineVente::LIBELLES),
                SelectFilter::make('fiabilite')
                    ->label('Fiabilité')
                    ->options(array_map(fn ($f) => $f[0], Transaction::FIABILITES))
                    ->query(fn ($query, array $data) => self::filtrerFiabilite($query, $data['value'] ?? null)),
                SelectFilter::make('status')
                    ->label('Statut')
                    ->options(self::STATUS_LABELS),
                SelectFilter::make('shipping_status')
                    ->label('Livraison')
                    ->options(self::SHIPPING_LABELS),
                SelectFilter::make('delivery_method')
                    ->label('Mode de livraison')
                    ->options([
                        'colissimo' => 'Colissimo',
                        'hand_delivery' => 'Main propre',
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
                static::refundAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /** Même règle que Transaction::fiabilite(), en requête. */
    public static function filtrerFiabilite($query, ?string $fiabilite)
    {
        return match ($fiabilite) {
            'en_ligne' => $query->enLigne(),
            'echange' => $query->where('payment_method', 'echange'),
            'don' => $query->where('payment_method', 'don'),
            'contestee' => $query->where('payment_method', 'especes')->whereNotNull('acheteur_conteste_at'),
            'confirmee' => $query->where('payment_method', 'especes')->whereNull('acheteur_conteste_at')->whereNotNull('acheteur_confirme_at'),
            'declaree_membre' => $query->where('payment_method', 'especes')->whereNull('acheteur_conteste_at')->whereNull('acheteur_confirme_at')->whereNotNull('buyer_id'),
            'declaree_inconnu' => $query->where('payment_method', 'especes')->whereNull('acheteur_conteste_at')->whereNull('acheteur_confirme_at')->whereNull('buyer_id'),
            default => $query,
        };
    }

    /**
     * Action « Rembourser l'acheteur ».
     * Sécurité : visible uniquement si un paiement Stripe existe ET que le
     * vendeur n'a PAS encore été payé (pas de transfert/versement), pour éviter
     * que la plateforme rembourse alors qu'elle a déjà versé le vendeur.
     */
    public static function refundAction(): Action
    {
        return Action::make('refund')
            ->label('Rembourser')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Rembourser l\'acheteur ?')
            ->modalDescription(fn (Transaction $record) => 'Rembourser '
                . number_format((float) $record->amount, 2, ',', ' ')
                . ' € à l\'acheteur pour la vente #' . $record->id
                . '. Cette action est irréversible.')
            ->modalSubmitActionLabel('Rembourser')
            ->visible(fn (Transaction $record) => in_array($record->status, ['paid', 'completed'], true)
                && ! empty($record->stripe_payment_intent_id)
                && empty($record->stripe_transfer_id)
                && empty($record->released_at))
            ->action(function (Transaction $record) {
                if (! empty($record->stripe_transfer_id) || ! empty($record->released_at)) {
                    FilamentNotification::make()
                        ->title('Impossible : le vendeur a déjà été payé.')
                        ->danger()->send();

                    return;
                }

                try {
                    $stripe = new StripeClient(env('STRIPE_SECRET'));

                    // Décision produit :
                    //   - jamais expédié (pas de suivi) -> remboursement INTÉGRAL
                    //     (prix + protection + port) ;
                    //   - déjà expédié -> prix + protection uniquement.
                    $refundEuros = $record->refundAmountEuros();
                    $refundCents = (int) round($refundEuros * 100);
                    $refundScope = $record->hasBeenShipped()
                        ? 'prix_plus_protection'
                        : 'integral_port_compris';

                    $refund = $stripe->refunds->create([
                        'payment_intent' => $record->stripe_payment_intent_id,
                        'amount' => $refundCents,
                        'metadata' => [
                            'transaction_id' => $record->id,
                            'reason' => 'remboursement_admin',
                            'refund_scope' => $refundScope,
                        ],
                    ]);

                    // Les frais Stripe de la transaction initiale ne sont PAS
                    // restitués par Stripe : perte sèche à suivre comme coût variable.
                    $stripeFeeLoss = round(($refundEuros * 0.015) + 0.25, 2);
                    \Illuminate\Support\Facades\Log::warning('Remboursement : frais Stripe non restitués (coût variable)', [
                        'transaction_id' => $record->id,
                        'refund_eur' => $refundEuros,
                        'estimated_stripe_fee_loss_eur' => $stripeFeeLoss,
                        'stripe_refund_id' => $refund->id,
                    ]);

                    $record->update(['status' => 'refunded']);

                    if ($record->listing && $record->listing->status === 'sold') {
                        $record->listing->update(['status' => 'published']);
                    }

                    if ($record->buyer_id) {
                        UserNotification::create([
                            'user_id' => $record->buyer_id,
                            'type' => 'transaction_refunded',
                            'title' => 'Remboursement effectué 💶',
                            'message' => 'Votre achat "' . ($record->listing->title ?? 'Annonce')
                                . '" a été remboursé (' . number_format($refundEuros, 2, ',', ' ') . ' €).',
                            'url' => route('account.transactions.show', $record, absolute: false),
                        ]);
                    }

                    FilamentNotification::make()
                        ->title('Remboursement effectué ✅')
                        ->body('Stripe refund : ' . $refund->id)
                        ->success()->send();
                } catch (\Throwable $e) {
                    report($e);

                    FilamentNotification::make()
                        ->title('Échec du remboursement')
                        ->body($e->getMessage())
                        ->danger()->send();
                }
            });
    }
}
