<?php

namespace App\Enums;

enum CoarseRegion: string
{
    case Porto = 'PT-PORTO';
    case Braga = 'PT-BRAGA';
    case Aveiro = 'PT-AVEIRO';
    case Coimbra = 'PT-COIMBRA';
    case Lisboa = 'PT-LISBOA';
    case Faro = 'PT-FARO';
    case Other = 'PT-OTHER';

    public function label(): string
    {
        return match ($this) {
            self::Porto => 'Porto region',
            self::Braga => 'Braga region',
            self::Aveiro => 'Aveiro region',
            self::Coimbra => 'Coimbra region',
            self::Lisboa => 'Lisbon region',
            self::Faro => 'Faro region',
            self::Other => 'Other region',
        };
    }

    /**
     * @return list<array{code: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $region): array => [
                'code' => $region->value,
                'label' => $region->label(),
            ],
            self::cases()
        );
    }
}
