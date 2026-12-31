<?php

namespace App\Services\Migration\Importers;

use App\Models\Seat;
use App\Models\SeatAssignment;
use App\Models\SeatingSeason;
use App\Services\Migration\Contracts\EntityImporter;
use App\Services\Migration\ImportContext;
use App\Services\Migration\RowException;
use App\Services\Migration\Values;

/**
 * Seat assignments for a seating season. The season and its seating chart must exist in ShulNET already,
 * with seat labels that match the source's. No invoice is created: import what was billed for seats as charges.
 */
class SeatsImporter implements EntityImporter
{
    public function key(): string
    {
        return 'seats';
    }

    public function label(): string
    {
        return 'Seats';
    }

    public function description(): string
    {
        return 'Import after people. Set up the seating chart and season first, with the same seat labels.';
    }

    public function fields(): array
    {
        return [
            'source_id' => ['label' => 'Seat assignment ID', 'required' => true],
            'person_id' => ['label' => 'Person ID'],
            'account_id' => ['label' => 'Account ID'],
            'season' => ['label' => 'Season', 'required' => true, 'help' => 'Mapped to a seating season below.'],
            'seat' => ['label' => 'Seat label', 'required' => true],
            'price' => ['label' => 'Price'],
            'occupant_name' => ['label' => 'Occupant name'],
        ];
    }

    public function valueMaps(): array
    {
        return [
            'season' => [
                'label' => 'Seating season',
                'options' => SeatingSeason::orderByDesc('first_service_date')->get(['id', 'name'])
                    ->map(fn (SeatingSeason $s) => ['value' => (string) $s->id, 'label' => $s->name])
                    ->values()->all(),
            ],
        ];
    }

    public function import(array $row, ImportContext $context): string
    {
        $sourceId = ImportContext::sourceId($row);

        if ($context->imported('seats', $sourceId)) {
            return self::SKIPPED;
        }

        $member = $context->member($row);
        $seasonValue = Values::text($row['season'] ?? null) ?? throw new RowException('The season is required.');
        $season = SeatingSeason::find($context->mapValue('season', $seasonValue))
            ?? throw new RowException("Season \"{$seasonValue}\" is not mapped to a seating season.");

        $label = Values::text($row['seat'] ?? null) ?? throw new RowException('The seat label is required.');
        $seat = Seat::where('seating_chart_id', $season->seating_chart_id)->where('label', $label)->first()
            ?? throw new RowException("Seat \"{$label}\" is not on the {$season->name} seating chart.");

        $taken = SeatAssignment::where('seating_season_id', $season->id)->where('seat_id', $seat->id)->first();
        if ($taken) {
            throw new RowException("Seat {$label} is already assigned for {$season->name}.");
        }

        $pricing = SeatAssignment::pricingFor($member);

        $assignment = SeatAssignment::create([
            'seating_season_id' => $season->id,
            'seat_id' => $seat->id,
            'member_id' => $member->id,
            'status' => SeatAssignment::STATUS_RESERVED,
            'pricing' => $pricing,
            'price' => Values::money($row['price'] ?? null) ?? $seat->priceFor($pricing),
            'occupant_name' => Values::text($row['occupant_name'] ?? null),
            'source' => 'import',
        ]);

        $context->remember('seats', $sourceId, $assignment);

        return self::CREATED;
    }
}
