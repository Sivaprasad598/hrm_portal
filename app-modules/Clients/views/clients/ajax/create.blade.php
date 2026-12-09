{{-- Add Client: the shared form (clients/ajax/form, redesigned 2026-12-08) and its save. --}}
@php
    $addClientNotePermission = user()->permission('add_client_note');
@endphp

@include('clients.ajax.form', ['mode' => 'create'])

@if (function_exists('sms_setting') && sms_setting()->telegram_status)
    <script src="{{ asset('vendor/jquery/clipboard.min.js') }}"></script>
@endif
<script>
    var add_client_note_permission = "{{ $addClientNotePermission }}";

    $(document).ready(function () {
        var withNote = !!document.getElementById('note');
        if (withNote) {
            quillImageLoad('#note');
        }

        function noteToField() {
            if (withNote && document.getElementById('note').children[0]) {
                document.getElementById('note-text').value = document.getElementById('note').children[0].innerHTML;
            }
        }

        $('#category_id').change(function () {
            var categoryId = $(this).val();
            if (categoryId === '') {
                $('#sub_category_id').html('<option value="">--</option>').selectpicker('refresh');
                return;
            }
            $.easyAjax({
                url: "{{ route('get_client_sub_categories', ':id') }}".replace(':id', categoryId),
                type: 'GET',
                success: function (response) {
                    if (response.status == 'success') {
                        var options = $.map(response.data, function (value) { return '<option value="' + value.id + '">' + $('<div>').text(value.category_name).html() + '</option>'; });
                        $('#sub_category_id').html('<option value="">--</option>' + options.join('')).selectpicker('refresh');
                    }
                }
            });
        });

        $('#save-more-client-form').click(function () {
            $('#add_more').val(true);
            noteToField();
            saveClient($('#save-client-data-form').serialize(), "{{ route('clients.store') }}?add_more=true", '#save-more-client-form');
        });

        $('#save-client-form').click(function () {
            noteToField();
            saveClient($('#save-client-data-form').serialize(), "{{ route('clients.store') }}", '#save-client-form');
        });

        function saveClient(data, url, buttonSelector) {
            $.easyAjax({
                url: url,
                container: '#save-client-data-form',
                type: 'POST',
                disableButton: true,
                blockUI: true,
                buttonSelector: buttonSelector,
                file: true,
                data: data,
                success: function (response) {
                    if (response.status == 'success') {
                        if ($(MODAL_XL).hasClass('show')) {
                            $(MODAL_XL).modal('hide');
                            window.location.reload();
                        } else if (typeof response.redirectUrl !== 'undefined') {
                            window.location.href = response.redirectUrl;
                        } else if (response.add_more == true) {
                            if ($.trim($(RIGHT_MODAL_CONTENT).html()).length) {
                                $(RIGHT_MODAL_CONTENT).html(response.html.html);
                            } else {
                                $('.content-wrapper').html(response.html.html);
                                init('.content-wrapper');
                            }
                            $('#add_more').val(false);
                        }

                        if (typeof showTable !== 'undefined' && typeof showTable === 'function') {
                            showTable();
                        }
                    }
                }
            });
        }

        $('#random_password').click(function () {
            $('#password').val(Math.random().toString(36).substr(2, 8));
        });

        $('#addClientCategory').click(function () {
            $(MODAL_LG + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_LG, "{{ route('clientCategory.create') }}");
        });
        $('#addClientSubCategory').click(function () {
            $(MODAL_LG + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_LG, "{{ route('clientSubCategory.create') }}");
        });

        init(RIGHT_MODAL);
    });
</script>
