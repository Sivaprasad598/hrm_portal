<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Public holiday list 2027 for Visakhapatnam and Amaravati (as published by HR, 2027-01-01).
 *
 * Each holiday is for those two branches only (holidays.branch_id_json); every division, designation and
 * employment type. No alert is sent (the holiday alert goes only when HR ticks it in the form).
 * A holiday already there on the same date for these branches is left as it is, so it is safe to run again.
 * Bakri Eid depends on the moon sighting: HR changes its date in Leave Management > Holidays when announced.
 */
return new class extends Migration
{
    private array $list = [
        '2027-01-01' => "New Year's Day",
        '2027-01-15' => 'Pongal',
        '2027-01-26' => 'Republic Day',
        '2027-03-22' => 'Holi',
        '2027-03-26' => 'Good Friday',
        '2027-04-07' => 'Ugadi',
        '2027-05-27' => 'Bakri Eid',
        '2027-09-04' => 'Vinayaka Chaturthi',
        '2027-10-02' => 'Gandhi Jayanti',
        '2027-10-09' => 'Dussehra',
        '2027-10-29' => 'Deepavali',
        '2027-12-25' => 'Christmas',
    ];

    public function up(): void
    {
        if (!Schema::hasColumn('holidays', 'branch_id_json')) {
            return;   // branch holidays come with migration 100028
        }

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            $branches = DB::table('branches')->where('company_id', $companyId)
                ->whereIn(DB::raw('lower(trim(branch_name))'), ['visakhapatnam', 'vizag', 'amaravati'])
                ->pluck('id')->map(fn ($id) => (string) $id)->values()->all();

            if (!$branches) {
                continue;
            }

            foreach ($this->list as $date => $name) {
                $taken = DB::table('holidays')->where('company_id', $companyId)->whereDate('date', $date)->get(['branch_id_json'])
                    ->contains(function ($h) use ($branches) {
                        $for = json_decode((string) $h->branch_id_json, true);

                        return !$for || array_intersect($branches, array_map('strval', $for));   // everyone, or one of these branches
                    });

                if ($taken) {
                    continue;
                }

                DB::table('holidays')->insert([
                    'company_id' => $companyId,
                    'date' => $date,
                    'occassion' => $name,
                    'branch_id_json' => json_encode($branches),
                    'notification_sent' => 'no',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('holidays')->whereIn('date', array_keys($this->list))->whereIn('occassion', array_values($this->list))
            ->whereNotNull('branch_id_json')->whereNull('added_by')->delete();
    }
};
