@extends('site.layout')

@php
    $active = count(array_diff_key($filters, ['ordina' => 1, 'tipo' => 1]));
    $input = 'mt-0.5 w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm lg:py-1.5';
    $pair = 'w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm lg:py-1.5';
@endphp

@section('content')
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
        <h1 class="text-2xl font-extrabold sm:text-3xl">{{ $heading }}</h1>

        <div class="mt-6 lg:grid lg:grid-cols-[280px_1fr] lg:gap-8">
            {{-- Filtri: colonna fissa sotto l'header su desktop, pannello a schermo intero su mobile --}}
            <aside id="filters-panel" class="max-lg:hidden max-lg:fixed max-lg:inset-0 max-lg:z-50 max-lg:flex max-lg:flex-col max-lg:bg-white lg:sticky lg:top-20 lg:flex lg:max-h-[calc(100vh-6rem)] lg:flex-col lg:self-start lg:overflow-hidden lg:rounded-xl lg:border lg:border-neutral-200 lg:bg-neutral-50" aria-labelledby="filters-title" role="region">
                <div class="flex items-center justify-between border-b border-neutral-200 px-4 py-3 lg:py-2.5">
                    <h2 id="filters-title" tabindex="-1" class="font-bold">Filtri</h2>
                    @if ($active > 0)
                        <a href="{{ route('site.vehicles.index', array_filter(['tipo' => $filters['tipo'] ?? null])) }}" class="text-sm font-semibold text-brand-700 hover:underline">Azzera</a>
                    @endif
                    <button type="button" class="rounded-md border border-neutral-300 px-3 py-1 text-sm lg:hidden" data-filters-close>Chiudi</button>
                </div>
                <form id="filters" action="{{ route('site.vehicles.index') }}" method="GET" data-filters class="flex min-h-0 flex-1 flex-col">
                    <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-4 py-4 lg:space-y-2.5 lg:py-3">
                    @if (isset($filters['ordina']))
                        <input type="hidden" name="ordina" value="{{ $filters['ordina'] }}">
                    @endif
                    <fieldset>
                        <legend class="text-sm font-semibold">Tipo</legend>
                        <div class="mt-1 grid grid-cols-3 gap-1 rounded-lg bg-neutral-200/70 p-1 text-sm">
                            @foreach (['' => 'Tutti', 'auto' => 'Auto', 'moto' => 'Moto'] as $val => $lbl)
                                <label class="cursor-pointer">
                                    <input type="radio" name="tipo" value="{{ $val }}" class="peer sr-only" @checked(($filters['tipo'] ?? '') === $val)>
                                    <span class="block rounded-md px-2 py-1.5 lg:py-1 text-center font-medium peer-checked:bg-white peer-checked:shadow peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-brand-700">{{ $lbl }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <div>
                        <label for="f-marca" class="text-sm font-semibold">Marca</label>
                        <select id="f-marca" name="marca" class="{{ $input }}">
                            <option value="">Tutte</option>
                            @foreach ($facets['makes'] as $m)
                                <option value="{{ $m['name'] }}" @selected(($filters['marca'] ?? null) === $m['name'])>{{ $m['name'] }} ({{ $m['count'] }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="f-modello" class="text-sm font-semibold">Modello</label>
                        <select id="f-modello" name="modello" class="{{ $input }} disabled:opacity-50" @disabled(! isset($filters['marca']))>
                            <option value="">{{ isset($filters['marca']) ? 'Tutti' : 'Scegli prima la marca' }}</option>
                            @foreach ($facets['models'] as $m)
                                <option value="{{ $m['name'] }}" @selected(($filters['modello'] ?? null) === $m['name'])>{{ $m['name'] }} ({{ $m['count'] }})</option>
                            @endforeach
                        </select>
                    </div>
                    <fieldset>
                        <legend class="text-sm font-semibold">Prezzo (€)</legend>
                        <div class="mt-0.5 grid grid-cols-2 gap-2">
                            <label><span class="sr-only">da</span><input type="number" inputmode="numeric" min="0" step="500" name="prezzo_da" value="{{ $filters['prezzo_da'] ?? '' }}" placeholder="da" class="{{ $pair }}"></label>
                            <label><span class="sr-only">a</span><input type="number" inputmode="numeric" min="0" step="500" name="prezzo_a" value="{{ $filters['prezzo_a'] ?? '' }}" placeholder="a" class="{{ $pair }}"></label>
                        </div>
                    </fieldset>
                    <fieldset>
                        <legend class="text-sm font-semibold">Anno</legend>
                        <div class="mt-0.5 grid grid-cols-2 gap-2">
                            <label><span class="sr-only">da</span><input type="number" inputmode="numeric" min="1900" max="2100" name="anno_da" value="{{ $filters['anno_da'] ?? '' }}" placeholder="da" class="{{ $pair }}"></label>
                            <label><span class="sr-only">a</span><input type="number" inputmode="numeric" min="1900" max="2100" name="anno_a" value="{{ $filters['anno_a'] ?? '' }}" placeholder="a" class="{{ $pair }}"></label>
                        </div>
                    </fieldset>
                    <div>
                        <label for="f-km" class="text-sm font-semibold">Chilometri fino a</label>
                        <input id="f-km" type="number" inputmode="numeric" min="0" step="5000" name="km_max" value="{{ $filters['km_max'] ?? '' }}" class="{{ $input }}">
                    </div>
                    <div class="space-y-4 lg:grid lg:grid-cols-2 lg:gap-2 lg:space-y-0">
                    @if (count($facets['fuels']) > 0)
                        <div>
                            <label for="f-fuel" class="text-sm font-semibold">Alimentazione</label>
                            <select id="f-fuel" name="alimentazione" class="{{ $input }}">
                                <option value="">Tutte</option>
                                @foreach ($facets['fuels'] as $o)
                                    <option value="{{ $o['value'] }}" @selected(($filters['alimentazione'] ?? null) === $o['value'])>{{ $o['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    @if (count($facets['gearboxes']) > 0)
                        <div>
                            <label for="f-gear" class="text-sm font-semibold">Cambio</label>
                            <select id="f-gear" name="cambio" class="{{ $input }}">
                                <option value="">Tutti</option>
                                @foreach ($facets['gearboxes'] as $o)
                                    <option value="{{ $o['value'] }}" @selected(($filters['cambio'] ?? null) === $o['value'])>{{ $o['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    </div>
                    @if ($facets['has_displacement'])
                        <fieldset>
                            <legend class="text-sm font-semibold">Cilindrata (cm³)</legend>
                            <div class="mt-0.5 grid grid-cols-2 gap-2">
                                <label><span class="sr-only">da</span><input type="number" inputmode="numeric" min="0" step="100" name="cc_da" value="{{ $filters['cc_da'] ?? '' }}" placeholder="da" class="{{ $pair }}"></label>
                                <label><span class="sr-only">a</span><input type="number" inputmode="numeric" min="0" step="100" name="cc_a" value="{{ $filters['cc_a'] ?? '' }}" placeholder="a" class="{{ $pair }}"></label>
                            </div>
                        </fieldset>
                    @endif
                    </div>
                    {{-- Il pulsante resta sempre visibile in fondo al pannello --}}
                    <div class="border-t border-neutral-200 bg-white px-4 py-3 lg:bg-neutral-50">
                        <button type="submit" class="w-full rounded-lg bg-brand-700 px-4 py-2.5 font-bold text-white hover:bg-brand-800 lg:py-2">Mostra risultati</button>
                    </div>
                </form>
            </aside>

            <section aria-labelledby="results-count" class="min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p id="results-count" class="text-sm text-neutral-700" aria-live="polite">
                        <strong class="text-ink">{{ number_format($results->total(), 0, ',', '.') }}</strong> {{ $results->total() === 1 ? 'veicolo trovato' : 'veicoli trovati' }}
                    </p>
                    <div class="flex items-center gap-2">
                        <button type="button" class="rounded-lg border border-neutral-300 px-3 py-2 text-sm font-semibold lg:hidden" data-filters-open aria-controls="filters-panel" aria-expanded="false">
                            Filtri{{ $active > 0 ? " ($active)" : '' }}
                        </button>
                        <label for="sort" class="sr-only">Ordina per</label>
                        <select id="sort" name="ordina" form="filters" class="rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm">
                            @foreach ($sorts as $val => $lbl)
                                <option value="{{ $val }}" @selected(($filters['ordina'] ?? 'recenti') === $val)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                @if (count($cards) === 0)
                    <div class="mt-6 rounded-xl border border-dashed border-neutral-300 p-10 text-center">
                        <p class="font-semibold">Nessun veicolo corrisponde alla ricerca.</p>
                        <p class="mt-1 text-sm text-neutral-600">Prova ad allargare i filtri oppure <a class="text-brand-700 underline" href="{{ route('site.page.contatti') }}">scrivici</a>: ti avvisiamo quando arriva quello che cerchi.</p>
                        @if ($active > 0)
                            <a href="{{ route('site.vehicles.index', array_filter(['tipo' => $filters['tipo'] ?? null])) }}" class="mt-4 inline-block rounded-lg border border-neutral-300 px-4 py-2 text-sm font-semibold hover:bg-neutral-100">Azzera i filtri</a>
                        @endif
                    </div>
                @else
                    <div class="mt-4 grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($cards as $card)
                            @include('site.partials.card', ['card' => $card])
                        @endforeach
                    </div>
                    @if ($results->lastPage() > 1)
                        <nav class="mt-8 flex items-center justify-center gap-2 text-sm" aria-label="Pagine">
                            @if ($results->onFirstPage())
                                <span class="rounded-lg border border-neutral-200 px-3 py-2 text-neutral-400">← Precedente</span>
                            @else
                                <a href="{{ $results->previousPageUrl() }}" class="rounded-lg border border-neutral-300 px-3 py-2 font-semibold hover:bg-neutral-100" rel="prev">← Precedente</a>
                            @endif
                            <span class="px-2">Pagina {{ $results->currentPage() }} di {{ $results->lastPage() }}</span>
                            @if ($results->hasMorePages())
                                <a href="{{ $results->nextPageUrl() }}" class="rounded-lg border border-neutral-300 px-3 py-2 font-semibold hover:bg-neutral-100" rel="next">Successiva →</a>
                            @else
                                <span class="rounded-lg border border-neutral-200 px-3 py-2 text-neutral-400">Successiva →</span>
                            @endif
                        </nav>
                    @endif
                @endif
            </section>
        </div>
    </div>
@endsection
