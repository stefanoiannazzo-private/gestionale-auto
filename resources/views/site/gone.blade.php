@extends('site.layout')

@section('content')
    <div class="mx-auto max-w-2xl px-4 py-16 text-center sm:px-6">
        <h1 class="text-3xl font-extrabold">Veicolo non più disponibile</h1>
        <p class="mt-3 text-neutral-700">Il veicolo che cercavi è stato venduto o non è più pubblicato.</p>
        <a href="{{ route('site.vehicles.index') }}" class="mt-6 inline-block rounded-lg bg-brand-700 px-5 py-3 font-bold text-white hover:bg-brand-800">Guarda i veicoli disponibili</a>
    </div>
@endsection
