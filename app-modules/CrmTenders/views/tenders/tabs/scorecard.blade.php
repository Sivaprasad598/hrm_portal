{{-- Bid / No-Bid scorecard: each criterion 0-5, weighted to 100; shown to the Go/No-Go approver. --}}
@php use AppModules\CrmTenders\Services\Scorecard; $sc = $scorecard; @endphp
@if ($sc['score'] !== null)
    <div class="tn-banner {{ $sc['score'] >= 70 ? 'is-approved' : ($sc['score'] >= 50 ? 'is-pending' : 'is-rejected') }}">
        <b class="f-18">{{ $sc['score'] }} / 100</b><span>{{ __('Recommendation:') }} <b>{{ Scorecard::recommendation($sc['score']) }}</b>
            · by {{ DB::table('users')->where('id', $t->scorecard_by)->value('name') }}, {{ \Carbon\Carbon::parse($t->scorecard_at)->timezone($tz)->translatedFormat('d M Y') }}</span>
    </div>
@else
    <p class="crm-muted">{{ __('Rate the bid before asking for Go/No-Go: management sees the score and the recommendation (70+ Bid, 50-69 Review, below 50 No-Bid).') }}</p>
@endif
@if ($canEdit && Route::has('crm-ai.bid'))@include('crmai::bid', ['t' => $t])@endif
<form id="tn-score" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.tenders.scorecard', $t->id) }}', {panel: '{{ $tabUrl('scorecard') }}'})">
    @csrf
    <fieldset @disabled(!$canEdit)>
        <table class="crm-table mb-3">
            <thead><tr><th>{{ __('Criterion') }}</th><th class="text-center">{{ __('Weight') }}</th><th>{{ __('Rating (0 = poor, 5 = excellent)') }}</th></tr></thead>
            <tbody>
                @foreach (Scorecard::CRITERIA as $k => [$label, $weight, $hint])
                    <tr><td><b>{{ __t($label) }}</b><div class="crm-muted">{{ __t($hint) }}</div></td><td class="text-center">{{ $weight }}</td>
                        <td class="text-nowrap">@for ($i = 0; $i <= 5; $i++)<label class="mr-2 mb-0"><input type="radio" name="rating[{{ $k }}]" value="{{ $i }}" @checked(($sc['ratings'][$k] ?? null) === $i)> {{ $i }}</label>@endfor</td></tr>
                @endforeach
            </tbody>
        </table>
        <div class="form-group"><label for="sc-notes">{{ __('Notes for management') }}</label><textarea name="notes" id="sc-notes" class="form-control" rows="2">{{ $sc['notes'] }}</textarea></div>
        @if ($canEdit)<div class="crm-actions"><button type="submit" class="btn btn-primary">{{ __('Save scorecard') }}</button></div>@endif
    </fieldset>
</form>
