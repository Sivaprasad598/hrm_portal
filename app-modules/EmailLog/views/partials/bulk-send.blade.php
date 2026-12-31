{{-- "Send email / alert" in the Select action menu of Employees / Clients: opens Admin -> Email Log -> Send with the ticked ones.
     Needs: $table ('#employees-table'), $param ('people' or 'clients'). The option itself is added in the list's select. --}}
<script>
    $(function () {
        $('#quick-action-type').on('change', function () {
            if ($(this).val() !== 'send-email') { return; }
            var ids = $(@json($table) + ' input:checkbox:checked').map(function () { return this.value; }).get()
                .filter(function (v) { return /^\d+$/.test(v); });
            var url = @json(route('email-log.compose')) + (ids.length ? '?' + @json($param) + '=' + ids.join(',') : '');
            $('<a class="openRightModal d-none"></a>').attr('href', url).appendTo('body').trigger('click').remove();
            // back to "Select action" so the menu can be used again
            $(this).val('').selectpicker('refresh').trigger('change');
        });
    });
</script>
