<?php

namespace App\Filament\Resources\CandidaturesRelais;

use App\Filament\Resources\CandidaturesRelais\Pages\ListCandidaturesRelais;
use App\Models\CandidatureRelais;
use App\Models\RelayPoint;
use App\Models\User;
use App\Support\DomTomGeo;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Commerçants qui veulent DEVENIR point relais (formulaire « Devenir point relais »). */
class CandidatureRelaisResource extends Resource
{
    use \App\Filament\Concerns\TitresEnFrancais;

    protected static ?string $model = CandidatureRelais::class;

    protected static ?string $slug = 'candidatures-relais';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationLabel = 'Commerces candidats';

    protected static ?string $modelLabel = 'commerce candidat';

    protected static ?string $pluralModelLabel = 'commerces candidats';

    protected static string | \UnitEnum | null $navigationGroup = 'Points relais';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            // Un clic sur la ligne ouvre le dossier (ou « Suivi » pour les anciennes demandes sans SIRET).
            ->recordAction(fn (CandidatureRelais $r) => filled($r->siret) ? 'dossier' : 'suivi')
            ->columns([
                TextColumn::make('created_at')->label('Reçue le')->date('d/m/Y')->sortable(),
                TextColumn::make('commerce')->label('Commerce')->weight('bold')->searchable()
                    ->description(fn (CandidatureRelais $r) => collect([$r->ville, $r->territoire])->filter()->implode(' · ')),
                TextColumn::make('verdict')->label('Vérifications')->badge()->placeholder('—')
                    ->formatStateUsing(fn (?string $state) => \App\Support\VerificationRelais::VERDICTS[$state] ?? $state)
                    ->color(fn (?string $state) => match ($state) { 'conforme' => 'success', 'a_regarder' => 'warning', 'non_conforme' => 'danger', default => 'gray' }),
                TextColumn::make('statut')->label('Suivi')->badge()
                    ->formatStateUsing(fn (?string $state) => CandidatureRelais::STATUTS[$state] ?? $state)
                    ->color(fn (?string $state) => match ($state) {
                        'nouvelle', 'a_valider' => 'warning', 'contactee', 'infos_attendues', 'validee' => 'info', 'point_relais_cree' => 'success', 'refusee' => 'danger', default => 'gray',
                    }),
                TextColumn::make('contact')->label('Contact')->searchable()->placeholder('—')
                    ->description(fn (CandidatureRelais $r) => $r->user_id ? 'A un compte Swap’Îles' : 'Pas encore de compte'),
                TextColumn::make('telephone')->label('Téléphone')->placeholder('—')
                    ->url(fn (CandidatureRelais $r) => $r->telephone ? 'tel:' . preg_replace('/[^0-9+]/', '', $r->telephone) : null),
                TextColumn::make('email')->label('E-mail')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('horaires')->label('Horaires')->placeholder('à demander')->limit(40)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('message')->label('Message')->placeholder('—')->limit(60)->wrap()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('notes')->label('Notes')->placeholder('—')->limit(60)->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('statut')->label('Suivi')->options(CandidatureRelais::STATUTS),
                SelectFilter::make('verdict')->label('Vérifications')->options(\App\Support\VerificationRelais::VERDICTS),
                SelectFilter::make('territoire')->label('Île')->options(array_combine(DomTomGeo::territoires(), DomTomGeo::territoires())),
            ])
            ->recordActions([
                Action::make('dossier')
                    ->label('Dossier')
                    ->icon('heroicon-o-document-magnifying-glass')
                    ->color('primary')
                    ->visible(fn (CandidatureRelais $r) => filled($r->siret))
                    ->modalHeading(fn (CandidatureRelais $r) => 'Candidature : ' . $r->commerce)
                    ->modalWidth('3xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fermer')
                    ->modalContent(fn (CandidatureRelais $r) => view('filament.candidatures-relais.dossier', ['c' => $r]))
                    ->extraModalFooterActions(fn (CandidatureRelais $r) => [
                        static::actionValider('dossierValider')->cancelParentActions(),
                        static::actionPreciser('dossierPreciser')->cancelParentActions(),
                        static::actionRefuser('dossierRefuser')->cancelParentActions(),
                    ]),
                static::actionValider('valider'),
                ActionGroup::make([
                    static::actionPreciser('preciser'),
                    static::actionRefuser('refuser'),
                    Action::make('reverifier')
                        ->label('Revérifier')
                        ->icon('heroicon-o-arrow-path-rounded-square')
                        ->color('gray')
                        ->visible(fn (CandidatureRelais $r) => filled($r->siret) && in_array($r->statut, ['a_valider', 'infos_attendues'], true))
                        ->action(function (CandidatureRelais $r) {
                            \App\Support\VerificationRelais::verifier($r);
                            Notification::make()->title('Vérifications relancées')->body(\App\Support\VerificationRelais::VERDICTS[$r->verdict] ?? '')->success()->send();
                        }),
                    Action::make('creerRelais')
                        ->label('Créer le point relais')
                        ->icon('heroicon-o-map-pin')
                        ->color('success')
                        ->visible(fn (CandidatureRelais $r) => ! $r->relay_point_id && blank($r->siret))
                        ->modalDescription('Ancienne demande (sans dossier complet). Le point relais apparaît sur la carte dès qu’il est actif. À sa première connexion, le commerçant accepte la charte.')
                        ->fillForm(fn (CandidatureRelais $r) => [
                            'name' => $r->commerce,
                            'compte_email' => $r->user?->email ?? $r->email,
                            'territoire' => $r->territoire ?: 'La Réunion',
                            'city' => $r->ville,
                            'contact_name' => $r->contact,
                            'contact_phone' => $r->telephone,
                            'opening_hours' => $r->horaires,
                            'is_active' => true,
                        ])
                        ->schema([
                            TextInput::make('name')->label('Nom du point relais')->required()->maxLength(191),
                            TextInput::make('compte_email')->label('E-mail du compte Swap’Îles du commerçant')->email()
                                ->rule(fn () => function (string $attribut, $valeur, \Closure $echec) {
                                    if (filled($valeur) && ! User::whereRaw('LOWER(email) = ?', [mb_strtolower(trim($valeur))])->exists()) {
                                        $echec('Aucun compte Swap’Îles avec cet e-mail : le commerçant doit d’abord créer son compte.');
                                    }
                                })
                                ->helperText('Le compte qui valide les dépôts et retraits. Laissez vide si le commerçant n’a pas encore de compte.'),
                            Select::make('territoire')->label('Île')->options(array_combine(DomTomGeo::territoires(), DomTomGeo::territoires()))->required()->native(false),
                            TextInput::make('address')->label('Adresse')->required()->maxLength(191),
                            TextInput::make('postal_code')->label('Code postal')->required()->maxLength(10),
                            TextInput::make('city')->label('Ville')->required()->maxLength(120),
                            TextInput::make('contact_name')->label('Contact')->maxLength(120),
                            TextInput::make('contact_phone')->label('Téléphone')->maxLength(40),
                            TextInput::make('opening_hours')->label('Horaires d’ouverture')->maxLength(191),
                            Toggle::make('is_active')->label('Actif (visible sur la carte)'),
                        ])
                        ->action(function (CandidatureRelais $r, array $data) {
                            $email = mb_strtolower(trim((string) ($data['compte_email'] ?? '')));
                            unset($data['compte_email']);
                            $data['manager_user_id'] = $email !== '' ? User::whereRaw('LOWER(email) = ?', [$email])->value('id') : null;
                            $relais = RelayPoint::create($data);
                            $r->update(['statut' => 'point_relais_cree', 'relay_point_id' => $relais->id,
                                'notes' => trim(($r->notes ? $r->notes . "\n" : '') . now()->format('d/m/Y') . ' : point relais créé')]);
                            Notification::make()->title('Point relais créé 🏪')->body($relais->name . ' — ' . $relais->city)->success()->send();
                        }),
                    Action::make('suivi')
                        ->label('Suivi')
                        ->icon('heroicon-o-arrow-path')
                        ->color('gray')
                        ->schema([
                            Select::make('statut')->label('Où en est cette candidature ?')->options(CandidatureRelais::STATUTS)->required(),
                            Textarea::make('notes')->label('Notes')->rows(3),
                        ])
                        ->fillForm(fn (CandidatureRelais $r) => ['statut' => $r->statut, 'notes' => $r->notes])
                        ->action(fn (CandidatureRelais $r, array $data) => $r->update($data)),
                    Action::make('ecrire')
                        ->label('Écrire')
                        ->icon('heroicon-o-envelope')
                        ->color('gray')
                        ->visible(fn (CandidatureRelais $r) => filled($r->email))
                        ->url(fn (CandidatureRelais $r) => 'mailto:' . $r->email . '?subject=' . rawurlencode('Re: Point relais partenaire — ' . $r->commerce . ($r->ville ? ' (' . $r->ville . ')' : ''))),
                    DeleteAction::make(),
                ])->label('Plus')->tooltip('Plus d’actions'),
            ]);
    }

    /** Valider : point relais créé (caché), compte et lien d'accès envoyés au commerçant. */
    protected static function actionValider(string $nom): Action
    {
        return Action::make($nom)
            ->label('Valider')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->visible(fn (CandidatureRelais $r) => filled($r->siret) && in_array($r->statut, ['a_valider', 'infos_attendues'], true))
            ->requiresConfirmation()
            ->modalHeading(fn (CandidatureRelais $r) => 'Valider ' . $r->commerce . ' ?')
            ->modalDescription(fn (CandidatureRelais $r) => ($r->verdict === 'non_conforme' ? '⚠️ Attention : une vérification n’est pas conforme. ' : '')
                . 'Le commerçant reçoit un e-mail avec l’accès à son espace relais. Son commerce apparaîtra sur la carte dès qu’il aura accepté la charte, sans autre action de ta part.')
            ->modalSubmitActionLabel('Oui, valider')
            ->action(function (CandidatureRelais $r) {
                $point = \App\Support\ValidationRelais::valider($r);
                Notification::make()->title('Point relais validé 🎉')->body($point->name . ' : e-mail de bienvenue envoyé.')->success()->send();
            });
    }

    /** Demander une précision : e-mail au commerçant, il répond directement. */
    protected static function actionPreciser(string $nom): Action
    {
        return Action::make($nom)
            ->label('Demander une précision')
            ->icon('heroicon-o-chat-bubble-left-ellipsis')
            ->color('warning')
            ->visible(fn (CandidatureRelais $r) => filled($r->siret) && in_array($r->statut, ['a_valider', 'infos_attendues'], true))
            ->fillForm(fn (CandidatureRelais $r) => ['message' => static::pointsARegarder($r, [null, false])])
            ->schema([
                Textarea::make('message')->label('Ce qu’il nous manque')->rows(5)->required()
                    ->helperText('Prérempli avec les points à regarder : corrige ou complète avant d’envoyer.'),
            ])
            ->modalSubmitActionLabel('Envoyer la demande')
            ->action(function (CandidatureRelais $r, array $data) {
                \App\Support\ValidationRelais::preciser($r, $data['message']);
                Notification::make()->title('Demande envoyée au commerçant')->success()->send();
            });
    }

    /** Refuser : e-mail poli avec le motif (prérempli avec ce qui n'est pas conforme). */
    protected static function actionRefuser(string $nom): Action
    {
        return Action::make($nom)
            ->label('Refuser')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (CandidatureRelais $r) => filled($r->siret) && in_array($r->statut, ['a_valider', 'infos_attendues'], true))
            ->fillForm(fn (CandidatureRelais $r) => ['motif' => static::pointsARegarder($r, [false])])
            ->schema([
                Textarea::make('motif')->label('Motif (envoyé au commerçant)')->rows(4)->required(),
            ])
            ->modalSubmitActionLabel('Refuser et prévenir')
            ->action(function (CandidatureRelais $r, array $data) {
                \App\Support\ValidationRelais::refuser($r, $data['motif']);
                Notification::make()->title('Candidature refusée, commerçant prévenu')->success()->send();
            });
    }

    /** Les vérifications ❌ (et ⚠️) mises en phrases, pour préremplir les e-mails. */
    protected static function pointsARegarder(CandidatureRelais $r, array $etats): string
    {
        return collect($r->verifications ?? [])
            ->filter(fn ($v) => in_array($v['ok'], $etats, true))
            ->map(fn ($v) => '• ' . $v['titre'] . ' : ' . $v['detail'])
            ->implode("\n");
    }

    public static function getNavigationBadge(): ?string
    {
        $n = CandidatureRelais::whereIn('statut', ['nouvelle', 'a_valider'])->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListCandidaturesRelais::route('/')];
    }
}
