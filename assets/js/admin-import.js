(function ($) {
    'use strict';

    /**
     * Config Import needs a real multipart file upload
     * (preview_config_import/apply_config_import read the "config_file" upload) -
     * admin.js's shared command dispatcher intentionally only posts JSON
     * (see its own docblock), so this one real exception gets its own small
     * file instead of teaching the shared dispatcher a FormData branch for a
     * single button.
     */
    $(document).on('click', '#arnsmtclarc-import-preview-btn', function () {
        var $button = $(this);
        var $fileInput = $('#arnsmtclarc-import-file')[0];
        var $result = $('#arnsmtclarc-import-preview-result');
        var $applyRow = $('#arnsmtclarc-import-apply-row');

        if (!$fileInput || !$fileInput.files || !$fileInput.files.length) {
            window.alert('Cleanup and Recovery: choose a config export file first.');
            return;
        }

        var formData = new FormData();
        formData.append('action', 'arnsmtclarc_dispatch');
        formData.append('command', 'preview_config_import');
        formData.append('nonce', ARNSMTCLARCAdmin.nonce);
        formData.append('config_file', $fileInput.files[0]);

        $button.prop('disabled', true).text($button.data('busy-text'));
        $applyRow.attr('hidden', true);

        $.ajax({
            url: ARNSMTCLARCAdmin.ajaxUrl,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false
        }).done(function (response) {
            if (response && response.success) {
                $result.text(JSON.stringify(response.data.preview, null, 2)).removeAttr('hidden');
                $applyRow.removeAttr('hidden');
            } else {
                window.alert((response && response.data && response.data.message) || 'Cleanup and Recovery: could not preview this file.');
            }
        }).fail(function (xhr) {
            var message = 'Cleanup and Recovery: request failed.';
            if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                message = xhr.responseJSON.data.message;
            }
            window.alert(message);
        }).always(function () {
            $button.prop('disabled', false).text($button.data('idle-text'));
        });
    });

    $(document).on('click', '#arnsmtclarc-import-apply-btn', function () {
        var $button = $(this);
        var $fileInput = $('#arnsmtclarc-import-file')[0];
        var $confirm = $('#arnsmtclarc-import-confirm');

        if (!$fileInput || !$fileInput.files || !$fileInput.files.length) {
            window.alert('Cleanup and Recovery: choose a config export file first.');
            return;
        }

        if (!$confirm.is(':checked')) {
            window.alert('Cleanup and Recovery: confirm overwrite before applying the import.');
            return;
        }

        if (!window.confirm('This overwrites current settings and the confirmed environment profile. Continue?')) {
            return;
        }

        var formData = new FormData();
        formData.append('action', 'arnsmtclarc_dispatch');
        formData.append('command', 'apply_config_import');
        formData.append('nonce', ARNSMTCLARCAdmin.nonce);
        formData.append('confirm_overwrite', '1');
        formData.append('config_file', $fileInput.files[0]);

        $button.prop('disabled', true).text($button.data('busy-text'));

        $.ajax({
            url: ARNSMTCLARCAdmin.ajaxUrl,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false
        }).done(function (response) {
            if (response && response.success) {
                window.location.reload();
            } else {
                window.alert((response && response.data && response.data.message) || 'Cleanup and Recovery: import failed.');
                $button.prop('disabled', false).text($button.data('idle-text'));
            }
        }).fail(function (xhr) {
            var message = 'Cleanup and Recovery: request failed.';
            if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                message = xhr.responseJSON.data.message;
            }
            window.alert(message);
            $button.prop('disabled', false).text($button.data('idle-text'));
        });
    });

})(jQuery);
