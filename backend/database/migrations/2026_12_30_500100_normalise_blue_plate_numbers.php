<?php

use App\Support\BluePlate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Qatar blue plate (docs/api/BLUE_PLATE.md). The columns already exist on user_addresses (zone_number, street_number, building_number,
 * unit_number); from now on they are saved as plain numbers. This puts the SAVED ADDRESSES in that form once: Arabic digits become 0-9, spaces
 * and leading zeros go ("٠٤٥" -> "45"), so the delivery-zone lookup matches them. A value that is not a number after that (free text typed
 * before) is left exactly as it was. Orders and invoices are never touched: they keep the address as it was at checkout.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('user_addresses')
            ->where(function ($q) {
                foreach (['zone_number', 'street_number', 'building_number', 'unit_number'] as $column) {
                    $q->orWhereRaw("$column ~ '[^0-9]'")->orWhereRaw("$column ~ '^0'");
                }
            })
            ->select(['id', 'zone_number', 'street_number', 'building_number', 'unit_number'])
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    $changes = [];
                    foreach (['zone_number', 'street_number', 'building_number'] as $column) {
                        $clean = BluePlate::number($row->{$column});
                        if ($clean !== null && ctype_digit($clean) && $clean !== $row->{$column}) {
                            $changes[$column] = $clean;
                        }
                    }
                    $unit = BluePlate::unit($row->unit_number);
                    if ($row->unit_number !== null && $unit !== null && $unit !== $row->unit_number) {
                        $changes['unit_number'] = mb_substr($unit, 0, 16);
                    }
                    if ($changes !== []) {
                        DB::table('user_addresses')->where('id', $row->id)->update($changes);
                    }
                }
            });
    }

    public function down(): void
    {
        // Nothing to undo: the numbers mean the same in either form.
    }
};
