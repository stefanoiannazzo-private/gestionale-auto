<?php

namespace App\Enums;

/** Stato osservato: ciò che risulta dall'ultima sincronizzazione con il canale. */
enum PublicationState: string
{
    case PendingPublish = 'pending_publish';
    case Published = 'published';
    case PendingRemoval = 'pending_removal';
    case Removed = 'removed';
    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::PendingPublish => 'In pubblicazione',
            self::Published => 'Pubblicato',
            self::PendingRemoval => 'Rimozione in corso',
            self::Removed => 'Non pubblicato',
            self::Error => 'Errore',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
