@extends('site.layout')

@section('content')
    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6">
        <nav aria-label="Percorso" class="text-sm text-neutral-600">
            <ol class="flex flex-wrap gap-1">
                <li><a href="{{ route('root') }}" class="hover:underline">Home</a> /</li>
                <li><a href="{{ route('site.vehicles.index', ['tipo' => $v['type'] === 'Moto' ? 'moto' : 'auto']) }}" class="hover:underline">{{ $v['type'] === 'Moto' ? 'Moto' : 'Auto' }}</a> /</li>
                <li aria-current="page" class="font-medium text-ink">{{ $v['title'] }}</li>
            </ol>
        </nav>

        <div class="mt-4 grid gap-8 lg:grid-cols-[1fr_380px]">
            <div class="min-w-0">
                {{-- Galleria --}}
                @if (count($v['photos']) > 0)
                    <div data-gallery tabindex="0" aria-label="Galleria fotografica, usa le frecce per scorrere" class="rounded-xl focus-visible:outline-2">
                        <div class="relative overflow-hidden rounded-xl bg-neutral-100">
                            <img data-gallery-main src="{{ $v['photos'][0]['large'] }}" alt="{{ $v['title'] }}, foto 1" width="{{ $v['photos'][0]['width'] }}" height="{{ $v['photos'][0]['height'] }}" class="aspect-[4/3] w-full object-cover" fetchpriority="high">
                            @if (count($v['photos']) > 1)
                                <button type="button" data-gallery-prev class="absolute left-3 top-1/2 -translate-y-1/2 rounded-full bg-white/90 px-3 py-2 text-lg font-bold shadow hover:bg-white" aria-label="Foto precedente">‹</button>
                                <button type="button" data-gallery-next class="absolute right-3 top-1/2 -translate-y-1/2 rounded-full bg-white/90 px-3 py-2 text-lg font-bold shadow hover:bg-white" aria-label="Foto successiva">›</button>
                                <span data-gallery-counter class="absolute bottom-3 right-3 rounded-full bg-ink/80 px-2.5 py-1 text-xs font-semibold text-white">1 / {{ count($v['photos']) }}</span>
                            @endif
                            @if ($v['negotiating'])
                                <span class="absolute left-3 top-3 rounded-full bg-amber-400 px-3 py-1 text-sm font-bold text-ink">In trattativa</span>
                            @endif
                        </div>
                        @if (count($v['photos']) > 1)
                            <div class="mt-3 flex gap-2 overflow-x-auto pb-1">
                                @foreach ($v['photos'] as $i => $p)
                                    <button type="button" data-gallery-thumb data-large="{{ $p['large'] }}" data-alt="{{ $v['title'] }}, foto {{ $i + 1 }}" aria-current="{{ $i === 0 ? 'true' : 'false' }}" aria-label="Mostra foto {{ $i + 1 }}" class="shrink-0 overflow-hidden rounded-lg border-2 border-transparent aria-[current=true]:border-brand-700">
                                        <img src="{{ $p['thumb'] }}" alt="" width="120" height="90" loading="lazy" class="h-[68px] w-[90px] object-cover">
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif

                @if (filled($v['description']))
                    <section class="mt-8" aria-labelledby="desc">
                        <h2 id="desc" class="text-xl font-extrabold">Descrizione</h2>
                        <div class="mt-3 whitespace-pre-line [overflow-wrap:anywhere] leading-relaxed text-neutral-800">{{ $v['description'] }}</div>
                    </section>
                @endif

                @if (count($v['features']) > 0)
                    <section class="mt-8" aria-labelledby="feat">
                        <h2 id="feat" class="text-xl font-extrabold">Dotazioni</h2>
                        <ul class="mt-3 grid gap-x-6 gap-y-2 sm:grid-cols-2">
                            @foreach ($v['features'] as $f)
                                <li class="flex gap-2"><span class="text-brand-700" aria-hidden="true">✓</span>{{ $f }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section class="mt-8" aria-labelledby="specs">
                    <h2 id="specs" class="text-xl font-extrabold">Caratteristiche</h2>
                    <dl class="mt-3 grid overflow-hidden rounded-xl border border-neutral-200 sm:grid-cols-2">
                        @foreach ($v['specs'] as $label => $value)
                            <div class="flex justify-between gap-4 border-b border-neutral-100 px-4 py-2.5 text-sm sm:odd:border-r">
                                <dt class="text-neutral-600">{{ $label }}</dt>
                                <dd class="text-right font-semibold">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            </div>

            <aside class="lg:sticky lg:top-24 lg:self-start">
                <div class="rounded-xl border border-neutral-200 p-5 shadow-sm">
                    <h1 class="text-2xl font-extrabold leading-tight">{{ $v['title'] }}</h1>
                    @if ($v['subtitle'])
                        <p class="mt-1 text-neutral-600">{{ $v['subtitle'] }}</p>
                    @endif
                    <p class="mt-4 text-3xl font-extrabold text-brand-700">{{ $v['price'] }}</p>
                    @if ($v['negotiating'])
                        <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">Questo veicolo è in trattativa: contattaci per sapere se è ancora disponibile.</p>
                    @endif
                    <ul class="mt-4 grid grid-cols-2 gap-2 text-sm">
                        @foreach (array_filter(['Anno' => $v['year'], 'Km' => $v['mileage'], 'Alimentazione' => $v['fuel'], 'Cambio' => $v['gearbox']]) as $l => $x)
                            <li class="rounded-lg bg-neutral-50 px-3 py-2"><span class="block text-xs text-neutral-500">{{ $l }}</span><span class="font-semibold">{{ $x }}</span></li>
                        @endforeach
                    </ul>
                    <div class="mt-5 space-y-2">
                        <a href="#richiesta" class="block rounded-lg bg-brand-700 px-4 py-3 text-center font-bold text-white hover:bg-brand-800">Richiedi informazioni</a>
                        @if ($site['phone'])
                            <a href="{{ $site['phone_href'] }}" class="block rounded-lg border border-neutral-300 px-4 py-3 text-center font-semibold hover:bg-neutral-50">Chiama {{ $site['phone'] }}</a>
                        @endif
                        @if ($site['whatsapp_href'])
                            <a href="{{ $site['whatsapp_href'] }}?text={{ rawurlencode('Buongiorno, vorrei informazioni su: '.$v['title'].' '.$meta['canonical']) }}" target="_blank" rel="noopener" class="block rounded-lg border border-neutral-300 px-4 py-3 text-center font-semibold hover:bg-neutral-50">Scrivi su WhatsApp</a>
                        @endif
                    </div>
                </div>
            </aside>
        </div>

        <section id="richiesta" class="mt-12 max-w-3xl rounded-xl border border-neutral-200 bg-neutral-50 p-5 sm:p-8" aria-labelledby="req">
            <h2 id="req" class="text-xl font-extrabold">Richiedi informazioni su questo veicolo</h2>
            <p class="mt-1 text-sm text-neutral-600">{{ $v['title'] }} · {{ $v['price'] }}</p>
            <div class="mt-5">
                @include('site.partials.inquiry-form', ['vehicleId' => $v['id'], 'defaultMessage' => 'Buongiorno, vorrei avere maggiori informazioni su questo veicolo.'])
            </div>
        </section>
    </div>
@endsection
