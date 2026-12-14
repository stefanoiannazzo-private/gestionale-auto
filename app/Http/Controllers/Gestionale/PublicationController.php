<?php

namespace App\Http\Controllers\Gestionale;

use App\Enums\PublicationState;
use App\Http\Controllers\Controller;
use App\Models\Publication;
use App\Models\StockEntry;
use App\Services\Publishing\ChannelRegistry;
use App\Services\Publishing\PublicationService;
use App\Services\Publishing\PublishingException;
use App\Support\Money;
use App\Support\Presenters\PublicationPresenter;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PublicationController extends Controller
{
    public function __construct(private readonly PublicationService $publications, private readonly ChannelRegistry $registry) {}

    public function index(Request $request): Response
    {
        $state = $request->query('stato');
        $channel = $request->query('canale');
        $channels = $this->registry->all();

        $rows = Publication::query()->with(['stockEntry.vehicle.make', 'stockEntry.vehicle.model', 'stockEntry.photos', 'approver'])
            ->when(in_array($state, array_column(PublicationState::cases(), 'value'), true), fn ($q) => $q->where('state', $state))
            ->when(isset($channels[$channel]), fn ($q) => $q->where('channel', $channel))
            ->orderByRaw("FIELD(state, 'error', 'pending_publish', 'pending_removal', 'published', 'removed')")
            ->orderByDesc('updated_at')->paginate(30)->withQueryString()
            ->through(fn (Publication $p) => [
                ...PublicationPresenter::row($p, $p->stockEntry),
                'channel' => $p->channel,
                'channel_name' => isset($channels[$p->channel]) ? $channels[$p->channel]->name() : $p->channel,
                'vehicle' => ['id' => $p->stockEntry->id, 'title' => $p->stockEntry->displayTitle(), 'plate' => $p->stockEntry->vehicle->plate],
            ]);

        $counts = Publication::query()->selectRaw('channel, state, count(*) as n')->groupBy('channel', 'state')->get();

        return Inertia::render('Gestionale/Publications/Index', [
            'publications' => $rows,
            'filters' => ['stato' => $state, 'canale' => $channel],
            'stateOptions' => PublicationState::options(),
            'channels' => array_values(array_map(fn ($c) => [
                'key' => $c->key(),
                'name' => $c->name(),
                'status' => $c->status(),
                'note' => $c->statusNote(),
                'published' => (int) $counts->where('channel', $c->key())->where('state', 'published')->sum('n'),
                'errors' => (int) $counts->where('channel', $c->key())->where('state', 'error')->sum('n'),
            ], $channels)),
        ]);
    }

    public function store(Request $request, StockEntry $stockEntry): RedirectResponse
    {
        $data = $this->validated($request, true);
        try {
            $this->publications->publish($stockEntry, $data['channel'], $this->override($data), $request->user());
        } catch (PublishingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Pubblicazione richiesta: lo stato si aggiorna appena il canale risponde.');
    }

    public function update(Request $request, StockEntry $stockEntry, Publication $publication): RedirectResponse
    {
        $data = $this->validated($request, false);
        $this->publications->changePrice($publication, $this->override($data), $request->user());

        return back()->with('status', 'Prezzo del canale aggiornato.');
    }

    public function withdraw(Request $request, StockEntry $stockEntry, Publication $publication): RedirectResponse
    {
        $this->publications->unpublish($publication, 'Ritirato a mano da '.$request->user()->name, $request->user());

        return back()->with('status', 'Ritiro richiesto.');
    }

    public function retry(StockEntry $stockEntry, Publication $publication): RedirectResponse
    {
        try {
            $this->publications->retry($publication);
        } catch (PublishingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Nuovo tentativo avviato.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, bool $withChannel): array
    {
        $money = function (string $attribute, mixed $value, Closure $fail) {
            if (! Money::isValid((string) $value) || (int) Money::parse((string) $value) <= 0) {
                $fail('Importo non valido: usa per esempio 12.500 oppure 12500,50.');
            }
        };

        return $request->validate([
            ...($withChannel ? ['channel' => ['required', 'string', Rule::in(array_keys($this->registry->all()))]] : []),
            'price_mode' => ['required', Rule::in(['base', 'override'])],
            'price_override' => ['nullable', 'required_if:price_mode,override', 'string', 'max:20', $money],
        ], ['price_override.required_if' => 'Indica il prezzo per questo canale.']);
    }

    /** @param  array<string, mixed>  $data */
    private function override(array $data): ?int
    {
        return $data['price_mode'] === 'override' ? (int) Money::parse($data['price_override']) : null;
    }
}
