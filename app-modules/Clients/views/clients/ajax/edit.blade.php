{{-- Edit Client: the shared form (clients/ajax/form, redesigned 2026-12-08) and its save. --}}
@include('clients.ajax.form', ['mode' => 'edit'])

@if (function_exists('sms_setting') && sms_setting()->telegram_status)
    <script src="{{ asset('vendor/jquery/clipboard.min.js') }}"></script>
@endif
<script>
    $(document).ready(function () {
        $('#random_password').click(function () {
            $('#password').val(Math.random().toString(36).substr(2, 8));
        });

        // Sub categories follow the category (the saved one picked on opening)
        function loadSubCategories(categoryId, selectedSubCategoryId) {
            if (!categoryId) {
                $('#sub_category_id').html('<option value="">--</option>').selectpicker('refresh');
                return;
            }
            $.easyAjax({
                url: "{{ route('get_client_sub_categories', ':id') }}".replace(':id', categoryId),
                type: 'GET',
                success: function (response) {
                    if (response.status == 'success') {
                        var options = $.map(response.data, function (value) {
                            return '<option value="' + value.id + '"' + (selectedSubCategoryId && selectedSubCategoryId == value.id ? ' selected' : '') + '>'
                                + $('<div>').text(value.category_name).html() + '</option>';
                        });
                        $('#sub_category_id').html('<option value="">--</option>' + options.join('')).selectpicker('refresh');
                    }
                }
            });
        }
        $('#category_id').change(function () { loadSubCategories($(this).val()); });
        loadSubCategories("{{ $client->clientDetails->category_id }}", "{{ $client->clientDetails->sub_category_id }}");

        $('#save-form').click(function () {
            $.easyAjax({
                url: "{{ route('clients.update', $client->id) }}",
                container: '#save-data-form',
                type: 'POST',
                disableButton: true,
                blockUI: true,
                file: true,
                buttonSelector: '#save-form',
                data: $('#save-data-form').serialize(),
                success: function (response) {
                    if (response.status == 'success') {
                        window.location.href = response.redirectUrl;
                    }
                }
            });
        });

        $('#addClientCategory').click(function () {
            $(MODAL_LG + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_LG, "{{ route('clientCategory.create') }}");
        });
        $('#addClientSubCategory').click(function () {
            $(MODAL_LG + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_LG, "{{ route('clientSubCategory.create') }}");
        });

        <x-forms.custom-field-filejs/>

        init(RIGHT_MODAL);
    });
</script>
