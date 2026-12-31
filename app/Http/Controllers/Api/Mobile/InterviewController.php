<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Models\RecruitInterview;
use App\Models\RecruitInterviewFeedback;
use App\Models\RecruitRound;
use App\Models\RecruitSetting;
use App\Services\Recruit\CandidateIntake;
use App\Services\Recruit\InterviewScheduler;
use App\Services\Recruit\Pipeline;
use App\Services\Recruit\RecruitAccess;
use App\Services\Recruit\RecruitAutomation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * My Interviews in the app (2026-12-31): the interview rounds this employee sits on as a panel
 * member, the candidate's résumé, and giving the scorecard - the website's rules
 * (RecruitInterviewController::mine / feedbackForm / feedback): a scorecard once the interview has
 * taken place, once per interviewer, not for a test round; the others' scorecards only after giving
 * one's own (or with Recruitment view access). Scheduling and results stay on the website.
 */
class InterviewController extends MobileController
{
    public function index()
    {
        $me = (int) $this->me()->id;
        $all = RecruitInterview::withoutGlobalScopes()->with(['application.candidate', 'application.position', 'feedback'])
            ->where('company_id', $this->me()->company_id)->whereIn('status', ['scheduled', 'completed'])
            ->whereJsonContains('interviewer_ids', $me)->orderBy('starts_at')->get();

        $toDo = fn ($i) => !$i->result && ($i->isTest() ? $i->marks === null : !$i->feedback->contains('user_id', $me))
            && ($i->status === 'completed' || $i->starts_at->isPast());
        $upcoming = fn ($i) => $i->status === 'scheduled' && $i->starts_at->isFuture();

        return $this->ok([
            'to_do' => $all->filter($toDo)->map(fn ($i) => $this->row($i))->values(),
            'upcoming' => $all->filter($upcoming)->map(fn ($i) => $this->row($i))->values(),
            'done' => $all->reject($toDo)->reject($upcoming)->sortByDesc('starts_at')->take(50)->map(fn ($i) => $this->row($i))->values(),
        ]);
    }

    public function show(int $id)
    {
        $i = $this->find($id);
        $me = (int) $this->me()->id;
        $mine = $i->feedback->firstWhere('user_id', $me);
        $isPanel = $i->isInterviewer($me);
        $showOthers = $mine || RecruitAccess::can('view');
        $candidate = $i->application?->candidate;

        return $this->ok($this->row($i) + [
            'notes' => $i->notes,
            'interviewers' => $i->interviewers()->map(fn ($u) => ['id' => (int) $u->id, 'name' => $u->name,
                'scorecard_given' => $i->feedback->contains('user_id', (int) $u->id)])->values(),
            'candidate' => $candidate ? [
                'name' => $candidate->name,
                'current_designation' => $candidate->current_designation,
                'current_company' => $candidate->current_company,
                'total_experience' => $candidate->total_experience,
                'qualification' => $candidate->qualification,
                'skills' => $candidate->skills,
                'resume' => $candidate->resume ? ['name' => $candidate->resume->filename, 'download' => 'GET /interviews/' . $i->id . '/resume/download'] : null,
            ] : null,
            'questions' => $this->questions($i),
            'can_give_scorecard' => $this->canGive($i, $mine !== null),
            'my_scorecard' => $mine ? $this->scorecard($mine) : null,
            'scorecards' => $showOthers ? $i->feedback->where('user_id', '!=', $me)->map(fn ($f) => $this->scorecard($f))->values() : null,
            'recommendations' => collect(RecruitInterviewFeedback::RECOMMENDATIONS)->map(fn ($v, $k) => ['value' => $k, 'label' => $v[0]])->values(),
            'is_panel_member' => $isPanel,
        ]);
    }

