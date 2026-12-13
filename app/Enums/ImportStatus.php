<?php

namespace App\Enums;

enum ImportStatus: string
{
    case Queued = 'queued';
    case Processing = 'processing';
    case NeedsReview = 'needs_review';
    case Failed = 'failed';
    case Confirmed = 'confirmed';
    case Discarded = 'discarded';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'In coda',
            self::Processing => 'In lettura',
            self::NeedsReview => 'Da revisionare',
            self::Failed => 'Lettura non riuscita',
            self::Confirmed => 'Confermato',
            self::Discarded => 'Scartato',
        };
    }

    /** Ancora modificabile: si può rivedere, correggere e confermare. */
    public function isOpen(): bool
    {
        return in_array($this, [self::NeedsReview, self::Failed], true);
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
