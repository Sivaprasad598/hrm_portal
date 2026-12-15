{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<source>
    <publisher>{{ $company->company_name }}</publisher>
    <publisherurl>{{ route('careers.index') }}</publisherurl>
@foreach ($positions as $position)
    <job>
        <title>{{ $position->title }}</title>
        <date>{{ $position->created_at->toRfc2822String() }}</date>
        <referencenumber>{{ $position->code }}</referencenumber>
        <url>{{ route('careers.show', $position->code) }}</url>
        <company>{{ $company->company_name }}</company>
        <city>{{ $position->location ?: $position->branch?->branch_name }}</city>
        <country>IN</country>
        <description>{{ preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $position->description ?: $position->title) }}</description>
        <experience>{{ $position->experienceText() }}</experience>
        <jobtype>{{ \App\Models\JobPosition::TYPES[$position->employment_type] ?? '' }}</jobtype>
@if ($setting->careers_show_salary && $position->salaryText())
        <salary>{{ $position->salaryText() }}</salary>
@endif
@if ($position->closing_date)
        <expirationdate>{{ $position->closing_date->toDateString() }}</expirationdate>
@endif
    </job>
@endforeach
</source>
