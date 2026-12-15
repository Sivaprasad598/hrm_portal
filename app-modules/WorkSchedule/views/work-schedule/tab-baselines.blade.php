{{-- Schedule -> Baselines: the saved plans, and for the chosen one what moved since: dates, quantities, work added and removed. --}}
@php $dd = fn ($v) => $v ? \Carbon\Carbon::parse($v)->translatedFormat($fmt) : '—'; @endphp
@if ($baselines->isEmpty())
    <div class="pd-card"><div class="ws-empty"><div><i class="fa fa-flag"></i></div>
        <p class="mb-2">No baseline yet. Save the plan when it is agreed (with the client, at kick-off, after a re-plan): every later change to dates, quantities and
            work is then measured against it.</p>
        @if ($canManage)<a href="{{ route('work-schedule.baselines.create', $project->id) }}" class="btn btn-primary openRightModal"><i class="fa fa-flag mr-1"></i>{{ __('Save baseline') }}</a>@endif
    </div></div>
@else
    <div class="row">
        <div class="col-xl-4 mb-3">
            <div class="pd-card">
                <div class="pd-head"><h5><i class="fa fa-flag mr-1"></i>{{ __('Saved plans') }}</h5><span class="pd-count">{{ $baselines->count() }}</span></div>
                @foreach ($baselines as $b)
                    <div class="ws-block">
                        <a href="{{ $tabUrl('baselines', ['baseline' => $b->id]) }}" class="{{ $baseline && $baseline->id === $b->id ? 'font-weight-bold' : '' }} text-dark">
                            @if ($baseline && $baseline->id === $b->id)<i class="fa fa-caret-right mr-1" style="color: #cb6b4f"></i>@endif{{ $b->name }}</a>
                        <small>{{ \Carbon\Carbon::parse($b->created_at)->translatedFormat($fmt) }}{{ $b->by_name ? ' · ' . $b->by_name : '' }} · deadline {{ $dd($b->data['project']['deadline'] ?? null) }}
                            · {{ $b->data['project']['items'] ?? 0 }} pieces of work · {{ $b->data['project']['pct'] ?? 0 }}% done then</small>
                        @if ($canManage)
                            <em><a href="javascript:;" class="text-dark-grey" data-ws-del="{{ route('work-schedule.baselines.destroy', [$project->id, $b->id]) }}" title="{{ __('Delete') }}"><i class="fa fa-trash"></i></a></em>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
        <div class="col-xl-8 mb-3">
            <div class="pd-card mb-3">
                <div class="pd-head"><h5><i class="fa fa-exchange-alt mr-1"></i>{{ __('Since ":v1"', ['v1' => $baseline->name]) }}</h5></div>
                @include('work-schedule.compare-summary')
            </div>

            <div class="pd-card mb-3">
                <div class="pd-head"><h5><i class="fa fa-calendar-alt mr-1"></i>{{ __('Dates and quantities that moved') }}</h5><span class="pd-count">{{ count($compare['moved']) }}</span></div>
                @if ($compare['moved'])
                    <div class="table-responsive">
                        <table class="ws-diff">
                            <thead><tr><th>{{ __('Work') }}</th><th>{{ __('Due then') }}</th><th>{{ __('Due now') }}</th><th class="num">{{ __('Moved') }}</th><th class="num">{{ __('Quantity') }}</th></tr></thead>
                            <tbody>
                                @foreach (array_slice($compare['moved'], 0, 60) as $m)
                                    <tr>
                                        <td><a href="{{ route('tasks.show', $m['id']) }}" class="openRightModal text-dark">{{ \Illuminate\Support\Str::limit($m['name'], 60) }}</a>
                                            <span class="ws-sub"> · {{ __t(\App\Services\Tracker\ProjectTracker::LEVELS[$m['level']][0] ?? __('Task')) }}</span></td>
                                        <td class="text-nowrap">{{ $dd($m['was']) }}</td><td class="text-nowrap">{{ $dd($m['now']) }}</td>
                                        <td class="num">@if ($m['slip'])<span class="{{ $m['slip'] > 0 ? 'ws-later' : 'ws-earlier' }}">{{ $m['slip'] > 0 ? '+' : '' }}{{ $m['slip'] }} d</span>@else<span class="text-dark-grey">{{ $m['was'] xor $m['now'] ? ($m['now'] ? 'dated' : 'undated') : '—' }}</span>@endif</td>
                                        <td class="num">@if ($m['units'])<span class="{{ $m['units'] > 0 ? 'ws-later' : 'ws-earlier' }}">{{ $m['units'] > 0 ? '+' : '−' }}{{ $num(abs($m['units'])) }}</span>@else<span class="text-dark-grey">—</span>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if (count($compare['moved']) > 60)<div class="f-12 text-dark-grey mt-2">{{ __('and :v1 more', ['v1' => count($compare['moved']) - 60]) }}</div>@endif
                @else
                    <div class="pd-clear"><i class="fa fa-check-circle mr-1"></i>{{ __('No due date or quantity moved.') }}</div>
                @endif
            </div>

            <div class="row">
                @foreach ([['added', 'Added since', 'fa-plus', 'Nothing added.'], ['removed', 'Removed since', 'fa-minus', 'Nothing removed.']] as [$key, $title, $icon, $none])
                    <div class="col-md-6 mb-3">
                        <div class="pd-card h-100">
                            <div class="pd-head"><h5><i class="fa {{ $icon }} mr-1"></i>{{ __t($title) }}</h5><span class="pd-count">{{ count($compare[$key]) }}</span></div>
                            @forelse (array_slice($compare[$key], 0, 25) as $w)
                                <div class="ws-block">
                                    @if ($key === 'added')<a href="{{ route('tasks.show', $w['id']) }}" class="openRightModal text-dark">{{ \Illuminate\Support\Str::limit($w['n'], 60) }}</a>
                                    @else<span>{{ \Illuminate\Support\Str::limit($w['n'], 60) }}</span>@endif
                                    <small>{{ __t(\App\Services\Tracker\ProjectTracker::LEVELS[$w['l']][0] ?? __('Task')) }}{{ $w['e'] ? ' · ' . __('due') . ' ' . $dd($w['e']) : '' }}{{ ($w['u'] ?? 0) > 0 ? ' · ' . $num($w['u']) . ' ' . $t['unit'] : '' }}</small>
                                </div>
                            @empty
                                <div class="f-13 text-dark-grey">{{ __t($none) }}</div>
                            @endforelse
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    <script>
        $(function () {
            $('[data-ws-del]').on('click', function () { wsDelete($(this).data('ws-del'), {!! json_encode(__('Delete this baseline? The plan itself is not touched.')) !!}); });
        });
    </script>
@endif
