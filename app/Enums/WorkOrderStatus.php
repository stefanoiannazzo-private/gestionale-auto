<?php

namespace App\Enums;

enum WorkOrderStatus: string
{
    case ToStart = 'to_start';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::ToStart => 'Da iniziare',
            self::InProgress => 'In corso',
            self::Completed => 'Completata',
            self::Cancelled => 'Annullata',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }

    /** Lavorazione ancora aperta: conta per ritardi e date di rilascio. */
    public function isOpen(): bool
    {
        return $this === self::ToStart || $this === self::InProgress;
    }
}
