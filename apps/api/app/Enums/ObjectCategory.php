<?php

namespace App\Enums;

enum ObjectCategory: string
{
    case CeramicCraft = 'ceramic_craft';
    case WoodenMiniature = 'wooden_miniature';
    case NaturalObject = 'natural_object';
    case HobbyTrinket = 'hobby_trinket';
    case HandmadeArt = 'handmade_art';
    case Memorabilia = 'memorabilia';

    public function label(): string
    {
        return match ($this) {
            self::CeramicCraft => 'Ceramic or clay craft',
            self::WoodenMiniature => 'Wooden miniature',
            self::NaturalObject => 'Natural object',
            self::HobbyTrinket => 'Hobby trinket',
            self::HandmadeArt => 'Handmade art',
            self::Memorabilia => 'Small memorabilia',
        };
    }

    /**
     * @return list<array{code: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $category): array => [
                'code' => $category->value,
                'label' => $category->label(),
            ],
            self::cases()
        );
    }
}
