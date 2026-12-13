<?php

namespace App\Services\Publishing;

use App\Enums\EditorialStatus;
use App\Enums\PublicationState;
use App\Enums\TenantStatus;
use App\Models\OutboxEvent;
use App\Models\Publication;
use App\Models\PublicationAttempt;
use App\Services\Outbox\Outbox;
use App\Services\Outbox\OutboxHandler;
use App\Support\Tenancy\TenantContext;
use Throwable;

/**
 * publication.sync: porta il canale allo stato desiderato.
 * Protezioni: una versione superata non invia nulla; prima di pubblicare si rilegge la scheda e
 * un veicolo venduto, archiviato o non pronto non torna mai online, qualunque cosa chieda il job.
 */
class PublicationSyncHandler implements OutboxHandler
{
    public function __construct(
        private readonly ChannelRegistry $channels,
        private readonly Outbox $outbox,
        private readonly TenantContext $context,
    ) {}

    public function handle(OutboxEvent $event): string
    {
        $pub = Publication::query()->with('stockEntry')->whereKey($event->aggregate_id)->lockForUpdate()->first();
        if ($pub === null) {
            return 'Pubblicazione non più esistente.';
        }
        $version = (int) ($event->payload['version'] ?? 0);
        if ($version !== $pub->version) {
            return $this->log($pub, $version, 'skip', 'skipped', "Richiesta superata (versione {$version}, attuale {$pub->version}): nessun invio.");
        }
        if ($pub->synced_version === $pub->version && in_array($pub->state, [PublicationState::Published, PublicationState::Removed], true)) {
            return 'Già sincronizzata.';
        }

        $channel = $this->channels->get($pub->channel);
        $entry = $pub->stockEntry;
        $tenantActive = $this->context->getOrFail()->status === TenantStatus::Active;
        $online = $pub->wantsPublished() && $entry->isOpen() && $entry->editorial_status === EditorialStatus::Ready && $tenantActive;

        if ($pub->wantsPublished() && ! $online) {
            // Desiderio non più valido (es. vendita nel frattempo): si ritira invece di pubblicare.
            $pub->desired_state = 'unpublished';
            $pub->withdrawn_reason = ! $entry->isOpen() ? 'Veicolo venduto' : (! $tenantActive ? 'Rivenditore sospeso' : 'Scheda non più pubblicabile');
        }
        $action = $online ? ($pub->state === PublicationState::Published ? 'update' : 'publish') : 'unpublish';

        if ($channel === null) {
            return $this->failure($pub, $action, 'Canale non più disponibile.', false);
        }

        try {
            $result = $online ? $channel->publish($pub) : $channel->unpublish($pub);
        } catch (Throwable $e) {
            report($e);

            return $this->failure($pub, $action, 'Errore imprevisto del canale.', true);
        }
        if (! $result->ok) {
            return $this->failure($pub, $action, $result->message, $result->retryable);
        }

        $pub->synced_version = $pub->version;
        $pub->last_synced_at = now();
        $pub->failures = 0;
        $pub->last_error = null;
        if ($online) {
            if ($pub->state !== PublicationState::Published) {
                $pub->published_at = now();
            }
            $pub->first_published_at ??= now(); // mai riscritta: un cambio prezzo non riporta in cima l'annuncio
            $pub->state = PublicationState::Published;
            $pub->external_id = $result->externalId ?? $pub->external_id;
            $pub->external_url = $result->externalUrl ?? $pub->external_url;
        } else {
            $pub->state = PublicationState::Removed;
            $pub->published_at = null;
        }
        $pub->save();

        return $this->log($pub, $pub->version, $action, 'success', $result->message);
    }

    private function failure(Publication $pub, string $action, string $message, bool $retryable): string
    {
        $pub->failures++;
        $pub->last_error = mb_substr($message, 0, 1000);
        $pub->state = PublicationState::Error;
        $pub->save();

        $delays = config('channels.retry_minutes');
        if ($retryable && $pub->failures <= count($delays)) {
            $minutes = $delays[$pub->failures - 1];
            $this->outbox->record('publication.sync', $pub, ['version' => $pub->version], now()->addMinutes($minutes));
            $message .= " Nuovo tentativo tra {$minutes} min.";
        } else {
            $message .= ' Nessun nuovo tentativo automatico: serve un intervento.';
        }

        return $this->log($pub, $pub->version, $action, 'failure', $message);
    }

    private function log(Publication $pub, int $version, string $action, string $outcome, string $message): string
    {
        $a = new PublicationAttempt(['version' => $version, 'action' => $action, 'outcome' => $outcome, 'message' => mb_substr($message, 0, 1000)]);
        $a->publication_id = $pub->id;
        $a->save();

        return $message;
    }
}
