<?php

namespace App;

use Filament\Support\Contracts\HasLabel;

/**
 * Kinds of genealogical data points. Every data point has a value, a date and a place, all free text
 * because old records are fuzzy. The case order is the display order.
 *
 * - events (birth, marriage, …) are mostly date + place; several entries are conflicting variants
 * - timeline kinds (occupation, residence, …) change over a life; several entries are a chronology
 * - the rest are plain values (names, godparents); several entries are variants
 */
enum FactType: string implements HasLabel
{
    // person
    case GivenName = 'given_name';
    case Surname = 'surname';
    case BirthName = 'birth_name';
    case CallName = 'call_name';
    case Birth = 'birth';
    case Baptism = 'baptism';
    case Godparents = 'godparents';
    case Title = 'title';
    case Religion = 'religion';
    case Occupation = 'occupation';
    case Residence = 'residence';
    case Nationality = 'nationality';
    case MilitaryService = 'military_service';
    case Emigration = 'emigration';
    case Mention = 'mention';
    case Death = 'death';
    case DeathCause = 'death_cause';
    case Burial = 'burial';

    // family
    case Engagement = 'engagement';
    case Marriage = 'marriage';
    case ChurchMarriage = 'church_marriage';
    case Witnesses = 'witnesses';
    case Divorce = 'divorce';

    public function getLabel(): string
    {
        return match ($this) {
            self::GivenName => 'Vornamen',
            self::Surname => 'Nachname',
            self::BirthName => 'Geburtsname',
            self::CallName => 'Rufname',
            self::Birth => 'Geburt',
            self::Baptism => 'Taufe',
            self::Godparents => 'Taufpaten',
            self::Title => 'Titel / Stand',
            self::Religion => 'Konfession',
            self::Occupation => 'Beruf',
            self::Residence => 'Wohnort / Adresse',
            self::Nationality => 'Staatsangehörigkeit',
            self::MilitaryService => 'Militärdienst',
            self::Emigration => 'Auswanderung',
            self::Mention => 'Erwähnung / Sonstiges',
            self::Death => 'Tod',
            self::DeathCause => 'Todesursache',
            self::Burial => 'Beerdigung',
            self::Engagement => 'Verlobung',
            self::Marriage => 'Heirat',
            self::ChurchMarriage => 'Kirchliche Trauung',
            self::Witnesses => 'Trauzeugen',
            self::Divorce => 'Scheidung',
        };
    }

    public function isFamilyFact(): bool
    {
        return in_array($this, [self::Engagement, self::Marriage, self::ChurchMarriage, self::Witnesses, self::Divorce], true);
    }

    /** Date and place carry the information; the value is an optional remark. */
    public function isEvent(): bool
    {
        return in_array($this, [
            self::Birth, self::Baptism, self::Death, self::Burial, self::Emigration,
            self::Engagement, self::Marriage, self::ChurchMarriage, self::Divorce,
        ], true);
    }

    /** Several entries are stations of a life, shown in date order, not alternatives to each other. */
    public function isTimeline(): bool
    {
        return in_array($this, [
            self::Title, self::Religion, self::Occupation, self::Residence, self::Nationality,
            self::MilitaryService, self::Emigration, self::Mention,
        ], true);
    }

    /** @return array<string, string> value => label, for a person or a family */
    public static function options(bool $forFamily): array
    {
        return collect(self::cases())
            ->filter(fn (self $type): bool => $type->isFamilyFact() === $forFamily)
            ->mapWithKeys(fn (self $type): array => [$type->value => $type->getLabel()])
            ->all();
    }
}