    public function feedback(Request $request, int $id, Pipeline $pipeline)
    {
        $interview = $this->find($id);
        $me = $this->me();

        if (!$interview->isInterviewer((int) $me->id)) {
            return $this->fail('Only the interview panel gives a scorecard.', 403);
        }

        if ($interview->isTest()) {
            return $this->fail('This is a test round: the marks are entered on the website.', 422);
        }

        if (in_array($interview->status, ['cancelled', 'proposed', 'no_show'], true) || ($interview->status === 'scheduled' && $interview->starts_at->isFuture())) {
            return $this->fail('The scorecard can be given once the interview has taken place.', 422);
        }

        if (RecruitInterviewFeedback::where('recruit_interview_id', $interview->id)->where('user_id', $me->id)->exists()) {
            return $this->fail('You have already given your scorecard for this interview.', 409);
        }

        $questions = $this->questions($interview);
        $request->validate([
            'ratings' => 'nullable|array',
            'ratings.*' => 'nullable|integer|min:1|max:5',
            'overall' => 'required|integer|min:1|max:5',
            'recommendation' => ['required', Rule::in(array_keys(RecruitInterviewFeedback::RECOMMENDATIONS))],
            'comments' => 'required|string|min:5|max:5000',
        ], ['overall.required' => 'Give an overall rating.', 'recommendation.required' => 'Choose your recommendation.',
            'comments.required' => 'Write a few words on why.']);

        $ratings = [];

        foreach ($questions as $n => $question) {
            if ($value = (int) ($request->input('ratings')[$n] ?? 0)) {
                $ratings[$question] = $value;
            }
        }

        RecruitInterviewFeedback::create([
            'recruit_interview_id' => $interview->id, 'user_id' => $me->id, 'ratings' => $ratings,
            'overall' => (int) $request->overall, 'recommendation' => $request->recommendation, 'comments' => trim($request->comments),
        ]);

        $application = $interview->application;
        $pipeline->log($application->candidate_id, $application->id, 'feedback', $me->name . ' (' . $interview->round . '): '
            . RecruitInterviewFeedback::RECOMMENDATIONS[$request->recommendation][0] . ', ' . (int) $request->overall . '/5 — '
            . mb_substr(trim($request->comments), 0, 500), null, null, $interview->company_id);

        // As the website: the interview has evidently happened; close it if HR has not yet
        if ($interview->status === 'scheduled') {
            app(InterviewScheduler::class)->close($interview, 'completed', 'Closed when the first scorecard came in.');
        }

        app(RecruitAutomation::class)->evaluate($interview);

        return $this->ok(null, 'Thank you - your scorecard is saved.', 201);
    }

    /** The candidate's résumé, for the panel (and Recruitment viewers), as the website's file link allows it. */
    public function resume(int $id)
    {
        $i = $this->find($id);
        $file = $i->application?->candidate?->resume;
        abort_if(!$file, 404);

        $path = $file->localPath();
        abort_unless(is_file($path), 404);

        $name = str_replace(['"', "\r", "\n", '\\'], '', $file->filename ?: basename($path));
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return response()->file($path, [
            'Content-Type' => CandidateIntake::MIME_BY_EXTENSION[$ext] ?? 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    // ------------------------------------------------------------------ helpers

    /** An interview this person is on the panel for (or may view through Recruitment); 404 otherwise. */
    private function find(int $id): RecruitInterview
    {
        $i = RecruitInterview::withoutGlobalScopes()->with(['application.candidate.resume', 'application.position', 'feedback.user'])
            ->where('company_id', $this->me()->company_id)->find($id);

        abort_if(!$i || (!$i->isInterviewer((int) $this->me()->id) && !RecruitAccess::can('view')), 404);

        return $i;
    }

    private function row(RecruitInterview $i): array
    {
        $me = (int) $this->me()->id;

        return [
            'id' => (int) $i->id,
            'round' => $i->round,
            'test_round' => $i->isTest(),
            'candidate_name' => $i->application?->candidate?->name,
            'position' => $i->application?->position?->title,
            'mode' => $i->mode,                           // in_person | phone | video
            'mode_label' => $i->modeLabel(),
            'starts_at' => $this->time($i->starts_at),
            'ends_at' => $this->time($i->endsAt()),
            'duration_minutes' => (int) $i->duration,
            'location' => $i->location,
            'meeting_link' => $i->meeting_link,
            'status' => $i->status,                       // scheduled | completed
            'status_label' => RecruitInterview::STATUSES[$i->status][0] ?? ucfirst((string) $i->status),
            'result' => $i->result,                       // passed | failed | waived | null
            'result_label' => $i->result ? (RecruitInterview::RESULTS[$i->result][0] ?? $i->result) : null,
            'my_scorecard_given' => $i->feedback->contains('user_id', $me),
        ];
    }

    private function canGive(RecruitInterview $i, bool $given): bool
    {
        return $i->isInterviewer((int) $this->me()->id) && !$given && !$i->isTest()
            && !in_array($i->status, ['cancelled', 'proposed', 'no_show'], true)
            && ($i->status === 'completed' || $i->starts_at->isPast());
    }

    private function scorecard(RecruitInterviewFeedback $f): array
    {
        return [
            'by' => $f->user?->name,
            'overall' => (int) $f->overall,
            'recommendation' => $f->recommendation,
            'recommendation_label' => RecruitInterviewFeedback::RECOMMENDATIONS[$f->recommendation][0] ?? $f->recommendation,
            'ratings' => collect((array) $f->ratings)->map(fn ($v, $q) => ['question' => $q, 'rating' => (int) $v])->values(),
            'comments' => $f->comments,
            'at' => $this->time($f->created_at),
        ];
    }

    /** The round's own scorecard questions, else the usual ones (as the website). */
    private function questions(RecruitInterview $i): array
    {
        $own = $i->recruit_round_id ? RecruitRound::withoutGlobalScopes()->find($i->recruit_round_id)?->questionList() : [];

        return array_values($own ?: RecruitSetting::forCompany($i->company_id)->questions());
    }
}
