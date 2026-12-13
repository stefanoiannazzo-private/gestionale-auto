<form method="POST" action="{{ route('site.inquiries.store') }}" class="space-y-4" data-once novalidate>
    @csrf
    <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
    <input type="hidden" name="started_at" value="{{ $startedAt }}">
    @if (! empty($vehicleId))
        <input type="hidden" name="vehicle_id" value="{{ $vehicleId }}">
    @endif
    <div class="hidden" aria-hidden="true">
        <label>Sito web <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
    </div>
    @if (session('inquiry_sent'))
        <div class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-900" role="status">
            Grazie, abbiamo ricevuto la tua richiesta. Ti ricontatteremo al più presto.
        </div>
    @endif
    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900" role="alert">
            Controlla i campi evidenziati.
        </div>
    @endif
    @php
        $field = 'mt-1 block w-full rounded-lg border px-3 py-2.5 text-[15px] focus:border-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-100';
    @endphp
    <div>
        <label for="inq-name" class="block text-sm font-semibold">Nome e cognome</label>
        <input id="inq-name" name="name" value="{{ old('name') }}" autocomplete="name" required @class([$field, 'border-red-500' => $errors->has('name'), 'border-neutral-300' => ! $errors->has('name')]) @error('name') aria-invalid="true" aria-describedby="inq-name-err" @enderror>
        @error('name')<p id="inq-name-err" class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label for="inq-email" class="block text-sm font-semibold">Email</label>
            <input id="inq-email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" @class([$field, 'border-red-500' => $errors->has('email'), 'border-neutral-300' => ! $errors->has('email')]) @error('email') aria-invalid="true" aria-describedby="inq-email-err" @enderror>
            @error('email')<p id="inq-email-err" class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="inq-phone" class="block text-sm font-semibold">Telefono</label>
            <input id="inq-phone" type="tel" name="phone" value="{{ old('phone') }}" autocomplete="tel" @class([$field, 'border-red-500' => $errors->has('phone'), 'border-neutral-300' => ! $errors->has('phone')]) @error('phone') aria-invalid="true" aria-describedby="inq-phone-err" @enderror>
            @error('phone')<p id="inq-phone-err" class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
    </div>
    <p class="-mt-2 text-xs text-neutral-500">Basta uno dei due recapiti.</p>
    <div>
        <label for="inq-message" class="block text-sm font-semibold">Messaggio</label>
        <textarea id="inq-message" name="message" rows="4" required @class([$field, 'border-red-500' => $errors->has('message'), 'border-neutral-300' => ! $errors->has('message')]) @error('message') aria-invalid="true" aria-describedby="inq-message-err" @enderror>{{ old('message', $defaultMessage ?? '') }}</textarea>
        @error('message')<p id="inq-message-err" class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" name="privacy" value="1" class="mt-1 h-4 w-4 accent-brand-700" @checked(old('privacy')) @error('privacy') aria-invalid="true" aria-describedby="inq-privacy-err" @enderror>
            <span>Ho letto l'<a href="{{ route('site.page.privacy') }}" class="font-medium text-brand-700 underline" target="_blank">informativa privacy</a> e chiedo di essere ricontattato per questa richiesta.</span>
        </label>
        @error('privacy')<p id="inq-privacy-err" class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
    </div>
    <button type="submit" class="w-full rounded-lg bg-brand-700 px-5 py-3 font-bold text-white hover:bg-brand-800 sm:w-auto">Invia richiesta</button>
</form>
