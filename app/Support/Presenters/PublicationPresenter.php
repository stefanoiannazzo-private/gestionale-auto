<?php

namespace App\Support\Presenters;

use App\Enums\PublicationState;
use App\Models\Publication;
use App\Models\PublicationAttempt;
use App\Models\StockEntry;
use App\Services\Publishing\ChannelRegistry;
use App\Support\Money;

final class PublicationPresenter
{
    /** Canali di un ciclo di stock, con la pubblicazione (se esiste) e i requisiti mancanti. @return list<array<string, mixed>> */
    public static function channelsFor(StockEntry $entry, ChannelRegistry $registry): array
    {
        $pubs = $entry->publications()->with(['attempts' => fn ($q) => $q->limit(6), 'approver'])->get()->keyBy('channel');
        $rows = [];
        foreach ($registry->all() as $key => $channel) {
            $pub = $pubs->get($key);
            $rows[] = [
                'key' => $key,
                'name' => $channel->name(),
                'status' => $channel->status(),
                'note' => $channel->statusNote(),
                'missing' => $channel->status() === 'not_configured' ? [] : $channel->missingRequirements($entry, $pub?->price_override_cents ?? $entry->base_price_cents),
                'publication' => $pub ? self::row($pub, $entry) : null,
            ];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    public static function row(Publication $p, StockEntry $entry): array
    {
        return [
            'id' => $p->id,
            'wants_published' => $p->wantsPublished(),
            'state' => $p->state->value,
            'state_label' => $p->state->label(),
            'in_sync' => $p->synced_version === $p->version && in_array($p->state, [PublicationState::Published, PublicationState::Removed], true),
            'price_mode' => $p->price_override_cents === null ? 'base' : 'override',
            'price_override' => Money::toInput($p->price_override_cents),
            'effective_price' => Money::format($p->price_override_cents ?? $entry->base_price_cents),
            'first_published_at' => $p->first_published_at?->toIso8601String(),
            'published_at' => $p->published_at?->toIso8601String(),
            'last_synced_at' => $p->last_synced_at?->toIso8601String(),
            'last_error' => $p->last_error,
            'failures' => $p->failures,
            'withdrawn_reason' => $p->withdrawn_reason,
            'approved_by' => $p->approver?->name,
            'approved_at' => $p->approved_at?->toIso8601String(),
            'external_url' => $p->external_url,
            'attempts' => $p->relationLoaded('attempts') ? $p->attempts->map(fn (PublicationAttempt $a) => [
                'id' => $a->id,
                'version' => $a->version,
                'action' => $a->action,
                'outcome' => $a->outcome,
                'message' => $a->message,
                'created_at' => $a->created_at?->toIso8601String(),
            ])->values() : [],
        ];
    }
}
