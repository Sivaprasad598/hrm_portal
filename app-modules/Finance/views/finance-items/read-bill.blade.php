{{-- "Fill from a photo of the bill" on the expense form (finance-expenses/form.blade.php). The photo is attached as the bill
     and read by AI (ItemController::readBill); what is found goes into the fields, highlighted, with Undo. Big photos are
     made smaller in the browser before reading. Needs $claim and $e (the expense). --}}
@if (class_exists(\AppModules\CrmAi\Services\Ai::class))
@include('crmai::styles')
@php $rbWhy = \AppModules\Finance\Services\BillReader::why(); @endphp
<div class="cai-box mt-0" id="rb-box">
    <div class="cai-head">
        <i class="fa fa-camera cai-spark"></i>
        <b>{{ __('Fill from a photo of the bill') }}</b>
        @if ($rbWhy)<span class="cai-mode is-plain">{{ __t($rbWhy) }}</span>
        @else<button type="button" class="btn btn-sm cai-btn ml-auto" id="rb-go"><i class="fa fa-camera mr-1"></i>{{ __('Take or choose a photo') }}</button>@endif
    </div>
    @unless ($rbWhy)
        <div class="crm-muted f-12 mt-1" style="color: #667085">{{ __('A photo or PDF of the bill. AI fills the fields and the bill is attached; check them before saving.') }}
            @if (view()->exists('crmai::sample'))@include('crmai::sample', ['sample' => 'bill'])@endif</div>
        <input type="file" id="rb-file" class="d-none" accept="image/jpeg,image/png,image/webp,application/pdf">
        <div class="cai-done" id="rb-done" style="display: none"></div>
    @endunless
</div>
@unless ($rbWhy)
<script>
    $(function () {
        var $form = $('#fx-exp-form'), $bill = $form.find('input[name=bill]'), filled = [], maxMb = {{ \AppModules\Finance\Services\Expenses::MAX_MB }};
        // set when the form opens, not typed: a value read from the bill may replace them
        var start = { purchase_date: $form.find('[name=purchase_date]').val(), paid_mode: $form.find('[name=paid_mode]').val() }, isNew = @json(!$e->id);

        $('#rb-go').on('click', function () { $('#rb-file').val('').trigger('click'); });
        $('#rb-file').on('change', function () {
            var file = this.files[0];
            if (!file) { return; }
            smaller(file, function (small) {
                attach(file.size > maxMb * 1024 * 1024 ? small : file);
                var fd = new FormData();
                fd.append('file', small, small.name || 'bill.jpg');
                fd.append('kind', @json($e->kind));
                caiPost(@json(route('finance.expenses.read-bill')), fd, apply, $('#rb-go'));
            });
        });

        // a phone photo is often over 5 MB: 2000 px is enough to read a bill
        function smaller(file, done) {
            if (file.type === 'application/pdf' || file.size < 1500000) { done(file); return; }
            var img = new Image(), url = URL.createObjectURL(file);
            img.onload = function () {
                var k = Math.min(1, 2000 / Math.max(img.width, img.height)), c = document.createElement('canvas');
                c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
                c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
                URL.revokeObjectURL(url);
                c.toBlob(function (b) { done(b ? new File([b], (file.name || 'bill').replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', 0.85);
            };
            img.onerror = function () { URL.revokeObjectURL(url); done(file); };
            img.src = url;
        }
        function attach(file) {
            try { var d = new DataTransfer(); d.items.add(file instanceof File ? file : new File([file], 'bill.jpg', { type: 'image/jpeg' })); $bill[0].files = d.files; $bill.addClass('cai-hit'); } catch (e) { /* an old browser: the person picks it in the Bill field */ }
        }
        function apply(r) {
            undo();
            $.each(r.fields, function (name, value) {
                var force = isNew && name in start && $form.find('[name="' + name + '"]').val() === start[name];
                if (caiSet($form, name, value, force)) { filled.push(name); }
            });
            var labels = filled.map(function (n) { var $f = $form.find('[name="' + n + '"]').first(), $l = $form.find('label[for="' + $f.attr('id') + '"]').first(); if (!$l.length) { $l = $f.closest('.form-group').find('label').first(); } return $.trim($l.clone().children().remove().end().text()) || n; });
            var $d = $('#rb-done').empty();
            if (filled.length) {
                $d.append('<i class="fa fa-check text-success mr-1"></i>').append(document.createTextNode(r.message + ' (' + filled.length + '): ' + labels.join(', ')))
                    .append($('<a href="javascript:;" class="cai-link"></a>').text({!! json_encode(__('Undo')) !!}).on('click', function () { undo(); $d.text({!! json_encode(__('Undone. The bill stays attached.')) !!}); }));
            } else { $d.text(Object.keys(r.fields).length ? {!! json_encode(__('The fields it found are already filled in.')) !!} : r.message); }
            if (r.note) { $('<div class="mt-1" style="color: #b54708"></div>').text(r.note).prepend('<i class="fa fa-exclamation-triangle mr-1"></i>').appendTo($d); }
            $d.show();
        }
        function undo() {
            filled.forEach(function (n) {
                var $f = $form.find('[name="' + n + '"]');
                $f.val($f.data('caiWas') || '').removeClass('cai-hit');
                if ($f.hasClass('select-picker') || $f.parent().hasClass('bootstrap-select')) { $f.selectpicker('refresh'); $f.closest('.bootstrap-select').removeClass('cai-hit'); }
            });
            filled = [];
        }
    });
</script>
@endunless
@endif
