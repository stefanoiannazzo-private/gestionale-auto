<article class="group relative flex flex-col overflow-hidden rounded-xl border border-neutral-200 bg-white transition hover:border-neutral-300 hover:shadow-lg">
    <div class="relative aspect-[4/3] bg-neutral-100">
        @if ($card['cover'])
            <img src="{{ $card['cover']['medium'] }}" alt="{{ $card['title'] }}" width="{{ $card['cover']['width'] }}" height="{{ $card['cover']['height'] }}" loading="lazy" decoding="async" class="h-full w-full object-cover">
        @else
            <div class="flex h-full items-center justify-center text-sm text-neutral-500">Foto in arrivo</div>
        @endif
        @if ($card['negotiating'])
            <span class="absolute left-3 top-3 rounded-full bg-amber-400 px-2.5 py-1 text-xs font-bold text-ink">In trattativa</span>
        @endif
    </div>
    <div class="flex flex-1 flex-col p-4">
        <h3 class="text-base font-bold leading-snug">
            <a href="{{ $card['url'] }}" class="after:absolute after:inset-0 focus-visible:outline-none">{{ $card['title'] }}</a>
        </h3>
        @if ($card['subtitle'])
            <p class="mt-0.5 truncate text-sm text-neutral-600">{{ $card['subtitle'] }}</p>
        @endif
        <p class="mt-3 text-xl font-extrabold text-brand-700">{{ $card['price'] }}</p>
        <ul class="mt-3 flex flex-wrap gap-x-3 gap-y-1 border-t border-neutral-100 pt-3 text-[13px] text-neutral-700">
            @foreach (array_filter([$card['year'], $card['mileage'], $card['fuel'], $card['gearbox']]) as $chip)
                <li>{{ $chip }}</li>
            @endforeach
        </ul>
    </div>
</article>
