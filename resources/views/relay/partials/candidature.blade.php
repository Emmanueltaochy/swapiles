{{--
    Candidature « Devenir point relais » : tout ce qu'il faut pour vérifier le
    commerce AUTOMATIQUEMENT (SIRET, adresse, horaires, photos). Envoyée à
    RelayPartnerController@submit.
--}}
@php
    $champ = 'mt-1 w-full rounded-xl border border-gray-200 bg-white px-3.5 py-3 text-[15px] focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20';
    $etiquette = 'block text-sm font-semibold text-gray-800';
    $erreur = 'mt-1 text-xs font-semibold text-red-600';
    $heure = 'w-full min-w-0 rounded-lg border border-gray-200 bg-white px-2 py-2 text-sm focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20';
@endphp

<section id="candidature" class="bg-gray-50 scroll-mt-20">
    <div class="max-w-2xl mx-auto px-4 py-14 sm:py-16">
        <h2 class="text-center text-2xl sm:text-3xl font-extrabold text-gray-900">Votre candidature</h2>
        <p class="mt-3 text-center text-gray-500">5 minutes. Réponse sous 48 h par e-mail.</p>

        @if(session('relay_contact_status'))
            <div class="mt-8 rounded-3xl border border-emerald-200 bg-emerald-50 p-6 text-center" role="status">
                <p class="text-4xl">🎉</p>
                <p class="mt-2 font-extrabold text-emerald-900">{{ session('relay_contact_status') }}</p>
                <p class="mt-1 text-sm text-emerald-800">Un e-mail de confirmation vient de vous être envoyé.</p>
            </div>
        @else
            @if($errors->any())
                <div class="mt-8 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
                    <p class="font-bold">Quelques informations sont à corriger :</p>
                    <ul class="mt-1 list-disc pl-5">
                        @foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('relay.partner.contact') }}" enctype="multipart/form-data"
                  class="mt-8 space-y-6" data-suivi-formulaire data-candidature-relais data-envoi-unique="Envoi de votre candidature…">
                @csrf
                {{-- Honeypot anti-spam --}}
                <input type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">

                {{-- 1. Le commerce --}}
                <div role="group" aria-labelledby="etape-1" class="rounded-3xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm space-y-4">
                    <h3 id="etape-1" class="text-lg font-extrabold text-gray-900">1. Votre commerce</h3>
                    <div>
                        <label for="commerce" class="{{ $etiquette }}">Nom du commerce</label>
                        <input id="commerce" name="commerce" value="{{ old('commerce') }}" required maxlength="160" class="{{ $champ }}" placeholder="Ex : Épicerie Chez Paulette">
                        @error('commerce')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="type_commerce" class="{{ $etiquette }}">Type de commerce</label>
                            <select id="type_commerce" name="type_commerce" required class="{{ $champ }}">
                                <option value="">Choisir…</option>
                                @foreach(\App\Models\CandidatureRelais::TYPES_COMMERCE as $cle => $libelle)
                                    <option value="{{ $cle }}" @selected(old('type_commerce') === $cle)>{{ $libelle }}</option>
                                @endforeach
                            </select>
                            @error('type_commerce')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="siret" class="{{ $etiquette }}">SIRET <span class="font-normal text-gray-400">(14 chiffres)</span></label>
                            <input id="siret" name="siret" value="{{ old('siret') }}" required inputmode="numeric" maxlength="20" class="{{ $champ }}" placeholder="123 456 789 00012">
                            @error('siret')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
                            <p class="mt-1 text-xs text-gray-400">Sur votre Kbis, vos factures ou annuaire-entreprises.data.gouv.fr</p>
                        </div>
                    </div>
                </div>

                {{-- 2. Adresse --}}
                <div role="group" aria-labelledby="etape-2" class="rounded-3xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm space-y-4">
                    <h3 id="etape-2" class="text-lg font-extrabold text-gray-900">2. Où vous trouver</h3>
                    <div>
                        <label for="adresse" class="{{ $etiquette }}">Adresse du commerce</label>
                        <input id="adresse" name="adresse" value="{{ old('adresse') }}" required maxlength="191" autocomplete="street-address" class="{{ $champ }}" placeholder="Ex : 12 rue de la République">
                        @error('adresse')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label for="code_postal" class="{{ $etiquette }}">Code postal</label>
                            <input id="code_postal" name="code_postal" value="{{ old('code_postal') }}" required inputmode="numeric" maxlength="5" autocomplete="postal-code" class="{{ $champ }}" placeholder="97400">
                        </div>
                        <div class="col-span-2">
                            <label for="ville" class="{{ $etiquette }}">Ville</label>
                            <input id="ville" name="ville" value="{{ old('ville') }}" required maxlength="120" autocomplete="address-level2" class="{{ $champ }}" placeholder="Saint-Denis">
                        </div>
                    </div>
                    @error('code_postal')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
                    @error('ville')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
                    <div>
                        <label for="territoire" class="{{ $etiquette }}">Île</label>
                        <select id="territoire" name="territoire" required class="{{ $champ }}">
                            @foreach(\App\Support\TerritoireContext::LABELS as $ile)
                                <option value="{{ $ile }}" @selected(old('territoire', $territoireParDefaut) === $ile)>{{ $ile }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                {{-- 3. Horaires --}}
                <div role="group" aria-labelledby="etape-3" class="rounded-3xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm">
                    <h3 id="etape-3" class="text-lg font-extrabold text-gray-900">3. Vos horaires d’ouverture</h3>
                    <p class="text-sm text-gray-500">Laissez vide les jours de fermeture. Pas de coupure le midi ? Remplissez seulement « matin » (ex. 08:00 → 19:00).</p>
                    @error('horaires')<p class="{{ $erreur }}">{{ $message }}</p>@enderror

                    <div class="mt-4 space-y-3">
                        @foreach(\App\Models\CandidatureRelais::JOURS as $cle => $jour)
                            <div class="rounded-2xl bg-gray-50 p-3" data-jour="{{ $cle }}">
                                <p class="text-sm font-bold text-gray-800">{{ $jour }}</p>
                                <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    <div class="flex items-center gap-1.5">
                                        <input type="time" step="900" name="horaires[{{ $cle }}][m1]" value="{{ old("horaires.$cle.m1") }}" aria-label="{{ $jour }} : ouverture matin" class="{{ $heure }}">
                                        <span class="text-gray-400">→</span>
                                        <input type="time" step="900" name="horaires[{{ $cle }}][m2]" value="{{ old("horaires.$cle.m2") }}" aria-label="{{ $jour }} : fermeture midi" class="{{ $heure }}">
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <input type="time" step="900" name="horaires[{{ $cle }}][a1]" value="{{ old("horaires.$cle.a1") }}" aria-label="{{ $jour }} : réouverture après-midi" class="{{ $heure }}">
                                        <span class="text-gray-400">→</span>
                                        <input type="time" step="900" name="horaires[{{ $cle }}][a2]" value="{{ old("horaires.$cle.a2") }}" aria-label="{{ $jour }} : fermeture soir" class="{{ $heure }}">
                                    </div>
                                </div>
                                @if($cle === 'lundi')
                                    <button type="button" data-copier-lundi class="mt-2 text-xs font-bold text-teal-700 underline-offset-2 hover:underline">
                                        ↓ Mêmes horaires du mardi au samedi
                                    </button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-3 text-xs text-gray-400">Condition : ouvert au moins {{ (int) $conditions['jours_min'] }} jours sur 7{{ $conditions['samedi_obligatoire'] ? ', samedi compris' : '' }}, {{ rtrim(rtrim(number_format((float) $conditions['heures_min'], 1, ',', ''), '0'), ',') }} h par semaine minimum.</p>
                </div>

                {{-- 4. Photos et place --}}
                <div role="group" aria-labelledby="etape-4" class="rounded-3xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm space-y-4">
                    <h3 id="etape-4" class="text-lg font-extrabold text-gray-900">4. Votre commerce en photos</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        @foreach(['photo_devanture' => ['Votre devanture', 'Vue de la rue, enseigne visible'], 'photo_stockage' => ['Le coin des colis', 'Étagère ou espace derrière le comptoir']] as $nom => [$titre, $aide])
                            <label class="block cursor-pointer rounded-2xl border-2 border-dashed border-gray-200 p-4 text-center hover:border-teal-400 transition">
                                <img data-apercu="{{ $nom }}" alt="" class="mx-auto mb-2 hidden h-28 w-full rounded-xl object-cover">
                                <span class="block text-3xl" data-icone="{{ $nom }}">📷</span>
                                <span class="mt-1 block text-sm font-bold text-gray-800">{{ $titre }}</span>
                                <span class="block text-xs text-gray-400">{{ $aide }}</span>
                                <input type="file" name="{{ $nom }}" accept="image/*" required class="sr-only" data-photo-relais="{{ $nom }}">
                            </label>
                        @endforeach
                    </div>
                    @error('photo_devanture')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
                    @error('photo_stockage')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
                    <div>
                        <label for="capacite_colis" class="{{ $etiquette }}">Combien de colis pouvez-vous ranger en même temps ?</label>
                        <input id="capacite_colis" name="capacite_colis" type="number" min="1" max="500" value="{{ old('capacite_colis', 10) }}" required inputmode="numeric" class="{{ $champ }} sm:w-40">
                        @error('capacite_colis')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
                    </div>
                </div>

                {{-- 5. Contact --}}
                <div role="group" aria-labelledby="etape-5" class="rounded-3xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm space-y-4">
                    <h3 id="etape-5" class="text-lg font-extrabold text-gray-900">5. Pour vous répondre</h3>
                    <div>
                        <label for="contact" class="{{ $etiquette }}">Votre nom</label>
                        <input id="contact" name="contact" value="{{ old('contact', auth()->user()?->name) }}" required maxlength="120" autocomplete="name" class="{{ $champ }}">
                        @error('contact')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="telephone" class="{{ $etiquette }}">Téléphone</label>
                            <input id="telephone" name="telephone" value="{{ old('telephone') }}" required maxlength="40" inputmode="tel" autocomplete="tel" class="{{ $champ }}">
                            @error('telephone')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="email" class="{{ $etiquette }}">E-mail</label>
                            <input id="email" name="email" type="email" value="{{ old('email', auth()->user()?->email) }}" required maxlength="191" autocomplete="email" class="{{ $champ }}">
                            @error('email')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div>
                        <label for="message" class="{{ $etiquette }}">Un mot pour nous <span class="font-normal text-gray-400">(facultatif)</span></label>
                        <textarea id="message" name="message" rows="2" maxlength="2000" class="{{ $champ }}">{{ old('message') }}</textarea>
                    </div>
                    <label class="flex items-start gap-3 rounded-2xl bg-teal-50 p-4 text-sm text-gray-800">
                        <input type="checkbox" name="charte" value="1" required @checked(old('charte')) class="mt-0.5 h-5 w-5 shrink-0 rounded border-gray-300 text-teal-600 focus:ring-teal-500">
                        <span>J’ai lu et j’accepte la <a href="{{ route('relay.charte') }}" target="_blank" class="font-bold text-teal-700 underline">charte des points relais</a>.</span>
                    </label>
                    @error('charte')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
                </div>

                <button type="submit" class="w-full rounded-2xl bg-teal-700 px-6 py-4 text-base font-extrabold text-white shadow-lg hover:bg-teal-800 transition">
                    Envoyer ma candidature
                </button>
                <p class="text-center text-xs text-gray-400">Gratuit et sans engagement. Vos informations servent uniquement à étudier votre candidature.</p>
            </form>
        @endif
    </div>
</section>

<script>
(function () {
    var form = document.querySelector('[data-candidature-relais]');
    if (!form) return;

    // « Mêmes horaires du mardi au samedi » : copie le lundi.
    var bouton = form.querySelector('[data-copier-lundi]');
    if (bouton) bouton.addEventListener('click', function () {
        ['m1', 'm2', 'a1', 'a2'].forEach(function (c) {
            var valeur = form.querySelector('[name="horaires[lundi][' + c + ']"]').value;
            ['mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'].forEach(function (j) {
                form.querySelector('[name="horaires[' + j + '][' + c + ']"]').value = valeur;
            });
        });
    });

    // Photos : aperçu, et réduction à 1600 px dans le téléphone avant l'envoi
    // (envoi plus rapide et plus fiable en 4G).
    form.querySelectorAll('[data-photo-relais]').forEach(function (input) {
        input.addEventListener('change', function () {
            var fichier = input.files && input.files[0];
            if (!fichier) return;
            var nom = input.dataset.photoRelais;
            var apercu = form.querySelector('[data-apercu="' + nom + '"]');
            var icone = form.querySelector('[data-icone="' + nom + '"]');
            var url = URL.createObjectURL(fichier);
            apercu.src = url; apercu.classList.remove('hidden'); if (icone) icone.classList.add('hidden');

            var img = new Image();
            img.onload = function () {
                var max = 1600, l = img.naturalWidth, h = img.naturalHeight;
                if (Math.max(l, h) <= max || typeof DataTransfer === 'undefined') return;
                var r = max / Math.max(l, h);
                var c = document.createElement('canvas');
                c.width = Math.round(l * r); c.height = Math.round(h * r);
                c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
                c.toBlob(function (blob) {
                    if (!blob) return;
                    try {
                        var dt = new DataTransfer();
                        dt.items.add(new File([blob], nom + '.jpg', { type: 'image/jpeg' }));
                        input.files = dt.files;
                    } catch (e) { /* on garde la photo d'origine */ }
                }, 'image/jpeg', 0.85);
            };
            img.src = url;
        });
    });
})();
</script>
