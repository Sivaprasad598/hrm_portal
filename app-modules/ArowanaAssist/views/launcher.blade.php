{{-- The Executive Dashboard's "Ask Arowana" button: opens the chat drawer of the top bar (arowanaassist::navbar).
     Shown only to people holding Dashboard -> Arowana Assist (Assign Menus). --}}
@if (class_exists(\AppModules\ArowanaAssist\Services\AssistAccess::class) && \AppModules\ArowanaAssist\Services\AssistAccess::allowed())
    <button type="button" class="btn rounded f-14 aa-launch" data-aa-launch><i class="bi bi-stars mr-1"></i>{{ __('Ask Arowana') }}</button>
    <style>
        .aa-launch { background: var(--epic-blue, #cb6b4f); color: #fff !important; border: 0; }
        .aa-launch:hover { filter: brightness(.95); }
    </style>
@endif
