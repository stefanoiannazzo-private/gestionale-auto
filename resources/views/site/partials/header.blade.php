<header class="sticky top-0 z-40 border-t-4 border-brand-700 bg-white/95 shadow-[0_1px_0_rgba(0,0,0,0.06)] backdrop-blur">
    <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6">
        <a href="{{ route('root') }}" class="flex min-w-0 items-center gap-3" aria-label="{{ $site['name'] }}, pagina iniziale">
            @if ($site['logo_url'])
                <img src="{{ $site['logo_url'] }}" alt="{{ $site['name'] }}" class="h-10 w-auto max-w-[180px] object-contain">
            @else
                <span class="truncate text-lg font-extrabold tracking-tight">{{ $site['name'] }}</span>
            @endif
        </a>
        <button type="button" class="rounded-md border border-neutral-300 px-3 py-1.5 text-sm font-semibold md:hidden" data-nav-toggle aria-expanded="false" aria-controls="site-nav">Menu</button>
        <nav id="site-nav" aria-label="Principale" class="absolute inset-x-0 top-16 hidden border-b border-neutral-200 bg-white px-4 pb-4 md:static md:block md:border-0 md:p-0">
            @php $current = request()->route()?->getName(); $tipo = request()->query('tipo'); @endphp
            <ul class="flex flex-col gap-1 text-[15px] font-medium md:flex-row md:items-center md:gap-1">
                <li><a href="{{ route('site.vehicles.index', ['tipo' => 'auto']) }}" @class(['block rounded-md px-3 py-2 hover:bg-neutral-100', 'text-brand-700' => $current === 'site.vehicles.index' && $tipo === 'auto'])>Auto</a></li>
                <li><a href="{{ route('site.vehicles.index', ['tipo' => 'moto']) }}" @class(['block rounded-md px-3 py-2 hover:bg-neutral-100', 'text-brand-700' => $current === 'site.vehicles.index' && $tipo === 'moto'])>Moto</a></li>
                <li><a href="{{ route('site.vehicles.index') }}" @class(['block rounded-md px-3 py-2 hover:bg-neutral-100', 'text-brand-700' => $current === 'site.vehicles.index' && ! $tipo])>Tutti i veicoli</a></li>
                <li><a href="{{ route('site.page.chi-siamo') }}" @class(['block rounded-md px-3 py-2 hover:bg-neutral-100', 'text-brand-700' => $current === 'site.page.chi-siamo'])>Chi siamo</a></li>
                <li><a href="{{ route('site.page.contatti') }}" @class(['block rounded-md px-3 py-2 hover:bg-neutral-100', 'text-brand-700' => $current === 'site.page.contatti'])>Contatti</a></li>
                @if ($site['phone'])
                    <li class="md:ml-2"><a href="{{ $site['phone_href'] }}" class="block rounded-md bg-brand-700 px-4 py-2 text-center font-semibold text-white hover:bg-brand-800">Chiama {{ $site['phone'] }}</a></li>
                @endif
            </ul>
        </nav>
    </div>
</header>
