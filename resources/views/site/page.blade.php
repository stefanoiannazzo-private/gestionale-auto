@extends('site.layout')

@section('content')
    <div class="mx-auto max-w-4xl px-4 py-10 sm:px-6">
        <h1 class="text-3xl font-extrabold">{{ $heading }}</h1>

        @if ($page === 'chi-siamo')
            @if ($site['about'])
                <div class="mt-6 whitespace-pre-line text-lg leading-relaxed text-neutral-800">{{ $site['about'] }}</div>
            @else
                <p class="mt-6 text-neutral-600">La presentazione di {{ $site['name'] }} sarà disponibile a breve.</p>
            @endif
            <a href="{{ route('site.vehicles.index') }}" class="mt-8 inline-block rounded-lg bg-brand-700 px-5 py-3 font-bold text-white hover:bg-brand-800">Guarda i veicoli disponibili</a>
        @elseif ($page === 'contatti')
            <div class="mt-6 grid gap-8 md:grid-cols-[1fr_1.4fr]">
                <dl class="space-y-4">
                    @if ($site['address'])
                        <div><dt class="font-bold">Indirizzo</dt><dd>{{ $site['address'] }} · <a class="text-brand-700 underline" href="{{ $site['maps_href'] }}" target="_blank" rel="noopener">Apri nella mappa</a></dd></div>
                    @endif
                    @if ($site['opening_hours'])
                        <div><dt class="font-bold">Orari</dt><dd class="whitespace-pre-line">{{ $site['opening_hours'] }}</dd></div>
                    @endif
                    @if ($site['phone'])
                        <div><dt class="font-bold">Telefono</dt><dd><a class="text-brand-700 hover:underline" href="{{ $site['phone_href'] }}">{{ $site['phone'] }}</a></dd></div>
                    @endif
                    @if ($site['whatsapp_href'])
                        <div><dt class="font-bold">WhatsApp</dt><dd><a class="text-brand-700 hover:underline" href="{{ $site['whatsapp_href'] }}" target="_blank" rel="noopener">Scrivici su WhatsApp</a></dd></div>
                    @endif
                    @if ($site['email'])
                        <div><dt class="font-bold">Email</dt><dd><a class="text-brand-700 hover:underline" href="mailto:{{ $site['email'] }}">{{ $site['email'] }}</a></dd></div>
                    @endif
                </dl>
                <section id="richiesta" class="rounded-xl border border-neutral-200 bg-neutral-50 p-5 sm:p-6" aria-labelledby="req">
                    <h2 id="req" class="text-lg font-extrabold">Scrivici</h2>
                    <div class="mt-4">@include('site.partials.inquiry-form')</div>
                </section>
            </div>
        @else
            @php $text = $page === 'privacy' ? $site['privacy_text'] : $site['cookie_text']; @endphp
            @if ($text)
                <div class="mt-6 whitespace-pre-line leading-relaxed text-neutral-800">{{ $text }}</div>
            @else
                <p class="mt-6 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-amber-950">
                    Il testo di questa pagina deve essere fornito e validato dal titolare del sito. Per informazioni sul trattamento dei dati puoi contattarci
                    @if ($site['email'])
                        all'indirizzo <a class="underline" href="mailto:{{ $site['email'] }}">{{ $site['email'] }}</a>
                    @endif
                </p>
            @endif
            @if ($page === 'cookie')
                <p class="mt-6 text-sm text-neutral-600">Questo sito usa solo i cookie tecnici necessari al funzionamento (sessione e protezione dei moduli). Non sono installati strumenti di statistica o profilazione.</p>
            @endif
        @endif
    </div>
@endsection
