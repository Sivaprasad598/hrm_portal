{{-- The client's feedback page (English, no login). --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
    <title>{{ $p ? 'Your feedback · ' . $company->company_name : 'Link not available' }}</title>
    <style>
        body { margin: 0; background: #f4f5f7; color: #1d2939; font: 15px/1.55 'Segoe UI', Arial, sans-serif; }
        main { max-width: 560px; margin: 6vh auto 40px; padding: 28px 24px; background: #fff; border-radius: 12px; box-sizing: border-box; }
        h1 { margin: 0 0 6px; font-size: 21px; } .muted { color: #667085; } .err { margin: 14px 0 0; padding: 10px 12px; border-radius: 8px; background: #fef3f2; color: #b42318; }
        label.t { display: block; margin: 18px 0 6px; font-weight: 600; font-size: 14px; }
        fieldset { border: 0; padding: 0; margin: 0; } .stars { display: flex; flex-direction: row-reverse; justify-content: flex-end; gap: 4px; }
        .stars input { position: absolute; opacity: 0; } .stars label { font-size: 38px; line-height: 1; color: #d0d5dd; cursor: pointer; padding: 2px; }
        .stars input:checked ~ label, .stars label:hover, .stars label:hover ~ label { color: #f79009; } .stars input:focus-visible + label { outline: 2px solid #175cd3; border-radius: 4px; }
        input[type=text], textarea { width: 100%; box-sizing: border-box; padding: 10px 12px; border: 1px solid #d0d5dd; border-radius: 8px; font: inherit; }
        button { margin-top: 18px; padding: 11px 22px; border: 0; border-radius: 8px; background: #cb6b4f; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        @media (max-width: 600px) { main { margin: 0; min-height: 100vh; border-radius: 0; } }
    </style>
</head>
<body><main>
    @if (!$p)
        <h1>This link is not available</h1><p class="muted">Please contact us for a new one.</p>
    @elseif ($f->rating)
        <h1>Thank you</h1><p class="muted">We have received your feedback on {{ $p->project_name }}.</p>
    @else
        <h1>How did we do?</h1>
        <p class="muted" style="margin: 0">{{ $p->project_name }}{{ $p->project_short_code ? ' (' . $p->project_short_code . ')' : '' }} · {{ $company->company_name }}</p>
        @if ($error)<p class="err" role="alert">{{ $error }}</p>@endif
        <form method="POST" action="{{ route('project-feedback.store', $f->token) }}">
            @csrf
            <fieldset><label class="t" id="rl">Your rating</label>
                <div class="stars" role="radiogroup" aria-labelledby="rl">@for ($i = 5; $i >= 1; $i--)<input type="radio" name="rating" id="r{{ $i }}" value="{{ $i }}" @checked((string) ($old['rating'] ?? '') === (string) $i)><label for="r{{ $i }}" title="{{ $i }} of 5" aria-label="{{ $i }} of 5">&#9733;</label>@endfor</div></fieldset>
            <label class="t" for="cm">Comments</label><textarea id="cm" name="comments" rows="4" maxlength="3000" placeholder="What went well, what could be better">{{ $old['comments'] ?? '' }}</textarea>
            <label class="t" for="gb">Your name</label><input id="gb" type="text" name="given_by" maxlength="120" value="{{ $old['given_by'] ?? '' }}">
            <button type="submit">Send feedback</button>
        </form>
    @endif
</main></body>
</html>
