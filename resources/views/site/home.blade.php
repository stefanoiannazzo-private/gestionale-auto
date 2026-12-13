@extends('site.layout')

@section('content')
    <section class="bg-ink text-white">
        <div class="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:px-6 md:py-16 lg:grid-cols-[1.1fr_1fr] lg:items-center">
            <div>
                <p class="text-sm font-semibold uppercase tracking-[0.18em] text-brand-100">Auto e moto usate</p>
                <h1 class="mt-3 text-3xl font-extrabold leading-tight sm:text-4xl lg:text-5xl">{{ $site['tagline'] ?: $site['name'] }}</h1>
                @if ($site['tagline'])
                    <p class="mt-3 text-lg text-neutral-300">{{ $site['name'] }}</p>
                @endif
                <div class="mt-6 flex flex-wrap gap-3 text-sm">
                    <a href="{{ route('site.vehicles.index') }}" class="rounded-lg bg-brand-700 px-5 py-3 font-bold hover:bg-brand-600">Guarda tutti i veicoli</a>
                    @if ($site['phone'])
                        <a href="{{ $site['phone_href'] }}" class="rounded-lg border border-white/30 px-5 py-3 font-semibold hover:bg-white/10">Chiama {{ $site['phone'] }}</a>
                    @endif
                </div>
            </div>
            <form action="{{ route('site.vehicles.index') }}" method="GET" class="rounded-2xl bg-white p-5 text-ink shadow-xl sm:p-6" aria-labelledby="quick-search">
                <h2 id="quick-search" class="text-lg font-bold">Cerca il tuo veicolo</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="q-tipo" class="block text-sm font-semibold">Tipo</label>
                        <select id="q-tipo" name="tipo" class="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2.5">
                            <option value="">Auto e moto</option>
                            <option value="auto">Auto ({{ $facets['types']['auto'] }})</option>
                            <option value="moto">Moto ({{ $facets['types']['moto'] }})</option>
                        </select>
                    </div>
                    <div>
                        <label for="q-marca" class="block text-sm font-semibold">Marca</label>
                        <select id="q-marca" name="marca" class="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2.5">
                            <option value="">Tutte</option>
                            @foreach ($facets['makes'] as $m)
                                <option value="{{ $m['name'] }}">{{ $m['name'] }} ({{ $m['count'] }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="q-prezzo" class="block text-sm font-semibold">Prezzo fino a</label>
                        <select id="q-prezzo" name="prezzo_a" class="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2.5">
                            <option value="">Qualsiasi</option>
                            @foreach ([5000, 10000, 15000, 20000, 30000, 50000] as $p)
                                <option value="{{ $p }}">€ {{ number_format($p, 0, ',', '.') }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="q-km" class="block text-sm font-semibold">Chilometri fino a</label>
                        <select id="q-km" name="km_max" class="mt-1 w-full rounded-lg border border-neutral-300 px-3 py-2.5">
                            <option value="">Qualsiasi</option>
                            @foreach ([20000, 50000, 100000, 150000] as $k)
                                <option value="{{ $k }}">{{ number_format($k, 0, ',', '.') }} km</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <button type="submit" class="mt-4 w-full rounded-lg bg-brand-700 px-5 py-3 font-bold text-white hover:bg-brand-800">Cerca</button>
            </form>
        </div>
    </section>

    <section class="mx-auto max-w-7xl px-4 py-12 sm:px-6" aria-labelledby="latest">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 id="latest" class="text-2xl font-extrabold">Ultimi arrivi</h2>
            <a href="{{ route('site.vehicles.index') }}" class="font-semibold text-brand-700 hover:underline">Vedi tutto il catalogo →</a>
        </div>
        @if (count($latest) === 0)
            <p class="mt-6 rounded-xl border border-dashed border-neutral-300 p-8 text-center text-neutral-600">Al momento non ci sono veicoli pubblicati. Contattaci per sapere cosa sta per arrivare.</p>
        @else
            <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($latest as $card)
                    @include('site.partials.card', ['card' => $card])
                @endforeach
            </div>
        @endif
    </section>

    <section class="border-y border-neutral-200 bg-neutral-50">
        <div class="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:px-6 md:grid-cols-2">
            <div>
                <h2 class="text-2xl font-extrabold">{{ $site['name'] }}</h2>
                @if ($site['about'])
                    <p class="mt-3 line-clamp-5 whitespace-pre-line text-neutral-700">{{ $site['about'] }}</p>
                    <a href="{{ route('site.page.chi-siamo') }}" class="mt-3 inline-block font-semibold text-brand-700 hover:underline">Chi siamo →</a>
                @endif
            </div>
            <div class="rounded-xl border border-neutral-200 bg-white p-6">
                <h3 class="font-bold">Dove siamo e come contattarci</h3>
                <dl class="mt-3 space-y-2 text-sm">
                    @if ($site['address'])<div><dt class="font-semibold">Indirizzo</dt><dd>{{ $site['address'] }}</dd></div>@endif
                    @if ($site['opening_hours'])<div><dt class="font-semibold">Orari</dt><dd class="whitespace-pre-line">{{ $site['opening_hours'] }}</dd></div>@endif
                    @if ($site['phone'])<div><dt class="font-semibold">Telefono</dt><dd><a class="text-brand-700 hover:underline" href="{{ $site['phone_href'] }}">{{ $site['phone'] }}</a></dd></div>@endif
                    @if ($site['email'])<div><dt class="font-semibold">Email</dt><dd><a class="text-brand-700 hover:underline" href="mailto:{{ $site['email'] }}">{{ $site['email'] }}</a></dd></div>@endif
                </dl>
                <a href="{{ route('site.page.contatti') }}" class="mt-4 inline-block rounded-lg border border-neutral-300 px-4 py-2 text-sm font-semibold hover:bg-neutral-100">Scrivici</a>
            </div>
        </div>
    </section>
@endsection
