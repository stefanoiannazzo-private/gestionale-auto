<?php

namespace App\Services\Publishing;

use App\Enums\EditorialStatus;
use App\Enums\PublicationState;
use App\Models\Publication;
use App\Models\StockEntry;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Outbox\Outbox;
use Illuminate\Support\Facades\DB;

/**
 * Decide lo stato desiderato delle pubblicazioni e chiede la sincronizzazione tramite outbox.
 * Ogni cambio incrementa la versione: la sincronizzazione invia solo l'ultima.
 */
class PublicationService
{
    public function __construct(
        private readonly ChannelRegistry $channels,
        private readonly Outbox $outbox,
        private readonly AuditLogger $audit,
    ) {}

    public function publish(StockEntry $entry, string $channelKey, ?int $overrideCents, User $by): Publication
    {
        return DB::transaction(function () use ($entry, $channelKey, $overrideCents, $by) {
            $entry = StockEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $channel = $this->channels->get($channelKey) ?? throw new PublishingException('Canale non disponibile.');
            if ($channel->status() === 'not_configured') {
                throw new PublishingException("{$channel->name()}: {$channel->statusNote()}");
            }
            if (! $entry->isOpen()) {
                throw new PublishingException('Il veicolo è venduto: non si pubblica.');
            }
            if ($entry->editorial_status !== EditorialStatus::Ready) {
                throw new PublishingException('Segna la scheda come «pronta» prima di pubblicarla.');
            }
            $missing = $channel->missingRequirements($entry, $overrideCents ?? $entry->base_price_cents);
            if ($missing !== []) {
                throw new PublishingException('Per pubblicare su '.$channel->name().' mancano: '.implode(', ', $missing).'.');
            }

            $pub = Publication::query()->where('stock_entry_id', $entry->id)->where('channel', $channelKey)->lockForUpdate()->first();
            $isNew = $pub === null;
            if ($isNew) {
                $pub = new Publication;
                $pub->stock_entry_id = $entry->id;
                $pub->channel = $channelKey;
            } else {
                $pub->version++;
            }
            $pub->forceFill([
                'desired_state' => 'published',
                'price_override_cents' => $overrideCents,
                'approved_by' => $by->id,
                'approved_at' => now(),
                'withdrawn_reason' => null,
                'failures' => 0,
                'last_error' => null,
            ]);
            if ($pub->state !== PublicationState::Published) {
                $pub->state = PublicationState::PendingPublish;
            }
            $pub->save();
            $this->audit->log('publication.requested', $entry, ['channel' => $channelKey, 'price' => $overrideCents === null ? 'base' : 'specifico']);
            $this->requestSync($pub);

            return $pub;
        });
    }

    public function changePrice(Publication $pub, ?int $overrideCents, User $by): void
    {
        DB::transaction(function () use ($pub, $overrideCents) {
            $pub = Publication::query()->whereKey($pub->id)->lockForUpdate()->firstOrFail();
            $pub->price_override_cents = $overrideCents;
            if ($pub->wantsPublished()) {
                $pub->version++;
                $pub->save();
                $this->requestSync($pub);
            } else {
                $pub->save();
            }
            $this->audit->log('publication.price_changed', $pub->stockEntry, ['channel' => $pub->channel, 'price' => $overrideCents === null ? 'base' : 'specifico']);
        });
    }

    public function unpublish(Publication $pub, string $reason, ?User $by = null): void
    {
        DB::transaction(function () use ($pub, $reason) {
            $pub = Publication::query()->whereKey($pub->id)->lockForUpdate()->firstOrFail();
            if (! $pub->wantsPublished() && in_array($pub->state, [PublicationState::Removed, PublicationState::PendingRemoval], true)) {
                return;
            }
            $pub->desired_state = 'unpublished';
            $pub->withdrawn_reason = mb_substr($reason, 0, 255);
            $pub->version++;
            $pub->failures = 0;
            $pub->state = PublicationState::PendingRemoval;
            $pub->save();
            $this->audit->log('publication.withdrawn', $pub->stockEntry, ['channel' => $pub->channel, 'reason' => $pub->withdrawn_reason]);
            $this->requestSync($pub);
        });
    }

    /** Nuovo tentativo manuale dopo un errore, sulla versione attuale. */
    public function retry(Publication $pub): void
    {
        if ($pub->state !== PublicationState::Error) {
            throw new PublishingException('Si ritenta solo una pubblicazione in errore.');
        }
        DB::transaction(function () use ($pub) {
            $pub->failures = 0;
            $pub->save();
            $this->requestSync($pub);
        });
    }

    /**
     * La scheda è cambiata (dati, foto, stato): le pubblicazioni attive vengono aggiornate,
     * oppure ritirate se la scheda non è più pubblicabile (bozza, archiviata, venduta).
     */
    public function entryChanged(StockEntry $entry, ?string $reason = null): void
    {
        $entry->refresh();
        $active = Publication::query()->where('stock_entry_id', $entry->id)->where('desired_state', 'published')->get();
        if ($active->isEmpty()) {
            return;
        }
        $publishable = $entry->isOpen() && $entry->editorial_status === EditorialStatus::Ready;
        foreach ($active as $pub) {
            if (! $publishable) {
                $this->unpublish($pub, $reason ?? $this->withdrawReason($entry));

                continue;
            }
            DB::transaction(function () use ($pub) {
                $locked = Publication::query()->whereKey($pub->id)->lockForUpdate()->firstOrFail();
                $locked->version++;
                $locked->save();
                $this->requestSync($locked);
            });
        }
    }

    /** Vendita confermata: ritiro da tutti i canali. @return int pubblicazioni ritirate */
    public function withdrawSold(StockEntry $entry): int
    {
        $active = Publication::query()->where('stock_entry_id', $entry->id)->where('desired_state', 'published')->get();
        foreach ($active as $pub) {
            $this->unpublish($pub, 'Veicolo venduto');
        }

        return $active->count();
    }

    /**
     * Rivenditore sospeso (D-010): ritiro da tutti i canali esterni. Il sito risponde già con la
     * pagina di sospensione; le sue pubblicazioni restano per tornare online alla riattivazione.
     * I portali non vengono ripubblicati in automatico: serve una nuova pubblicazione esplicita.
     *
     * @return int pubblicazioni ritirate
     */
    public function withdrawForSuspension(): int
    {
        $active = Publication::query()->where('channel', '<>', 'site')->where('desired_state', 'published')->get();
        foreach ($active as $pub) {
            $this->unpublish($pub, 'Rivenditore sospeso');
        }

        return $active->count();
    }

    private function withdrawReason(StockEntry $entry): string
    {
        return match (true) {
            ! $entry->isOpen() => 'Veicolo venduto',
            $entry->editorial_status === EditorialStatus::Archived => 'Scheda archiviata',
            default => 'Scheda tornata in bozza: mancano dati obbligatori',
        };
    }

    private function requestSync(Publication $pub): void
    {
        $this->outbox->record('publication.sync', $pub, ['version' => $pub->version]);
    }
}
