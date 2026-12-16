@php
    $err = $errors->getBag('appointment');
    $field = 'mt-1 block w-full rounded-lg border px-3 py-2.5 text-[15px] focus:border-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-100';
    $oldSlot = old('slot');
    $oldDay = $oldSlot ? substr($oldSlot, 0, 10) : null;
    $firstDay = collect($slots)->firstWhere('date', $oldDay)['date'] ?? ($slots[0]['date'] ?? null);
@endphp
@if (session('appointment_sent'))
    <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-900" role="status">
        <p class="font-semibold">Richiesta di appuntamento inviata{{ session('appointment_sent') !== 'ok' ? ' per '.session('appointment_sent') : '' }}.</p>
        <p class="mt-1">L'orario è riservato per te. Ti scriveremo un'email appena confermiamo l'appuntamento.</p>
    </div>
@elseif (count($slots) === 0)
    <div class="rounded-lg border border-neutral-200 bg-white px-4 py-3 text-sm text-neutral-700">
        Al momento non ci sono orari liberi da prenotare online.
        @if ($site['phone'])
            Chiamaci al <a href="{{ $site['phone_href'] }}" class="font-semibold text-brand-700 underline">{{ $site['phone'] }}</a> o scrivici con il modulo «Richiedi informazioni».
        @else
            Scrivici con il modulo «Richiedi informazioni» e ti proporremo un orario.
        @endif
    </div>
@else
    <form method="POST" action="{{ route('site.appointments.store') }}" class="space-y-6" data-once data-booking novalidate>
        @csrf
        <input type="hidden" name="submission_key" value="{{ $appointmentKey }}">
        <input type="hidden" name="started_at" value="{{ $startedAt }}">
        @if (! empty($vehicleId))
            <input type="hidden" name="vehicle_id" value="{{ $vehicleId }}">
        @endif
        <div class="hidden" aria-hidden="true">
            <label>Sito web <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
        </div>
        @if ($err->any())
            <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900" role="alert">
                {{ $err->first('slot') ?: 'Controlla i campi evidenziati.' }}
            </div>
        @endif

        <fieldset class="min-w-0">
            <legend class="flex items-center gap-2 text-sm font-semibold"><span class="grid h-6 w-6 place-items-center rounded-full bg-brand-700 text-xs text-white">1</span> Scegli il giorno</legend>
            <div class="mt-3 hidden gap-2 overflow-x-auto pb-2" data-booking-days role="tablist" aria-label="Giorni disponibili">
                @foreach ($slots as $day)
                    <button type="button" role="tab" data-day="{{ $day['date'] }}" aria-selected="{{ $day['date'] === $firstDay ? 'true' : 'false' }}"
                        class="shrink-0 rounded-lg border border-neutral-300 bg-white px-3 py-2 text-center text-sm hover:border-brand-700 aria-selected:border-brand-700 aria-selected:bg-brand-700 aria-selected:text-white">
                        <span class="block font-semibold">{{ $day['short'] }}</span>
                        <span class="block text-xs opacity-80">{{ count($day['times']) }} {{ count($day['times']) === 1 ? 'orario' : 'orari' }}</span>
                    </button>
                @endforeach
            </div>
        </fieldset>

        <fieldset class="min-w-0">
            <legend class="flex items-center gap-2 text-sm font-semibold"><span class="grid h-6 w-6 place-items-center rounded-full bg-brand-700 text-xs text-white">2</span> Scegli l'orario</legend>
            <div class="mt-3 space-y-4">
                @foreach ($slots as $day)
                    <div data-day-times="{{ $day['date'] }}" data-initial="{{ $day['date'] === $firstDay ? 'true' : 'false' }}">
                        <p class="mb-2 text-sm text-neutral-600" data-day-title>{{ $day['label'] }}</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($day['times'] as $t)
                                @php $value = $day['date'].' '.$t; @endphp
                                <label class="cursor-pointer">
                                    <input type="radio" name="slot" value="{{ $value }}" data-label="{{ $day['label'] }} alle {{ $t }}" class="peer sr-only" @checked($oldSlot === $value)>
                                    <span class="block rounded-lg border border-neutral-300 bg-white px-3.5 py-2 text-sm font-semibold peer-checked:border-brand-700 peer-checked:bg-brand-700 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-brand-100 hover:border-brand-700">{{ $t }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </fieldset>

        <fieldset class="min-w-0 space-y-4">
            <legend class="flex items-center gap-2 text-sm font-semibold"><span class="grid h-6 w-6 place-items-center rounded-full bg-brand-700 text-xs text-white">3</span> I tuoi dati</legend>
            <div>
                <label for="app-name" class="block text-sm font-semibold">Nome e cognome</label>
                <input id="app-name" name="name" value="{{ old('name') }}" autocomplete="name" required @class([$field, 'border-red-500' => $err->has('name'), 'border-neutral-300' => ! $err->has('name')])>
                @if ($err->has('name'))<p class="mt-1 text-sm text-red-700">{{ $err->first('name') }}</p>@endif
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="app-email" class="block text-sm font-semibold">Email</label>
                    <input id="app-email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required @class([$field, 'border-red-500' => $err->has('email'), 'border-neutral-300' => ! $err->has('email')])>
                    @if ($err->has('email'))<p class="mt-1 text-sm text-red-700">{{ $err->first('email') }}</p>@endif
                </div>
                <div>
                    <label for="app-phone" class="block text-sm font-semibold">Telefono <span class="font-normal text-neutral-500">(facoltativo)</span></label>
                    <input id="app-phone" type="tel" name="phone" value="{{ old('phone') }}" autocomplete="tel" @class([$field, 'border-red-500' => $err->has('phone'), 'border-neutral-300' => ! $err->has('phone')])>
                    @if ($err->has('phone'))<p class="mt-1 text-sm text-red-700">{{ $err->first('phone') }}</p>@endif
                </div>
            </div>
            <div>
                <label for="app-notes" class="block text-sm font-semibold">Note <span class="font-normal text-neutral-500">(facoltative)</span></label>
                <textarea id="app-notes" name="notes" rows="2" class="{{ $field }} border-neutral-300" placeholder="Es. vorrei fare un giro di prova">{{ old('notes') }}</textarea>
            </div>
            <div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="privacy" value="1" class="mt-1 h-4 w-4 accent-brand-700" @checked(old('privacy'))>
                    <span>Ho letto l'<a href="{{ route('site.page.privacy') }}" class="font-medium text-brand-700 underline" target="_blank">informativa privacy</a> e chiedo di fissare questo appuntamento.</span>
                </label>
                @if ($err->has('privacy'))<p class="mt-1 text-sm text-red-700">{{ $err->first('privacy') }}</p>@endif
            </div>
        </fieldset>

        <div class="rounded-lg bg-white px-4 py-3 text-sm ring-1 ring-neutral-200">
            <p data-booking-summary class="font-semibold">{{ $oldSlot ? 'Hai scelto: '.(collect($slots)->firstWhere('date', $oldDay)['label'] ?? '').' alle '.substr($oldSlot, 11) : 'Scegli giorno e orario qui sopra.' }}</p>
            <p class="mt-1 text-neutral-600">L'appuntamento è confermato quando ricevi la nostra email.</p>
        </div>
        <button type="submit" class="w-full rounded-lg bg-brand-700 px-5 py-3 font-bold text-white hover:bg-brand-800 sm:w-auto">Conferma richiesta</button>
    </form>
@endif
