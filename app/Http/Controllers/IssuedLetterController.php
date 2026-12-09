<?php

namespace App\Http\Controllers;

use App\Helper\Reply;
use App\Services\Employee\IssuedLetters;
use App\Services\Employee\OfferLetter;
use App\Services\Employee\RelievingLetter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Issued Letters & Payslips: correct a letter after it was generated (Edit - the Letter Generator form, filled with
 * the letter, saves back onto the same letter, its reference number included), or remove it (Delete). Payslips made
 * in the Letter Generator can be deleted (a new one is made from the generator). Who may: the same people who may
 * generate that kind of letter.
 */
class IssuedLetterController extends LetterGeneratorController
{
    public const TABLES = ['offer' => 'offer_letters', 'relieving' => 'relieving_letters'];

    /** The Letter Generator form, filled with the letter, saving onto it. */
    public function edit(Request $request, string $kind, int $id)
    {
        $letter = $this->letterRow($kind, $id);
        $formType = $kind === 'offer' ? 'offer' : RelievingLetter::kind($letter->kind ?? null);

        // the generator's "start from an issued letter" fills the form with what the letter holds
        $request->merge(['type' => $formType, 'duplicate' => $id]);
        $this->editing = (object) [
            'kind' => $kind, 'id' => $id, 'reference' => $letter->reference_no ?? null,
            'letter_date' => $letter->letter_date, 'user_id' => $letter->user_id,
            'save_url' => route('issued-letters.update', [$kind, $id]),
        ];

        $view = $this->create($request);
        $this->pageTitle = 'Edit ' . ($kind === 'offer' ? 'Offer Letter ' . $letter->reference_no : RelievingLetter::label($letter));
        $view->with('pageTitle', $this->pageTitle)->with('editing', $this->editing);

        // An older letter made from an employee kept no copy of its details: it printed the employee's record, so
        // the form starts from that record.
        if (empty($letter->details) && $letter->user_id) {
            $view->with('details', $kind === 'offer' ? OfferLetter::detailsFor((int) $letter->user_id) : RelievingLetter::detailsFor((int) $letter->user_id));
        }

        return $view;
    }

    public function update(Request $request, string $kind, int $id)
    {
        $letter = $this->letterRow($kind, $id);
        $details = (array) $request->input('d', []);
        $userId = $request->user_id && DB::table('users')->where('id', $request->user_id)->where('company_id', company()->id)->exists()
            ? (int) $request->user_id : null;

        if ($kind === 'offer') {
            if ($problems = OfferLetter::formProblems($details)) {
                return Reply::error(implode(' ', $problems));
            }

            [$saved, $error] = IssuedLetters::updateOffer($letter, $details, (string) $request->reference, $request->letter_date, $userId);

            if (!$saved) {
                return Reply::error($error);
            }

            return Reply::successWithData('Offer letter ' . $saved->reference_no . ' saved.', ['redirect_url' => route('offer-letters.show', $saved->id)]);
        }

        if ($problems = RelievingLetter::formProblems($details)) {
            return Reply::error(implode(' ', $problems));
        }

        $saved = IssuedLetters::updateRelieving($letter, $details, $request->letter_date, $userId);

        return Reply::successWithData(RelievingLetter::label($saved) . ' saved.', ['redirect_url' => route('relieving-letters.show', $saved->id)]);
    }

    public function destroy(string $kind, int $id)
    {
        if ($kind === 'payslip') {
            abort_403(!self::canPayslip());
            abort_if(!IssuedLetters::deletePayslip($id, (int) company()->id), 404);

            return Reply::success('Payslip deleted.');
        }

        $letter = $this->letterRow($kind, $id);

        if ($kind === 'offer') {
            IssuedLetters::deleteOffer($letter);

            return Reply::success('Offer letter ' . $letter->reference_no . ' deleted.');
        }

        IssuedLetters::deleteRelieving($letter);

        return Reply::success(RelievingLetter::label($letter) . ' deleted.');
    }

    protected function letterRow(string $kind, int $id): object
    {
        abort_if(!isset(self::TABLES[$kind]), 404);
        abort_403($kind === 'offer' ? !OfferLetterController::canUse() : !RelievingLetterController::canUse());
        $letter = DB::table(self::TABLES[$kind])->where('id', $id)->where('company_id', company()->id)->first();
        abort_if(!$letter, 404);

        return $letter;
    }
}
