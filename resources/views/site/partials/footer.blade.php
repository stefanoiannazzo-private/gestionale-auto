<footer class="mt-16 bg-ink text-neutral-300">
    <div class="mx-auto grid max-w-7xl gap-8 px-4 py-10 sm:px-6 md:grid-cols-3">
        <div>
            <p class="text-lg font-bold text-white">{{ $site['name'] }}</p>
            @if ($site['tagline'])
                <p class="mt-1 text-sm">{{ $site['tagline'] }}</p>
            @endif
        </div>
        <div class="text-sm">
            <p class="font-semibold text-white">Contatti</p>
            <ul class="mt-2 space-y-1">
                @if ($site['address'])<li>{{ $site['address'] }}</li>@endif
                @if ($site['phone'])<li><a class="hover:text-white" href="{{ $site['phone_href'] }}">Tel. {{ $site['phone'] }}</a></li>@endif
                @if ($site['email'])<li><a class="hover:text-white" href="mailto:{{ $site['email'] }}">{{ $site['email'] }}</a></li>@endif
                @if ($site['whatsapp_href'])<li><a class="hover:text-white" href="{{ $site['whatsapp_href'] }}" rel="noopener" target="_blank">WhatsApp</a></li>@endif
                <li><a class="underline hover:text-white" href="{{ route('site.page.contatti') }}">Scrivici</a></li>
            </ul>
        </div>
        <div class="text-sm">
            <p class="font-semibold text-white">Informazioni</p>
            <ul class="mt-2 space-y-1">
                <li><a class="hover:text-white" href="{{ route('site.page.chi-siamo') }}">Chi siamo</a></li>
                <li><a class="hover:text-white" href="{{ route('site.page.privacy') }}">Privacy</a></li>
                <li><a class="hover:text-white" href="{{ route('site.page.cookie') }}">Cookie</a></li>
            </ul>
        </div>
    </div>
    <div class="border-t border-white/10">
        <p class="mx-auto max-w-7xl px-4 py-4 text-xs text-neutral-400 sm:px-6">
            © {{ now()->year }} {{ $site['legal_name'] ?: $site['name'] }}
            @if ($site['vat_number'])
                · P.IVA {{ $site['vat_number'] }}
            @endif
        </p>
    </div>
</footer>
