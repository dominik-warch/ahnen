<?php

namespace App;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** How well a data point is backed by evidence. */
enum FactStatus: string implements HasColor, HasIcon, HasLabel
{
    case Proven = 'proven';
    case Hint = 'hint';
    case Unchecked = 'unchecked';
    case Disproven = 'disproven';

    public function getLabel(): string
    {
        return match ($this) {
            self::Proven => 'Belegt',
            self::Hint => 'Indiz',
            self::Unchecked => 'Ungeprüft',
            self::Disproven => 'Widerlegt',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Proven => 'success',
            self::Hint => 'warning',
            self::Unchecked => 'gray',
            self::Disproven => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Proven => Heroicon::OutlinedCheckCircle,
            self::Hint => Heroicon::OutlinedLightBulb,
            self::Unchecked => Heroicon::OutlinedQuestionMarkCircle,
            self::Disproven => Heroicon::OutlinedXCircle,
        };
    }
}
