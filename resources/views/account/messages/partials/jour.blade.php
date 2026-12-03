{{-- Séparateur de jour dans le fil (« Aujourd’hui », « Hier », « mardi 3 juin »). --}}
<p data-jour="{{ $date->toDateString() }}" class="my-3 text-center text-xs font-semibold text-gray-400">{{ $date->isToday() ? 'Aujourd’hui' : ($date->isYesterday() ? 'Hier' : ucfirst($date->locale('fr')->translatedFormat($date->isCurrentYear() ? 'l j F' : 'j F Y'))) }}</p>
