<?php

namespace App\Services\Migration\Importers;

use App\Models\GabbaiAssignment;
use App\Services\Migration\Contracts\EntityImporter;
use App\Services\Migration\ImportContext;
use App\Services\Migration\RowException;
use App\Services\Migration\Values;

/**
 * Kibbudim (aliyot and other honors) for the gabbai schedule. Past honors are marked as already notified,
 * so importing history never emails anyone; upcoming ones get the usual notices and reminders.
 */
class HonorsImporter implements EntityImporter
{
    public function key(): string
    {
        return 'honors';
    }

    public function label(): string
    {
        return 'Honors (kibbudim)';
    }

    public function description(): string
    {
        return 'Import after people. Each row is one honor on one date.';
    }

    public function fields(): array
    {
        return [
            'source_id' => ['label' => 'Honor ID', 'required' => true],
            'person_id' => ['label' => 'Person ID'],
            'account_id' => ['label' => 'Account ID'],
            'date' => ['label' => 'Date', 'required' => true],
            'honor' => ['label' => 'Honor', 'required' => true],
            'portion' => ['label' => 'Torah portion'],
            'reading' => ['label' => 'Reading'],
        ];
    }

    public function valueMaps(): array
    {
        return [];
    }

    public function import(array $row, ImportContext $context): string
    {
        $sourceId = ImportContext::sourceId($row);
        $member = $context->member($row, required: false);
        $date = Values::date($row['date'] ?? null) ?? throw new RowException('The date is required.');

        $attributes = [
            'member_id' => $member?->id,
            'date' => $date,
            'honor' => Values::text($row['honor'] ?? null) ?? throw new RowException('The honor is required.'),
            'portion' => Values::text($row['portion'] ?? null),
            'reading' => Values::text($row['reading'] ?? null),
        ];

        $assignment = $context->find('honors', $sourceId);

        if ($assignment instanceof GabbaiAssignment) {
            $assignment->update($attributes);

            return self::UPDATED;
        }

        $assignment = new GabbaiAssignment($attributes);
        if ($date < now()->toDateString()) {
            $assignment->notified_at = now();
            $assignment->reminded_at = now();
        }
        $assignment->save();

        $context->remember('honors', $sourceId, $assignment);

        return self::CREATED;
    }
}
