(function ($) {
    'use strict';

    /**
     * Every command button reads its scope from $(this)'s own
     * data-arnsmtclarc-scope attribute - never a global selector.
     *
     * On success, most commands reload the page and let the server render
     * the real post-action state (Operation Flow badges, hero metrics,
     * Center card button availability all come from State_Manager, which
     * only PHP re-reads correctly). The one exception is
     * run_environment_detection, which writes nothing to the database - the
     * detected profile only exists in the AJAX response, so it needs
     * in-place DOM handling to carry the profile forward to the Confirm
     * button instead of reloading.
     */
    /** Alert close is purely visual - alerts render from real server state, no persisted "dismissed" flag. */
    $(document).on('click', '[data-arnsmtclarc-alert-close]', function () {
        $(this).closest('.arnsmtclarc-alert').fadeOut(150, function () { $(this).remove(); });
    });

    // Every <form> in this plugin only collects field values for a
    // data-arnsmtclarc-command button (see below) - never a real submit.
    $(document).on('submit', 'form', function (e) {
        e.preventDefault();
    });

    var $confirmModal = null;
    function ensureConfirmModal() {
        if ($confirmModal && $confirmModal.length) {
            return $confirmModal;
        }
        $confirmModal = $(
            '<div class="arnsmtclarc-modal-overlay" hidden>' +
                '<div class="arnsmtclarc-modal" role="alertdialog" aria-modal="true">' +
                    '<p class="arnsmtclarc-modal-message"></p>' +
                    '<div class="arnsmtclarc-modal-actions">' +
                        '<button type="button" class="arnsmtclarc-btn is-outline arnsmtclarc-modal-cancel"></button>' +
                        '<button type="button" class="arnsmtclarc-btn is-danger-soft arnsmtclarc-modal-confirm"></button>' +
                    '</div>' +
                '</div>' +
            '</div>'
        ).appendTo('body');
        return $confirmModal;
    }

    function showConfirmModal(message, cancelLabel, confirmLabel, onConfirm) {
        var $modal = ensureConfirmModal();
        $modal.find('.arnsmtclarc-modal-message').text(message);
        $modal.find('.arnsmtclarc-modal-cancel').text(cancelLabel);
        $modal.find('.arnsmtclarc-modal-confirm').text(confirmLabel);
        $modal.removeAttr('hidden');

        function close() {
            $modal.attr('hidden', true);
            $modal.off('click.arnsmtclarcModal keydown.arnsmtclarcModal');
        }

        $modal.on('click.arnsmtclarcModal', function (event) {
            if (event.target === this || $(event.target).hasClass('arnsmtclarc-modal-cancel')) {
                close();
            } else if ($(event.target).hasClass('arnsmtclarc-modal-confirm')) {
                close();
                onConfirm();
            }
        });
        $(document).on('keydown.arnsmtclarcModal', function (event) {
            if (event.key === 'Escape') {
                close();
            }
        });
    }

    function executeCommand($button) {
        var command = $button.data('arnsmtclarc-command');
        var scope = $button.data('arnsmtclarc-scope');
        var originalText = $button.text();

        $button.prop('disabled', true).text(originalText + '…');

        var payload = {
            action: 'arnsmtclarc_dispatch',
            command: command,
            nonce: ARNSMTCLARCAdmin.nonce
        };
        if (typeof scope !== 'undefined') {
            payload.scope = scope;
        }

        // Static extra fields a button already knows (e.g. a backup row's
        // own backup_id), passed as a small JSON blob rather than one
        // bespoke data-* attribute per possible field.
        var extraParams = $button.attr('data-arnsmtclarc-params');
        if (extraParams) {
            try {
                $.extend(payload, JSON.parse(extraParams));
            } catch (e) {
                window.console.error('[Cleanup and Recovery] invalid data-arnsmtclarc-params on button:', extraParams);
            }
        }

        // Form-backed commands (Settings, System Cleanup
        // target picker, Generate Report type, etc.) point at the form/
        // container holding their real input fields via data-arnsmtclarc-form;
        // every named field in it is serialized into the payload. Checkbox
        // fields are ALWAYS included (checked -> '1', unchecked -> '') so
        // the PHP side (which checks "was this key present at all" to tell
        // "left unchanged" apart from "explicitly unchecked") sees a real
        // false instead of silently keeping the old value.
        var formSelector = $button.attr('data-arnsmtclarc-form');
        if (formSelector) {
            var $form = $(formSelector);
            var fieldsByName = {};

            // A name ending in "[]" is a checkbox GROUP (e.g. a
            // group of related checkboxes, name="rules[]") - every box
            // sharing that name collects into one array under the name
            // with "[]" stripped, instead of each box overwriting the last
            // one's value. Initialized to [] first so "nothing checked in
            // this group" still submits an empty array/absent key rather
            // than silently carrying over whatever a stray same-named
            // field happened to leave behind.
            $form.find('[name]').each(function () {
                var name = $(this).attr('name');
                if (name.slice(-2) === '[]') {
                    fieldsByName[name.slice(0, -2)] = [];
                }
            });
            $form.find('[name]').each(function () {
                var $field = $(this);
                var rawName = $field.attr('name');
                var isArrayName = rawName.slice(-2) === '[]';
                var name = isArrayName ? rawName.slice(0, -2) : rawName;

                if ($field.is(':checkbox')) {
                    if (isArrayName) {
                        if ($field.is(':checked')) {
                            fieldsByName[name].push($field.val());
                        }
                    } else {
                        fieldsByName[name] = $field.is(':checked') ? '1' : '';
                    }
                } else if ($field.is(':radio')) {
                    if ($field.is(':checked')) {
                        fieldsByName[name] = $field.val();
                    }
                } else {
                    fieldsByName[name] = $field.val();
                }
            });
            $.extend(payload, fieldsByName);
        }

        if (command === 'confirm_profile') {
            var profile = $button.data('arnsmtclarc-profile');
            if (profile) {
                payload.profile = profile;
            }
        }

        var resultTarget = $button.attr('data-arnsmtclarc-result-target');

        if (command === 'run_scan') {
            runScanBatch($button, scope, originalText);
            return;
        }

        if (command === 'create_backup') {
            runBackupBatch($button, payload.backup_type || 'full', originalText);
            return;
        }

        $.post(ARNSMTCLARCAdmin.ajaxUrl, payload)
            .done(function (response) {
                if (response && response.success) {
                    if (command === 'run_environment_detection') {
                        applyEnvironmentScanResult($button, response.data);
                        $button.prop('disabled', false).text(originalText);
                        return;
                    }
                    if (response.data && response.data.message) {
                        window.console.log('[Cleanup and Recovery]', response.data.message);
                    }
                    /**
                     * Read-only/preview commands (prepare_restore,
                     * refresh_system_health, refresh_backup_intelligence,
                     * preview_config_import,
                     * ...) don't persist anything - a reload would just
                     * discard the response and show the same static page.
                     * A button for one of these points data-arnsmtclarc-
                     * result-target at a container to render the response
                     * into instead of reloading. Everything else (an action
                     * that DID change persisted state) reloads so the page
                     * shows the real post-action server state instead of a
                     * hand-maintained client-side approximation of it.
                     */
                    if (resultTarget) {
                        renderJsonResult(resultTarget, response.data);
                        $button.prop('disabled', false).text(originalText);
                    } else {
                        window.location.reload();
                    }
                } else {
                    window.alert((response && response.data && response.data.message) || 'Cleanup and Recovery: unknown response.');
                    $button.prop('disabled', false).text(originalText);
                }
            })
            .fail(function (xhr) {
                var message = 'Cleanup and Recovery: request failed.';
                if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                    message = xhr.responseJSON.data.message;
                }
                window.alert(message);
                $button.prop('disabled', false).text(originalText);
            });
    }

    $(document).on('click', '[data-arnsmtclarc-command]', function () {
        var $button = $(this);

        if ($button.prop('disabled')) {
            return;
        }

        var confirmMessage = $button.attr('data-arnsmtclarc-confirm');
        if (confirmMessage) {
            showConfirmModal(confirmMessage, ARNSMTCLARCAdmin.i18n.cancel, ARNSMTCLARCAdmin.i18n.continue, function () {
                executeCommand($button);
            });
            return;
        }

        executeCommand($button);
    });

    /**
     * Generic, honest fallback for read-only command results: a formatted
     * JSON dump rather than a hand-built renderer per command. Not pretty,
     * but every field the command actually returned is real and visible -
     * no per-command display logic to drift out of sync with what the PHP
     * side returns.
     */
    function renderJsonResult(targetSelector, data) {
        var $target = $(targetSelector);
        if (!$target.length) {
            return;
        }
        $target.text(JSON.stringify(data, null, 2)).removeAttr('hidden');
    }

    function runScanBatch($button, scope, originalText) {
        updateQueueProgress(0, 'Preparing scan…');

        $.post(ARNSMTCLARCAdmin.ajaxUrl, {
            action: 'arnsmtclarc_dispatch',
            command: 'start_scan_batch',
            nonce: ARNSMTCLARCAdmin.nonce,
            scope: scope
        })
            .done(function (response) {
                if (!response || !response.success) {
                    failBatch($button, originalText, response);
                    return;
                }
                var data = response.data || {};
                if (data.done) {
                    finishBatch();
                    return;
                }
                updateQueueProgress(0, 'Storing results: 0 / ' + data.total_items);
                stepScanBatch($button, data.job_id, originalText);
            })
            .fail(function (xhr) {
                failBatch($button, originalText, xhr.responseJSON);
            });
    }

    function stepScanBatch($button, jobId, originalText) {
        $.post(ARNSMTCLARCAdmin.ajaxUrl, {
            action: 'arnsmtclarc_dispatch',
            command: 'process_scan_batch',
            nonce: ARNSMTCLARCAdmin.nonce,
            job_id: jobId
        })
            .done(function (response) {
                if (!response || !response.success) {
                    failBatch($button, originalText, response);
                    return;
                }
                var data = response.data || {};
                if (data.done) {
                    updateQueueProgress(100, 'Completed');
                    finishBatch();
                    return;
                }
                updateQueueProgress(data.progress, 'Storing results: ' + data.processed + ' / ' + data.total);
                stepScanBatch($button, jobId, originalText);
            })
            .fail(function (xhr) {
                failBatch($button, originalText, xhr.responseJSON);
            });
    }

    function finishBatch() {
        window.location.reload();
    }

    function failBatch($button, originalText, response) {
        var message = (response && response.data && response.data.message) || 'Cleanup and Recovery: scan failed.';
        window.alert(message);
        $button.prop('disabled', false).text(originalText);
        updateQueueProgress(0, 'Failed');
    }

    function runBackupBatch($button, backupType, originalText) {
        updateQueueProgress(0, 'Preparing backup…');

        $.post(ARNSMTCLARCAdmin.ajaxUrl, {
            action: 'arnsmtclarc_dispatch',
            command: 'start_backup_batch',
            nonce: ARNSMTCLARCAdmin.nonce,
            backup_type: backupType
        })
            .done(function (response) {
                if (!response || !response.success) {
                    failBatch($button, originalText, response);
                    return;
                }
                var data = response.data || {};
                if (data.done) {
                    finishBatch($button, null);
                    return;
                }
                updateQueueProgress(0, 'Backing up: 0 / ' + data.total_units);
                stepBackupBatch($button, data.job_id, originalText);
            })
            .fail(function (xhr) {
                failBatch($button, originalText, xhr.responseJSON);
            });
    }

    function stepBackupBatch($button, jobId, originalText) {
        $.post(ARNSMTCLARCAdmin.ajaxUrl, {
            action: 'arnsmtclarc_dispatch',
            command: 'process_backup_batch',
            nonce: ARNSMTCLARCAdmin.nonce,
            job_id: jobId
        })
            .done(function (response) {
                if (!response || !response.success) {
                    failBatch($button, originalText, response);
                    return;
                }
                var data = response.data || {};
                if (data.done) {
                    updateQueueProgress(100, 'Completed');
                    finishBatch($button, null);
                    return;
                }
                updateQueueProgress(data.progress, 'Backing up (' + data.phase + '): ' + data.processed + ' / ' + data.total);
                stepBackupBatch($button, jobId, originalText);
            })
            .fail(function (xhr) {
                failBatch($button, originalText, xhr.responseJSON);
            });
    }

    function updateQueueProgress(percent, statusText) {
        var $progress = $('.arnsmtclarc-queue-progress');
        if (!$progress.length) {
            return;
        }
        percent = Math.max(0, Math.min(100, parseInt(percent, 10) || 0));
        $progress.find('.arnsmtclarc-progress-bar')
            .css('width', percent + '%')
            .toggleClass('is-active', percent > 0 && percent < 100);
        $progress.find('strong').text(percent + '%');
        $progress.find('.arnsmtclarc-queue-status').text(statusText);
    }

    function labelizeProfileValue(value) {
        var text = String(value == null ? '' : value).replace(/_/g, ' ');
        return text.charAt(0).toUpperCase() + text.slice(1);
    }

    function escapeHtml(value) {
        return $('<div>').text(value == null ? '' : value).html();
    }

    function iconStatCardHtml(icon, tone, value, label, sub) {
        var borderColor = tone === 'primary' ? 'var(--arnsmtclarc-primary)' : (tone === 'muted' ? 'var(--arnsmtclarc-border)' : ('var(--arnsmtclarc-' + tone + ')'));
        var iconClass = tone !== 'primary' ? ' is-' + tone : '';
        var iconUrl = (ARNSMTCLARCAdmin.assetsUrl || '') + icon + '.svg';
        return '<div class="arnsmtclarc-module-card arnsmtclarc-module-card-centered" style="border-top:3px solid ' + borderColor + ';">'
            + '<div class="arnsmtclarc-module-card-content">'
            + '<div class="arnsmtclarc-icon-box' + iconClass + '"><img class="arnsmtclarc-icon" src="' + iconUrl + '" alt=""></div>'
            + '<h3 class="arnsmtclarc-module-title">' + escapeHtml(label) + '</h3>'
            + '<div class="arnsmtclarc-module-foot"><strong>' + escapeHtml(value) + '</strong></div>'
            + (sub ? '<p class="arnsmtclarc-module-desc">' + escapeHtml(sub) + '</p>' : '')
            + '</div></div>';
    }

    function renderProfileSummaryHtml(profile) {
        var activeLayers = (profile.active_layers || []).map(labelizeProfileValue);
        var disabledLayers = (profile.disabled_layers || []).map(labelizeProfileValue);
        var protectedData = (profile.protected_data || []).map(labelizeProfileValue);
        var riskTone = { low: 'success', medium: 'warning', high: 'error' }[String(profile.risk_level || '').toLowerCase()] || 'info';

        function badgeList(items, badgeClass) {
            if (!items.length) {
                return '<span class="arnsmtclarc-badge arnsmtclarc-badge-muted">' + ARNSMTCLARCAdmin.i18n.none + '</span>';
            }
            return items.map(function (item) {
                return '<span class="arnsmtclarc-badge arnsmtclarc-badge-' + badgeClass + '">' + escapeHtml(item) + '</span>';
            }).join('');
        }

        var html = '<div class="arnsmtclarc-grid arnsmtclarc-grid-4">'
            + iconStatCardHtml('dashboard', 'info', labelizeProfileValue(profile.site_type || '-'), ARNSMTCLARCAdmin.i18n.siteType)
            + iconStatCardHtml('diagnostics', riskTone, labelizeProfileValue(profile.risk_level || '-'), ARNSMTCLARCAdmin.i18n.riskLevel, profile.risk_score != null ? (profile.risk_score + '/100') : null)
            + iconStatCardHtml('automation', 'info', labelizeProfileValue(profile.batch_profile || '-'), ARNSMTCLARCAdmin.i18n.batchProfile)
            + iconStatCardHtml('settings', 'success', String(activeLayers.length), ARNSMTCLARCAdmin.i18n.activeLayers)
            + '</div>'
            + '<div class="arnsmtclarc-grid arnsmtclarc-grid-2">'
            + '<div class="arnsmtclarc-record-panel"><div class="arnsmtclarc-record-head"><strong>' + ARNSMTCLARCAdmin.i18n.activeLayers + '</strong></div><div class="arnsmtclarc-inline-actions">' + badgeList(activeLayers, 'success') + '</div></div>'
            + '<div class="arnsmtclarc-record-panel"><div class="arnsmtclarc-record-head"><strong>' + ARNSMTCLARCAdmin.i18n.protectedData + '</strong></div><div class="arnsmtclarc-inline-actions">' + badgeList(protectedData, 'muted') + '</div></div>'
            + '</div>';

        if (disabledLayers.length) {
            html += '<div class="arnsmtclarc-alert arnsmtclarc-alert-warning" style="margin-top:16px;"><span><strong>' + ARNSMTCLARCAdmin.i18n.disabledLayers + ':</strong> ' + escapeHtml(disabledLayers.join(', ')) + '</span></div>';
        }

        return html;
    }

    /**
     * THE FIX for the Setup Wizard's Confirm button being permanently
     * disabled: run_environment_detection returns a "profile" - stash it on
     * the Confirm button and enable it so the next click can actually send
     * {command: 'confirm_profile', profile: ...}. This command writes
     * nothing to the database itself, so unlike every other command above
     * it must NOT trigger a page reload - the profile only exists here.
     */
    function applyEnvironmentScanResult($button, data) {
        var $module = $button.closest('.arnsmtclarc-module');

        if (data && data.message) {
            window.console.log('[Cleanup and Recovery]', data.message);
        }

        if (data && data.profile) {
            var $confirmButton = $module.find('[data-arnsmtclarc-command="confirm_profile"]');
            $confirmButton.data('arnsmtclarc-profile', data.profile).prop('disabled', false);

            var $preview = $module.find('[data-arnsmtclarc-field="detected_profile_preview"]');
            if ($preview.length) {
                $preview.html(renderProfileSummaryHtml(data.profile));
            }
        }
    }

})(jQuery);
