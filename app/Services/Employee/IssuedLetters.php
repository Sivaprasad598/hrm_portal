<?php

namespace App\Services\Employee;

use App\Models\EmployeeDocument;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Correcting or removing a letter after it was generated (Issued Letters & Payslips): an offer letter (its reference
 * number too), a relieving / experience letter, or a payslip made in the Letter Generator.
 *
 * A letter's PDF is filed in the employee's documents the first time it is viewed / downloaded (OfferLetter::keep,
 * RelievingLetter::keep). An edit removes that filed copy, so the next download files the corrected letter; a delete
 * removes it with the letter.
 */
class IssuedLetters
{
    /** @return array{0: ?object, 1: ?string} the corrected letter, or why it was refused */
    public static function updateOffer(object $letter, array $details, string $reference, ?string $letterDate, ?int $userId): array
    {
        $settings = OfferLetter::settings((int) $letter->company_id);
        $reference = trim($reference);
        $parsed = OfferLetter::parseReference($reference, $settings);

        if (!$parsed) {
            return [null, 'The reference number should look like ' . OfferLetter::formatReference(25, (int) now()->format('Y'), $settings) . '.'];
        }

        if (DB::table('offer_letters')->where('company_id', $letter->company_id)->where('reference_no', $reference)->where('id', '!=', $letter->id)->exists()) {
            return [null, 'Reference ' . $reference . ' is used by another letter.'];
        }

        $details = OfferLetter::cleanDetails($details);
        $joining = !empty($details['joining_date']) ? Carbon::parse($details['joining_date'])->toDateString() : null;

        DB::transaction(function () use ($letter, $details, $reference, $parsed, $letterDate, $userId, $joining) {
            self::forgetOfferCopy($letter);
            DB::table('offer_letters')->where('id', $letter->id)->update([
                'user_id' => $userId,
                'person_name' => trim(($details['salutation'] ?? '') . ' ' . ($details['name'] ?? '')),
                'designation' => $details['designation'] ?? null,
                'location' => $details['location'] ?? null,
                'joining_date' => $joining,
                'annual_ctc' => (float) ($details['ctc'] ?? 0) ?: null,
                'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
                'reference_no' => $reference,
                'seq' => $parsed[0],
                'year' => $parsed[1],
                'letter_date' => $letterDate ? Carbon::parse($letterDate)->toDateString() : $letter->letter_date,
                // a new joining date: the joining-day reminder goes out again for it
                'joining_notified_at' => $joining !== $letter->joining_date ? null : $letter->joining_notified_at,
                'edited_by' => user()?->id,
                'edited_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return [DB::table('offer_letters')->find($letter->id), null];
    }

    public static function deleteOffer(object $letter): void
    {
        DB::transaction(function () use ($letter) {
            self::forgetOfferCopy($letter);
            DB::table('offer_letters')->where('id', $letter->id)->delete();

            // the joining checklist's "Offer letter" only while the employee still has one
            if ($letter->user_id && !DB::table('offer_letters')->where('user_id', $letter->user_id)->exists()) {
                DB::table('emp_joining_checklists')->where('user_id', $letter->user_id)->update(['offer_letter' => 0]);
            }
        });
    }

    public static function updateRelieving(object $letter, array $details, ?string $letterDate, ?int $userId): object
    {
        $details = RelievingLetter::cleanDetails($details);

        DB::transaction(function () use ($letter, $details, $letterDate, $userId) {
            self::forgetRelievingCopy($letter);
            DB::table('relieving_letters')->where('id', $letter->id)->update([
                'user_id' => $userId,
                'person_name' => trim(($details['salutation'] ?? '') . ' ' . ($details['name'] ?? '')),
                'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
                'letter_date' => $letterDate ? Carbon::parse($letterDate)->toDateString() : $letter->letter_date,
                'edited_by' => user()?->id,
                'edited_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return DB::table('relieving_letters')->find($letter->id);
    }

    public static function deleteRelieving(object $letter): void
    {
        DB::transaction(function () use ($letter) {
            self::forgetRelievingCopy($letter);

            // its pair (relieving <-> experience) stays, on its own
            if (\Illuminate\Support\Facades\Schema::hasColumn('relieving_letters', 'pair_id')) {
                DB::table('relieving_letters')->where('pair_id', $letter->id)->update(['pair_id' => null]);
            }

            DB::table('relieving_letters')->where('id', $letter->id)->delete();

            // the exit's "... letter issued" goes back to pending when no such letter is left for that exit
            if ($letter->employee_exit_id) {
                $kind = RelievingLetter::kind($letter->kind ?? null);
                $left = DB::table('relieving_letters')->where('employee_exit_id', $letter->employee_exit_id)
                    ->when(\Illuminate\Support\Facades\Schema::hasColumn('relieving_letters', 'kind'), fn ($q) => $q->where('kind', $kind))->exists();

                if (!$left) {
                    DB::table('employee_exit_checklists')->where('exit_id', $letter->employee_exit_id)->where('item_key', $kind . '_letter')
                        ->update(['status' => 'pending', 'completed_by' => null, 'completed_date' => null, 'updated_at' => now()]);
                }
            }
        });
    }

    public static function deletePayslip(int $id, int $companyId): bool
    {
        return (bool) DB::table('generated_payslips')->where('id', $id)->where('company_id', $companyId)->delete();
    }

    /** The offer letter's PDF filed in the employee's documents ("Offer Letter <reference>"). */
    protected static function forgetOfferCopy(object $letter): void
    {
        if ($letter->user_id) {
            EmployeeDocument::where('user_id', $letter->user_id)->where('name', 'Offer Letter ' . $letter->reference_no)->get()->each->delete();
        }
    }

    /** The relieving / experience letter's PDF filed in the employee's documents ("<label> <date> #<id>"). */
    protected static function forgetRelievingCopy(object $letter): void
    {
        if ($letter->user_id) {
            $name = RelievingLetter::label($letter) . ' ' . Carbon::parse($letter->letter_date)->format('d-m-Y') . ' #' . $letter->id;
            EmployeeDocument::where('user_id', $letter->user_id)->where('name', $name)->get()->each->delete();
        }
    }
}
