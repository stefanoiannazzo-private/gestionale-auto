<?php

namespace App\Enums;

enum DocumentCategory: string
{
    case Purchase = 'purchase';
    case Sale = 'sale';
    case ConditionReport = 'condition_report';
    case Contract = 'contract';
    case ContractSigned = 'contract_signed';

    public function label(): string
    {
        return match ($this) {
            self::Purchase => 'Documento di acquisto',
            self::Sale => 'Documento di vendita',
            self::ConditionReport => 'Stato d\'uso',
            self::Contract => 'Contratto generato',
            self::ContractSigned => 'Contratto firmato',
        };
    }

    /** Documenti prodotti o gestiti dal flusso contratto/stato d'uso (non dagli allegati liberi). */
    public function isManaged(): bool
    {
        return in_array($this, [self::ConditionReport, self::Contract, self::ContractSigned], true);
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
