@extends('recruitplus::careers.layout')
@section('title', 'Careers')
@section('description', \Illuminate\Support\Str::limit($setting->careers_intro ?: 'Open positions at ' . $company->company_name, 150))

@section('content')
    <div class="card">
        <h1>Careers</h1>
        <div class="muted pre">{{ $setting->careers_intro ?: 'Open positions at ' . $company->company_name . '.' }}</div>
    </div>
    @forelse ($positions as $position)
        <div class="card job">
            <div>
                <h2><a href="{{ route('careers.show', array_filter(['code' => $position->code, 'src' => $src])) }}">{{ $position->title }}</a></h2>
                <div class="muted">{{ implode(' · ', array_filter([$position->location ?: $position->branch?->branch_name, \App\Models\JobPosition::TYPES[$position->employment_type] ?? null, $position->experienceText()])) }}</div>
            </div>
            <a class="btn" href="{{ route('careers.show', array_filter(['code' => $position->code, 'src' => $src])) }}">View and apply</a>
        </div>
    @empty
        <div class="card muted">There is no open position right now. Please check again later.</div>
    @endforelse
@endsection
