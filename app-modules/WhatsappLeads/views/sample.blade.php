@include('crm::partials.styles')
@php $aiOn = $ai->exists && $ai->enabled && $ai->keyFor($ai->provider); @endphp
<div class="crm-panel" id="wa-sample">
    <div class="crm-panel-head"><h4>{{ __t('Try a sample') }}</h4></div>
    <p class="crm-muted">{{ __t('Runs a made-up WhatsApp message through the same steps as a real one: the sender is matched to an employee, the card is read and the lead is added. Nothing is sent on WhatsApp. The lead is real and marked Sample; remove samples from the list when done.') }}</p>

    <form id="wa-sample-form" class="crm-form" enctype="multipart/form-data"
          onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('whatsapp-leads.sample.run') }}', {file: true})">
        @csrf
        <div class="form-group">
            <label>{{ __t('What is sent') }}</label>
            <div class="wa-kinds">
                @foreach (['card' => ['fa-id-card', 'Business card photo'], 'contact' => ['fa-address-book', 'Shared contact'], 'text' => ['fa-comment', 'A text, no card'], 'stranger' => ['fa-user-secret', 'From a number that is not an employee']] as $k => [$icon, $label])
                    <label class="wa-kind"><input type="radio" name="kind" value="{{ $k }}" @checked($k === 'card')><span><i class="fa {{ $icon }}"></i>{{ __t($label) }}</span></label>
                @endforeach
            </div>
        </div>
        <div class="form-group" data-wa-for="card contact text">
            <label for="wa-user">{{ __t('Sent by (the employee whose mobile number it comes from)') }}</label>
            <select name="user_id" id="wa-user" class="form-control select-picker" data-live-search="true" data-size="8">
                @foreach ($staffList as $s)<option value="{{ $s->id }}" @selected($s->id === $me->id)>{{ $s->name }}{{ $s->employee_id ? ' (' . $s->employee_id . ')' : '' }}</option>@endforeach
            </select>
        </div>
        <div data-wa-for="card">
            <div class="form-group">
                <label for="wa-card">{{ __t('Card photo or PDF (optional)') }}</label>
                <input type="file" name="card" id="wa-card" class="form-control" accept="image/jpeg,image/png,image/webp,application/pdf">
                <span class="crm-help">{{ __t('Without a file a sample card is used. With a file, it is attached to the lead.') }}</span>
            </div>
            <label class="d-flex align-items-center mb-2" style="gap: 8px">
                <input type="checkbox" name="use_ai" value="1" @disabled(!$aiOn)> {{ __t('Read my file with the AI (one paid AI call)') }}
            </label>
            <p class="crm-help mb-3">{{ $aiOn ? __t('Unticked, the sample reading is used, so no AI call is made.') : __t('The AI is not set up (Settings → AI Settings), so the sample reading is used.') }}</p>
            <div class="form-group">
                <label for="wa-caption">{{ __t('Caption') }}</label>
                <input type="text" name="caption" id="wa-caption" class="form-control" maxlength="200" placeholder="{{ __t('Met at the site visit (sample)') }}">
            </div>
        </div>
        <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-paper-plane mr-1"></i>{{ __t('Run the sample') }}</button></div>
    </form>
</div>
<style>
    .wa-kinds { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
    .wa-kind { margin: 0; cursor: pointer; }
    .wa-kind input { position: absolute; opacity: 0; }
    .wa-kind span { display: flex; align-items: center; gap: 8px; padding: 10px 12px; border: 1px solid #d0d5dd; border-radius: 10px; font-size: 13px; color: #344054; height: 100%; }
    .wa-kind span i { color: #98a2b3; width: 16px; text-align: center; }
    .wa-kind input:checked + span { border-color: #25d366; background: #f0fdf4; color: #101828; }
    .wa-kind input:checked + span i { color: #16a34a; }
    @media (max-width: 575px) { .wa-kinds { grid-template-columns: 1fr; } }
</style>
<script>
    $(function () {
        var $f = $('#wa-sample-form');
        $f.find('.select-picker').selectpicker();
        var show = function () {
            var kind = $f.find('[name=kind]:checked').val();
            $f.find('[data-wa-for]').each(function () { $(this).toggle(this.getAttribute('data-wa-for').split(' ').indexOf(kind) !== -1); });
        };
        $f.find('[name=kind]').on('change', show);
        show();
    });
</script>
