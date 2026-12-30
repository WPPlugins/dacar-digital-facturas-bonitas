jQuery(function($){
    const uiLabel = (key, fallback) => {
        return window.DacarFBAdminAssets && DacarFBAdminAssets[key] ? DacarFBAdminAssets[key] : fallback;
    };

    const updateLogoWeightAvailability = () => {
        $('[data-fb-logo-weight-fonts]').each(function() {
            const $control = $(this);
            const fonts = JSON.parse($control.attr('data-fb-logo-weight-fonts'));
            const $font = $('[name="dacar_fb_settings[typography][font_family]"]').filter(function() {
                return !this.disabled && (this.type !== 'radio' || this.checked);
            }).first();
            const font = $font.val() || $control.attr('data-fb-logo-weight-font');
            const single = fonts.indexOf(font) !== -1;
            $control.find('[data-fb-logo-weight-choices]').toggleClass('dacar-fb-is-hidden', single);
            $control.find('[data-fb-logo-single-weight]').toggleClass('dacar-fb-is-hidden', !single);
        });
    };
    $(document).on('change', '[name="dacar_fb_settings[typography][font_family]"]', updateLogoWeightAvailability);
    $(document).on('change', '[data-fb-logo-weight-fonts] select', function() {
        // A stored Medium still means 700 in 02; only an explicit choice replaces that preference.
        if (this.value === 'semibold') {
            $(this).find('option:selected').val('bold');
            $(this).val('bold');
        }
    });
    updateLogoWeightAvailability();

    /* ===========================
       PLANTILLAS: MODAL FULLSCREEN
    ============================ */
    const $templateModal = $('#fb-template-modal');
    const $templateImage = $('[data-fb-template-image]');
    const $templateTitle = $('#fb-template-modal-title');
    const $templateActiveBadge = $('[data-fb-template-active]');
    const $templateLockedBadge = $('[data-fb-template-locked]');
    const $templateLockedMsg = $('[data-fb-template-locked-msg]');
    const $templateActivate = $('[data-fb-template-activate]');
    const $templateClose = $('[data-fb-template-close]');
    const $templatesForm = $('#fb-templates-form');

    const formatTemplateLabel = (slug) => {
        if (!slug) {
            return '';
        }
        let label = String(slug).replace(/\.php$/i, '').replace(/-/g, ' ');
        label = label.replace(/\b\w/g, (c) => c.toUpperCase());
        return label;
    };

    const getTemplatePreviewUrl = ($card) => {
        const preview = $card.data('templatePreview');
        if (preview) {
            return preview;
        }
        const slug = $card.data('templateSlug') || '';
        const origin = $card.data('templateOrigin') || $card.data('templateType') || '';
        const $grid = $card.closest('[data-fb-templates-base-url]');
        const baseUrl = $grid.data('fbTemplatesBaseUrl') || '';
        const placeholder = $grid.data('fbTemplatesPlaceholder') || '';
        if (!slug || !origin || !baseUrl) {
            return placeholder;
        }
        return `${baseUrl}${origin}/${slug}-preview.png`;
    };

    const openTemplateModal = ($card) => {
        if (!$templateModal.length || !$card.length) {
            return;
        }

        const slug = $card.data('templateSlug') || $card.find('input[type="radio"]').val() || '';
        const label = $card.data('templateLabel') || formatTemplateLabel(slug);
        const previewUrl = getTemplatePreviewUrl($card);
        const requiredPlan = $card.data('templateRequired') || '';
        const isLocked = $card.hasClass('is-locked') || $card.data('templateLocked') == 1;
        const isActive = $card.hasClass('selected') || $card.find('input[type="radio"]').prop('checked');

        $templateModal.data('templateSlug', slug);
        $templateModal.data('templateLocked', isLocked ? '1' : '0');
        $templateTitle.text(label || '');
        $templateImage.attr('src', previewUrl || '').attr('alt', label || '');

        $templateActiveBadge.toggleClass('dacar-fb-is-hidden', !isActive);
        $templateLockedBadge.toggleClass('dacar-fb-is-hidden', !isLocked);

        if (isLocked) {
            const planText = requiredPlan ? uiLabel('requiredPlanFormat', 'Required plan: %1$s').replace('%1$s', String(requiredPlan)) : uiLabel('requiredPlanLabel', 'Required plan');
            $templateLockedMsg.text(planText).removeClass('dacar-fb-is-hidden');
            $templateActivate.prop('disabled', true);
        } else {
            $templateLockedMsg.text('').addClass('dacar-fb-is-hidden');
            $templateActivate.prop('disabled', false);
        }

        $templateModal.addClass('is-open').attr('aria-hidden', 'false');
        $('body').addClass('fb-template-modal-open');
    };

    const closeTemplateModal = () => {
        if (!$templateModal.length) {
            return;
        }
        $templateModal.removeClass('is-open').attr('aria-hidden', 'true');
        $('body').removeClass('fb-template-modal-open');
    };

    if ($templateModal.length) {
        $(document).on('click', '.fb-template-card', function(e) {
            e.preventDefault();
            openTemplateModal($(this));
        });

        $(document).on('keypress', '.fb-template-card', function(e) {
            if (e.key !== 'Enter' && e.key !== ' ') {
                return;
            }
            e.preventDefault();
            openTemplateModal($(this));
        });

        $templateClose.on('click', function(e) {
            e.preventDefault();
            closeTemplateModal();
        });

        $(document).on('click', '.fb-template-modal__overlay', function() {
            closeTemplateModal();
        });

        $(document).on('keydown', function(e) {
            if (e.key === 'Escape') {
                closeTemplateModal();
            }
        });

        $templateActivate.on('click', function(e) {
            e.preventDefault();
            const slug = $templateModal.data('templateSlug');
            const isLocked = $templateModal.data('templateLocked') === '1';
            if (!slug || isLocked) {
                return;
            }

            const $card = $(`.fb-template-card[data-template-slug="${slug}"]`);
            if (!$card.length) {
                return;
            }

            const $radio = $card.find('input[type="radio"]');
            if ($radio.length) {
                $('.fb-template-card').removeClass('selected is-selected');
                $card.addClass('selected is-selected');
                $radio.prop('checked', true);
            }

            const target = document.querySelector('[data-fb-active-template-label]');
            if (target) {
                const label = $card.data('templateLabel') || formatTemplateLabel(slug);
                target.textContent = label;
            }
            $('[data-fb-active-template-input]').val(slug);

            const $form = $templatesForm.length ? $templatesForm : $card.closest('form');
            if ($form.length) {
                if (visualTier() !== 'free') {
                    const originalLabel = $templateActivate.text();
                    $templateLockedMsg.text('').addClass('dacar-fb-is-hidden');
                    $templateActivate.prop('disabled', true).addClass('is-busy').text(uiLabel("savingDraftLabel", "Saving draft..."));
                    visualPost(DacarFBAdminAssets.visualDraftSaveAction, DacarFBAdminAssets.visualDraftSaveNonce, {
                        template: slug,
                        expected_config_hash: visualHasSavedDraft ? visualDraftBaseHash : visualActiveConfigHash,
                    }).done(function() {
                        try {
                            window.sessionStorage.setItem(premiumPreviewAfterTemplateKey, '1');
                        } catch (error) {
                            // El usuario podrá actualizar manualmente la vista en Diseño.
                        }
                        window.location.reload();
                    }).fail(function(response) {
                        const fallback = uiLabel("templateDraftErrorLabel", "The template could not be kept as a draft.");
                        showVisualFailure(response, $('[data-fb-preview-remote-status]'), fallback);
                        const message = response && response.responseJSON && response.responseJSON.data && response.responseJSON.data.message
                            ? response.responseJSON.data.message
                            : fallback;
                        $templateLockedMsg.text(message).removeClass('dacar-fb-is-hidden');
                    }).always(function() {
                        $templateActivate.prop('disabled', false).removeClass('is-busy').text(originalLabel);
                    });
                    return;
                }

                $form.trigger('submit');
            }
        });
    }

    /* ===========================
       BONITAS: ASSETS VISUALES
    ============================ */
    const openMediaPicker = ({ title, buttonText, onSelect }) => {
        if (!window.wp || !wp.media) {
            return;
        }

        const frame = wp.media({
            title,
            button: { text: buttonText },
            multiple: false,
            library: { type: 'image' },
        });

        frame.on('select', function() {
            const attachment = frame.state().get('selection').first();
            if (!attachment) {
                return;
            }

            const data = attachment.toJSON();
            onSelect({
                id: data.id || 0,
                url: data.url || '',
            });
        });

        frame.open();
    };

    const setAssetStatus = (assetType, status, message) => {
        const $status = $(`[data-fb-asset-status="${assetType}"]`);
        if (!$status.length) {
            return;
        }

        const safeStatus = status || 'not_prepared';
        $status
            .removeClass(function(index, className) {
                return (className.match(/(^|\s)fb-asset-status--\S+/g) || []).join(' ');
            })
            .addClass(`fb-asset-status--${safeStatus}`)
            .attr('data-fb-asset-code', safeStatus);
        $status.find('.fb-asset-status__text').text(message || uiLabel("imagePendingLabel", "The image is waiting to be prepared."));
    };

    const setupImagePicker = ({ uploadSelector, removeSelector, idSelector, urlSelector, previewSelector, title, buttonText, assetType }) => {
        const $upload = $(uploadSelector);
        const $remove = $(removeSelector);
        const $id = $(idSelector);
        const $url = $(urlSelector);
        const $preview = $(previewSelector);
        if (!$upload.length || !$id.length || !$url.length) {
            return;
        }

        const setImage = ({ id, url }) => {
            $id.val(id || 0);
            $url.val(url || '');
            if ($preview.length) {
                $preview.attr('src', url || '').toggleClass('dacar-fb-is-hidden', !url);
            }
            if (assetType) {
                if (id || url) {
                    setAssetStatus(assetType, 'not_prepared', uiLabel("imagePendingLabel", "The image is waiting to be prepared."));
                } else {
                    setAssetStatus(assetType, 'empty', uiLabel("imageEmptyLabel", "No image configured."));
                }
            }
            if (assetType === 'logo_image' || assetType === 'corporate_background') {
                $id.trigger('change');
            }
        };

        $upload.on('click', function(e) {
            e.preventDefault();
            if ($upload.prop('disabled')) {
                return;
            }
            openMediaPicker({
                title,
                buttonText,
                onSelect: setImage,
            });
        });

        $remove.on('click', function(e) {
            e.preventDefault();
            setImage({ id: 0, url: '' });
        });
    };

    setupImagePicker({
        uploadSelector: '.fb-upload-logo',
        removeSelector: '.fb-remove-logo',
        idSelector: '#fb-logo-id',
        urlSelector: '#fb-logo-url',
        previewSelector: '#fb-logo-preview',
        title: uiLabel("selectLogoLabel", "Select logo"),
        buttonText: uiLabel("useLogoLabel", "Use logo"),
        assetType: 'logo_image',
    });

    const $logoModes = $('input[type="radio"][name="dacar_fb_settings[branding][logo_mode]"]');
    const syncLogoPanel = () => {
        if (!$logoModes.length) {
            return;
        }
        const imageSelected = $logoModes.filter(':checked').val() === 'image'
            && !$logoModes.filter('[value="image"]').prop('disabled');
        $('[data-fb-logo-text]').toggleClass('dacar-fb-is-hidden', imageSelected);
        $('[data-fb-logo-uploader]').toggleClass('dacar-fb-is-hidden', !imageSelected);
    };
    $logoModes.on('change.dacarFbLogoMode', syncLogoPanel);
    syncLogoPanel();

    setupImagePicker({
        uploadSelector: '.fb-upload-wm',
        removeSelector: '.fb-remove-wm',
        idSelector: '#fb-wm-id',
        urlSelector: '#fb-wm-url',
        previewSelector: '#fb-wm-preview',
        title: uiLabel("selectWatermarkLabel", "Select watermark"),
        buttonText: uiLabel("useImageLabel", "Use image"),
        assetType: 'watermark_image',
    });

    setupImagePicker({
        uploadSelector: '.fb-upload-corp-bg',
        removeSelector: '.fb-remove-corp-bg',
        idSelector: '#fb-corp-bg-id',
        urlSelector: '#fb-corp-bg-url',
        previewSelector: '#fb-corp-bg-preview',
        title: uiLabel("selectBackgroundLabel", "Select corporate background"),
        buttonText: uiLabel("useBackgroundLabel", "Use background"),
        assetType: 'corporate_background',
    });

    $(document).on('click', '[data-fb-regenerate-assets]', function(e) {
        e.preventDefault();

        if (!window.DacarFBAdminAssets || !DacarFBAdminAssets.ajaxUrl || !DacarFBAdminAssets.regenerateNonce) {
            return;
        }

        const $button = $(this);
        if ($button.prop('disabled') || $button.hasClass('is-busy')) {
            return;
        }

        const $label = $button.find('[data-fb-regenerate-assets-label]');
        const originalLabel = $label.text() || DacarFBAdminAssets.regenerateLabel || "Regenerate images";
        const $message = $('[data-fb-regenerate-assets-message]');

        $button.prop('disabled', true).addClass('is-busy');
        $label.text(DacarFBAdminAssets.regeneratingLabel || "Regenerating...");
        $message.text(DacarFBAdminAssets.regeneratingLabel || "Regenerating...");

        $.post(DacarFBAdminAssets.ajaxUrl, {
            action: DacarFBAdminAssets.regenerateAction || 'dacar_fb_regenerate_bonitas_assets',
            nonce: DacarFBAdminAssets.regenerateNonce,
        }).done(function(response) {
            if (!response || !response.success) {
                const message = response && response.data && response.data.message ? response.data.message : (DacarFBAdminAssets.genericError || "The prepared images could not be regenerated.");
                $message.text(message);
                return;
            }

            const results = response.data && response.data.results ? response.data.results : {};
            Object.keys(results).forEach(function(assetType) {
                const item = results[assetType] || {};
                if (item.status === 'skipped') {
                    return;
                }
                setAssetStatus(assetType, item.status || 'not_prepared', item.message || '');
            });
            $message.text(uiLabel("regenerationDoneLabel", "Regeneration complete. Check the status of each image."));
        }).fail(function() {
            $message.text(DacarFBAdminAssets.genericError || "The prepared images could not be regenerated.");
        }).always(function() {
            $button.prop('disabled', false).removeClass('is-busy');
            $label.text(originalLabel);
        });
    });

    /* ===========================
       BONITAS: PREVIEW REMOTO
    ============================ */
    const forbiddenVisualNameParts = [
        '[numbering]',
        '[license]',
        '[entitlement]',
        '[plan]',
        '[capabilities]',
        '[fiscal_scope]',
        '[series]',
    ];

    const forbiddenVisualResponseKeys = [
        'html',
        'css',
        'php',
        'template_path',
        'prepared_path',
        'original_url',
        'image_path',
        'pdf_path',
        'secret',
        'token',
        'headers',
        'signed_payload',
    ];

    const hasForbiddenVisualResponseKey = (value) => {
        if (!value || typeof value !== 'object') {
            return false;
        }
        return Object.keys(value).some((key) => {
            if (forbiddenVisualResponseKeys.includes(String(key).toLowerCase())) {
                return true;
            }
            return hasForbiddenVisualResponseKey(value[key]);
        });
    };

    const shouldSendVisualField = (field) => {
        if (!field || !field.name || field.disabled) {
            return false;
        }
        if (!field.name.startsWith('dacar_fb_settings[')) {
            return false;
        }
        if ((field.type === 'checkbox' || field.type === 'radio') && !field.checked) {
            return false;
        }
        return !forbiddenVisualNameParts.some((part) => field.name.indexOf(part) !== -1);
    };

    let visualSessionRef = '';
    let visualSessionTemplate = '';
    let visualLocalSubmitting = false;
    const $visualPage = $('.fb-wrap').first();
    let visualBaselineStatus = String($visualPage.attr('data-fb-visual-page-status') || 'unknown_offline');
    let visualActiveConfigHash = String($visualPage.attr('data-fb-visual-page-hash') || '');
    let visualDraftBaseHash = String($visualPage.attr('data-fb-visual-page-draft-base') || '');
    let visualHasSavedDraft = $visualPage.attr('data-fb-visual-page-has-draft') === '1';
    let visualRemoteMissing = visualBaselineStatus === 'remote_missing';
    let visualEditRevision = 0;
    let visualPreviewRevision = -1;
    let visualPreviewSequence = 0;
    let visualPreviewConfigHash = '';

    const visualFieldState = (field) => JSON.stringify([$(field).val(),
        field.type === 'checkbox' || field.type === 'radio' ? field.checked : null]);

    const captureVisualFields = () => {
        const fields = new Map();
        $('#fb-settings-form').find('[name^="dacar_fb_settings["]').each(function() {
            if (!forbiddenVisualNameParts.some((part) => this.name.indexOf(part) !== -1)) {
                fields.set(this, visualFieldState(this));
            }
        });
        return fields;
    };

    const adoptVisualSettings = (settings, submitted) => {
        if (!settings || typeof settings !== 'object' || Array.isArray(settings)) {
            return;
        }
        submitted.forEach(function(state, field) {
            if (visualFieldState(field) !== state) {
                return; // Keep edits made while the save was in flight.
            }
            const value = settings[field.name];
            if (value === null || typeof value === 'object' || typeof value === 'undefined') {
                return;
            }
            if (field.type === 'checkbox') {
                $(field).prop('checked', value === true || value === 1 || value === '1');
            } else if (field.type === 'radio') {
                $(field).prop('checked', String($(field).val()) === String(value));
            } else if (field.type === 'hidden' && Array.from(submitted.keys()).some((other) => other.name === field.name && other.type === 'checkbox')) {
                // The hidden unchecked value must remain zero.
                return;
            } else if (field.name === 'dacar_fb_settings[footer][text]' && value === '' ) {
                return; // Keep the translated default displayed by the existing view.
            } else {
                $(field).val(String(value));
                if (field.hasAttribute('data-fb-opacity-range')) {
                    $(field).closest('.fb-opacity-control').find('[data-fb-opacity-value]').text($(field).val());
                }
            }
        });
        updateLogoWeightAvailability();
    };

    const updateVisualEditorAttributes = (configRef) => {
        $visualPage.attr({
            'data-fb-visual-page-status': visualBaselineStatus,
            'data-fb-visual-page-hash': visualActiveConfigHash,
            'data-fb-visual-page-ref': configRef,
            'data-fb-visual-page-draft-base': visualDraftBaseHash,
            'data-fb-visual-page-has-draft': visualHasSavedDraft ? '1' : '0',
        });
        $('[data-fb-visual-sync-status]').attr({
            'data-fb-visual-config-hash': visualActiveConfigHash,
            'data-fb-visual-config-ref': configRef,
            'data-fb-visual-draft-base': visualDraftBaseHash,
            'data-fb-visual-has-draft': visualHasSavedDraft ? '1' : '0',
        });
    };

    const visualActionsEnabled = () => {
        return !!(window.DacarFBAdminAssets && DacarFBAdminAssets.ajaxUrl && DacarFBAdminAssets.visualActionsEnabled);
    };

    const visualTier = () => {
        return window.DacarFBAdminAssets && DacarFBAdminAssets.visualTier ? String(DacarFBAdminAssets.visualTier) : 'free';
    };

    const visualLabel = (key, fallback) => {
        return window.DacarFBAdminAssets && DacarFBAdminAssets[key] ? DacarFBAdminAssets[key] : fallback;
    };

    const activeVisualTemplate = () => {
        const explicit = $('[data-fb-active-template-input]').val();
        if (explicit) {
            return String(explicit);
        }
        const selected = $('input[name="dacar_fb_settings[active_template]"]:checked').val();
        return selected ? String(selected) : '';
    };

    const appendVisualSettings = (formData, extra) => {
        const $settingsForm = $('#fb-settings-form');
        const $source = $settingsForm.length ? $settingsForm : $('#fb-templates-form');
        $source.find('input[name^="dacar_fb_settings["], select[name^="dacar_fb_settings["], textarea[name^="dacar_fb_settings["]').each(function() {
            if (shouldSendVisualField(this)) {
                formData.append(this.name, $(this).val());
            }
        });

        // An unchecked checkbox has no native form value. Send its explicit
        // false value so merging with the saved design cannot keep it enabled.
        const logoCorporateName = 'dacar_fb_settings[branding][logo_on_corporate_background]';
        const $logoCorporate = $source.find('input[type="checkbox"]').filter(function() {
            return this.name === logoCorporateName;
        }).first();
        if ($logoCorporate.length && !$logoCorporate.prop('disabled')) {
            formData.set(logoCorporateName, $logoCorporate.prop('checked') ? '1' : '0');
        }

        const template = extra && extra.template ? extra.template : activeVisualTemplate();
        if (template) {
            formData.set('dacar_fb_settings[active_template]', template);
        }
    };

    const visualPost = (action, nonce, extra) => {
        const formData = new FormData();
        formData.append('action', action);
        formData.append('nonce', nonce);
        if (extra && extra.session_ref) {
            formData.append('session_ref', extra.session_ref);
        }
        if (extra && Object.prototype.hasOwnProperty.call(extra, 'expected_config_hash')) {
            formData.append('expected_config_hash', String(extra.expected_config_hash || ''));
        }
        if (extra && Object.prototype.hasOwnProperty.call(extra, 'preview_document_type')) {
            formData.append('preview_document_type', String(extra.preview_document_type));
        }
        appendVisualSettings(formData, extra || {});

        return $.ajax({
            url: DacarFBAdminAssets.ajaxUrl,
            method: 'POST',
            timeout: [DacarFBAdminAssets.visualSessionCreateAction, DacarFBAdminAssets.visualSessionPreviewAction].includes(action) ? 90000 : 0,
            data: formData,
            processData: false,
            contentType: false,
        });
    };

    const visualSyncMessages = {
        synced: uiLabel("syncSavedLabel", "Design saved."),
        local_dirty: uiLabel("syncDraftLabel", "Draft pending; the active design has not changed."),
        remote_changed: uiLabel("syncChangedLabel", "The active design no longer matches the draft baseline."),
        remote_saved_local_pending: uiLabel("syncPendingLabel", "Design saved; the local copy still needs confirmation."),
        remote_missing: uiLabel("syncMissingLabel", "There is no active design yet."),
        unknown_offline: uiLabel("syncOfflineLabel", "Active design not verified; your draft is kept."),
        error_visible: uiLabel("syncErrorLabel", "The active design could not be verified or loaded; your draft is kept."),
        checking: uiLabel("syncCheckingLabel", "Checking active design..."),
    };

    const setVisualSyncState = (state) => {
        const safeState = Object.prototype.hasOwnProperty.call(visualSyncMessages, state) ? state : 'error_visible';
        const $sync = $('[data-fb-visual-sync-status]');
        if (!$sync.length) {
            return;
        }
        $sync.attr('data-fb-visual-sync-state', safeState);
        $sync.find('[data-fb-visual-sync-message]').text(visualSyncMessages[safeState]);
        const localDraftStates = ['local_dirty', 'remote_changed', 'remote_missing', 'unknown_offline', 'error_visible'];
        const showLocal = visualTier() !== 'free' && localDraftStates.includes(safeState);
        const showAdopt = visualHasSavedDraft && safeState !== 'remote_saved_local_pending';
        const $editor = $sync.closest('#fb-settings-form');
        $editor.find('[data-fb-visual-local-save]').prop('hidden', !showLocal);
        $editor.find('[data-fb-visual-adopt-remote]').prop('hidden', !showAdopt);
    };

    const visualResponseCode = (response) => {
        return response && response.responseJSON && response.responseJSON.data && response.responseJSON.data.code
            ? String(response.responseJSON.data.code)
            : '';
    };

	const rememberVisualAssetRefs = (data, submitted) => {
		const refs = data && data.asset_refs && typeof data.asset_refs === 'object' ? data.asset_refs : {};
		const hashes = data && data.asset_hashes && typeof data.asset_hashes === 'object' ? data.asset_hashes : {};
		const paths = {
			logo: 'dacar_fb_settings[branding][logo]',
			watermark: 'dacar_fb_settings[watermark][image]',
			corporate_background: 'dacar_fb_settings[corporate_bg_image]',
		};
		const $form = $('#fb-settings-form');
		if (!$form.length) {
			return;
		}
		Object.keys(paths).forEach(function(kind) {
            if (submitted && Array.from(submitted).some(([field, state]) => field.name.startsWith(paths[kind] + '[') && visualFieldState(field) !== state)) {
                return;
            }
			const ref = typeof refs[kind] === 'string' && refs[kind].indexOf('fbasset_') === 0 ? refs[kind] : '';
			if (!ref) {
				return;
			}
			const values = { remote_ref: ref };
			if (typeof hashes[kind] === 'string' && /^sha256:[a-f0-9]{64}$/.test(hashes[kind])) {
				values.remote_sha256 = hashes[kind];
			}
			Object.keys(values).forEach(function(field) {
				const name = paths[kind] + '[' + field + ']';
				let $input = $form.find('input').filter(function() { return this.name === name; });
				if (!$input.length) {
					$input = $('<input>', { type: 'hidden', name: name }).appendTo($form);
				}
				$input.val(values[field]);
			});
		});
	};

    const visualEnsureSession = (template) => {
        const desiredTemplate = template || activeVisualTemplate();
        if (visualSessionRef && (!desiredTemplate || visualSessionTemplate === desiredTemplate)) {
            return $.Deferred().resolve({
                success: true,
                data: {
                    session_ref: visualSessionRef,
                    template_id: visualSessionTemplate,
                },
            }).promise();
        }

        if (!DacarFBAdminAssets.visualSessionCreateAction || !DacarFBAdminAssets.visualSessionCreateNonce) {
            return $.Deferred().reject({ responseJSON: { data: { message: visualLabel('visualErrorLabel', "The Premium visual action could not be completed.") } } }).promise();
        }

        return visualPost(DacarFBAdminAssets.visualSessionCreateAction, DacarFBAdminAssets.visualSessionCreateNonce, { template: desiredTemplate }).then(function(response) {
            const data = response && response.success && response.data && typeof response.data === 'object' ? response.data : null;
            const ref = data && typeof data.session_ref === 'string' ? data.session_ref : '';
            if (ref.indexOf('fbvs_') !== 0 || hasForbiddenVisualResponseKey(data)) {
                visualSessionRef = '';
                visualSessionTemplate = '';
                return $.Deferred().reject(response).promise();
            }

            visualSessionRef = ref;
            visualSessionTemplate = desiredTemplate || data.template_id || '';
            return response;
        });
    };

    const showVisualFailure = (response, $status, fallback) => {
        const message = response && response.responseJSON && response.responseJSON.data && response.responseJSON.data.message
            ? response.responseJSON.data.message
            : fallback;
        if ($status && $status.length) {
            $status.text(message);
        }
    };

    const runPremiumPreview = ($button) => {
        const $preview = $('[data-fb-preview-remote]');
        const $status = $('[data-fb-preview-remote-status]');
        const $paper = $('[data-fb-preview-remote-paper]');
        const $image = $('[data-fb-preview-remote-image]');

        if (!visualActionsEnabled()) {
            $preview.removeClass('is-loading is-ready').addClass('is-error');
            $paper.prop('hidden', true);
            $image.removeAttr('src');
            $status.text(visualLabel('visualErrorLabel', "The Premium visual action could not be completed."));
            return;
        }
        if ($button.prop('disabled') || $button.hasClass('is-busy')) {
            return;
        }

        const originalLabel = $button.text();
        $button.prop('disabled', true).addClass('is-busy').text(visualLabel('visualPreviewLoadingLabel', "Generating Premium preview..."));
        $preview.removeClass('is-ready is-error').addClass('is-loading');
        $status.text(visualLabel('visualPreviewLoadingLabel', "Generating Premium preview..."));

        const previewRevision = visualEditRevision;
        const previewSequence = ++visualPreviewSequence;
        const previewDocumentType = String($button.attr('data-fb-preview-document-type-default') || 'simplified');

        visualEnsureSession(activeVisualTemplate()).then(function() {
            return visualPost(DacarFBAdminAssets.visualSessionPreviewAction, DacarFBAdminAssets.visualSessionPreviewNonce, {
                session_ref: visualSessionRef,
                preview_document_type: previewDocumentType,
            });
        }).done(function(response) {
            if (previewSequence !== visualPreviewSequence) { return; }
            if (previewRevision !== visualEditRevision) {
                $preview.removeClass('is-loading');
                $status.text(visualLabel('visualPreviewRefreshChangesLabel', 'Update the preview to see the saved changes.'));
                return;
            }
            const data = response && response.success && response.data && typeof response.data === 'object' ? response.data : null;
            const imageDataUri = data && typeof data.image_data_uri === 'string' ? data.image_data_uri : '';

            if (!data || hasForbiddenVisualResponseKey(data) || imageDataUri.indexOf('data:image/png;base64,') !== 0) {
                $preview.removeClass('is-loading is-ready').addClass('is-error');
                $paper.prop('hidden', true);
                $image.removeAttr('src');
                $status.text(visualLabel('visualErrorLabel', "The Premium visual action could not be completed."));
                return;
            }

            visualPreviewRevision = previewRevision;
            visualPreviewConfigHash = typeof data.config_hash === 'string' ? data.config_hash : '';
            $image.attr('src', imageDataUri);
			rememberVisualAssetRefs(data);
            $paper.prop('hidden', false);
            $preview.removeClass('is-loading is-error').addClass('is-ready');
            $status.text(visualLabel('visualPreviewReadyLabel', "Premium preview generated."));
        }).fail(function(response) {
            if (previewSequence !== visualPreviewSequence) { return; }
            if (previewRevision !== visualEditRevision) { $preview.removeClass('is-loading'); return; }
            $preview.removeClass('is-loading is-ready').addClass('is-error');
            $paper.prop('hidden', true);
            $image.removeAttr('src');
            showVisualFailure(response, $status, visualLabel('visualErrorLabel', "The Premium visual action could not be completed."));
        }).always(function() {
            $button.prop('disabled', false).removeClass('is-busy').text(originalLabel);
        });
    };

    const premiumPreviewAfterTemplateKey = 'dacarFbPremiumPreviewAfterTemplate';

    $(document).on('click', '[data-fb-visual-preview-all-trigger]', function(e) {
        e.preventDefault();

        const $button = $(this);
        if (visualTier() !== 'free') {
            runPremiumPreview($button);
            return;
        }

        const previewForm = document.getElementById('fb-preview-form');
        if (!previewForm) {
            return;
        }

        if (typeof previewForm.requestSubmit === 'function') {
            previewForm.requestSubmit();
        } else {
            previewForm.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
            previewForm.submit();
        }
    });

    // Enter in a Bonitas field updates the preview instead of implicitly saving.
    $('#fb-settings-form').on('keydown', 'input[name^="dacar_fb_settings["], select[name^="dacar_fb_settings["]', function(e) {
        const key = e.originalEvent || e;
        if (e.key !== 'Enter' || e.ctrlKey || e.altKey || e.metaKey || e.shiftKey
            || key.isComposing || key.keyCode === 229 || e.isDefaultPrevented() || visualTier() === 'free') {
            return;
        }
        const $field = $(this);
        const $form = $(e.delegateTarget);
        const $button = $form.find('[data-fb-visual-preview-all-trigger]').first();
        if (!$button.length || !$button.is(':visible') || $field.is(':disabled, [type="hidden"], [type="file"], [type="submit"], [type="button"], [type="reset"], [type="image"]')
            || $field.closest('[contenteditable]:not([contenteditable="false"]), [role="dialog"]').length) {
            return;
        }
        e.preventDefault();
        if (key.repeat || $button.prop('disabled') || $button.hasClass('is-busy')
            || $form.find('[data-fb-visual-save-trigger]').hasClass('is-busy')) {
            return;
        }
        $button.trigger('click');
    });

    $('#fb-settings-form').on('submit', function(e) {
        if (visualLocalSubmitting || visualTier() === 'free') {
            return;
        }

        e.preventDefault();
        const $button = $('[data-fb-visual-save-trigger]');
        const $status = $('[data-fb-preview-remote-status]');
        const originalLabel = $button.text();

        if (!visualActionsEnabled()) {
            visualBaselineStatus = 'unknown_offline';
            setVisualSyncState('unknown_offline');
            $status.text(uiLabel("designVerifyErrorLabel", "The active design could not be verified. You can keep a local draft."));
            return;
        }
        const maySaveKnown = ['synced', 'local_dirty'].includes(visualBaselineStatus) && /^sha256:[a-f0-9]{64}$/.test(visualActiveConfigHash);
        const mayCreate = visualRemoteMissing && visualActiveConfigHash === '';
        if (!maySaveKnown && !mayCreate) {
            setVisualSyncState(['remote_changed', 'remote_saved_local_pending', 'unknown_offline'].includes(visualBaselineStatus) ? visualBaselineStatus : 'error_visible');
            $status.text(visualBaselineStatus === 'remote_changed'
                ? uiLabel("designChangedLabel", "The active design has changed. Reload it or save this draft locally.")
                : uiLabel("designReferenceMissingLabel", "A confirmed reference is required to save."));
            return;
        }
        const expectedConfigHash = visualHasSavedDraft ? visualDraftBaseHash : (mayCreate ? '' : visualActiveConfigHash);

        $button.prop('disabled', true).addClass('is-busy').text(visualLabel('visualSaveLoadingLabel', "Saving design..."));
        $status.text(visualLabel('visualSaveLoadingLabel', "Saving design..."));

        const submittedFields = captureVisualFields();
        const submittedRevision = visualEditRevision;
        visualPost(DacarFBAdminAssets.visualConfigSaveAction, DacarFBAdminAssets.visualConfigSaveNonce, { expected_config_hash: expectedConfigHash }).done(function(response) {
            const data = response && response.success && response.data && typeof response.data === 'object' ? response.data : null;
            const configHash = data && typeof data.config_hash === 'string' ? data.config_hash : '';
            const configRef = data && typeof data.visual_config_ref === 'string' ? data.visual_config_ref : '';
            if (!data || hasForbiddenVisualResponseKey(data) || !/^sha256:[a-f0-9]{64}$/.test(configHash) || configRef.indexOf('fbvc_') !== 0) {
                setVisualSyncState('error_visible');
                $status.text(visualLabel('visualErrorLabel', "The Premium visual action could not be completed."));
                return;
            }

            visualActiveConfigHash = configHash;
            visualBaselineStatus = data.sync_status === 'synced' ? 'synced' : 'remote_saved_local_pending';
            if (['synced', 'local_dirty'].includes(data.sync_status)) {
                const hasLaterEdits = visualEditRevision !== submittedRevision || Array.from(submittedFields).some(([field, state]) => visualFieldState(field) !== state);
                rememberVisualAssetRefs(data, submittedFields);
                adoptVisualSettings(data.visual_fields, submittedFields);
                visualHasSavedDraft = data.has_draft === true;
                visualDraftBaseHash = visualHasSavedDraft ? String(data.draft_base_hash || '') : configHash;
                visualRemoteMissing = false;
                // A confirmed save can invalidate the previous preview session.
                // Renew it only when the user explicitly requests another preview.
                visualSessionRef = '';
                visualSessionTemplate = '';
                if (hasLaterEdits || visualHasSavedDraft) {
                    visualBaselineStatus = 'local_dirty';
                }
                updateVisualEditorAttributes(configRef);
                setVisualSyncState(visualBaselineStatus);
                const hasImage = !!$('[data-fb-preview-remote-image]').attr('src');
                const previewMatches = hasImage && !hasLaterEdits && visualPreviewRevision === visualEditRevision && visualPreviewConfigHash === configHash;
                const savedLabel = visualLabel('visualSaveReadyLabel', uiLabel("syncSavedLabel", "Design saved."));
                $status.text(hasLaterEdits ? visualSyncMessages.local_dirty : (previewMatches ? savedLabel : savedLabel + ' ' + visualLabel('visualPreviewRefreshChangesLabel', 'Update the preview to see the saved changes.')));
            } else {
                updateVisualEditorAttributes(configRef);
                setVisualSyncState(visualBaselineStatus);
                $status.text(uiLabel("localConfirmationLabel", "Design saved, but the local copy still needs confirmation. Reload to recover without saving again."));
            }
        }).fail(function(response) {
            if (visualResponseCode(response) === 'fb_visual_config_conflict') {
                visualHasSavedDraft = true;
                visualDraftBaseHash = expectedConfigHash;
                visualBaselineStatus = 'remote_changed';
                setVisualSyncState('remote_changed');
            } else {
                setVisualSyncState('error_visible');
            }
            showVisualFailure(response, $status, visualLabel('visualErrorLabel', "The Premium visual action could not be completed."));
        }).always(function() {
            $button.prop('disabled', false).removeClass('is-busy').text(originalLabel);
        });
    });

    $('#fb-settings-form').on('input change', 'input[name^="dacar_fb_settings["], select[name^="dacar_fb_settings["], textarea[name^="dacar_fb_settings["]', function() {
        if (visualLocalSubmitting || visualTier() === 'free') {
            return;
        }
        visualEditRevision++;
        if (['synced', 'local_dirty'].includes(visualBaselineStatus) && /^sha256:[a-f0-9]{64}$/.test(visualActiveConfigHash)) {
            visualBaselineStatus = 'local_dirty';
            setVisualSyncState('local_dirty');
        } else if (visualRemoteMissing && visualBaselineStatus === 'remote_missing') {
            setVisualSyncState('local_dirty');
        } else {
            // Editing a field cannot confirm an unknown, failed or pending base.
            setVisualSyncState(visualBaselineStatus);
        }
    });

    $(document).on('click', '[data-fb-visual-local-save]', function(e) {
        e.preventDefault();
        const form = document.getElementById('fb-settings-form');
        if (!form) {
            return;
        }
        visualLocalSubmitting = true;
        visualPost(DacarFBAdminAssets.visualDraftSaveAction, DacarFBAdminAssets.visualDraftSaveNonce, {
            expected_config_hash: visualHasSavedDraft ? visualDraftBaseHash : visualActiveConfigHash,
        }).done(function() {
            window.location.reload();
        }).fail(function(response) {
            showVisualFailure(response, $('[data-fb-preview-remote-status]'), uiLabel("localDraftErrorLabel", "The local draft could not be saved."));
        }).always(function() {
            visualLocalSubmitting = false;
        });
    });

    $(document).on('click', '[data-fb-visual-adopt-remote]', function(e) {
        e.preventDefault();
        const $button = $(this);
        if (!visualHasSavedDraft || $button.prop('disabled') || !window.confirm(uiLabel("discardDraftConfirmLabel", "Discard the pending draft and load the active design?"))) {
            return;
        }
        $button.prop('disabled', true);
        $.post(DacarFBAdminAssets.ajaxUrl, {
            action: DacarFBAdminAssets.visualDraftDiscardAction,
            nonce: DacarFBAdminAssets.visualDraftDiscardNonce,
        }).done(function(response) {
            if (!response || !response.success) {
                setVisualSyncState('error_visible');
                return;
            }
            window.location.reload();
        }).fail(function() {
            setVisualSyncState('error_visible');
        }).always(function() {
            $button.prop('disabled', false);
        });
    });

    if ($('#fb-settings-form').length && visualTier() !== 'free') {
        setVisualSyncState(visualBaselineStatus);
    }

    // Confirmation precedes loading/disable handlers and covers keyboard submit.
    document.addEventListener('submit', function(e) {
        const button = e.submitter;
        const message = button && button.getAttribute('data-fb-confirm-message');
        if (message && !window.confirm(message)) {
            e.preventDefault();
            e.stopImmediatePropagation();
        }
    }, true);

    $('.fb-pdf-order-form').on('submit', function(e) {
        const $form = $(this);
        const submitter = e.originalEvent && e.originalEvent.submitter ? e.originalEvent.submitter : null;
        const $button = submitter ? $(submitter) : $form.find('button[type="submit"]').first();
        if (!$button.length || $button.prop('disabled')) {
            return;
        }

        const loadingLabel = $button.data('fbLoadingLabel') || uiLabel("loadingLabel", "Loading...");
        const buttonName = $button.attr('name');
        if (buttonName) {
            $form.find('input[type="hidden"][data-fb-submit-proxy="1"]').remove();
            $('<input>', {
                type: 'hidden',
                name: buttonName,
                value: $button.val() || '',
                'data-fb-submit-proxy': '1',
            }).appendTo($form);
        }

        $button.data('fbOriginalLabel', $button.text());
        $button.text(loadingLabel).prop('disabled', true).addClass('is-loading');

        $form.find('button[type="submit"]').not($button).prop('disabled', true);
    });

    $(document)
        .off('click.dacarFbConfirmNavigation', 'a[data-fb-confirm-navigation]')
        .on('click.dacarFbConfirmNavigation', 'a[data-fb-confirm-navigation]', function(e) {
            const message = $(this).attr('data-fb-confirm-message') || '';
            if (!window.confirm(message)) {
                e.preventDefault();
            }
        });

    const $corpEnabled = $('input[type="checkbox"][name="dacar_fb_settings[corporate_bg_enabled]"]');
    const $corpPanel = $('[data-fb-corporate-bg]');
    const $watermarkEnabled = $('input[type="checkbox"][name="dacar_fb_settings[watermark][enabled]"]');
    const syncWatermarkPanel = () => {
        $('[data-fb-wm]').each(function() {
            const $panel = $(this);
            const enabled = $panel.find('input[type="checkbox"][name="dacar_fb_settings[watermark][enabled]"]').prop('checked');
            const type = $panel.find('input[type="radio"][name="dacar_fb_settings[watermark][type]"]:checked').val() || 'text';

            $panel.find('[data-fb-wm-type]').toggleClass('dacar-fb-is-hidden', !enabled);
            $panel.find('[data-fb-wm-text]').toggleClass('dacar-fb-is-hidden', !(enabled && type === 'text'));
            $panel.find('[data-fb-wm-image]').toggleClass('dacar-fb-is-hidden', !(enabled && type === 'image'));
            $panel.find('[data-fb-wm-mode]').toggleClass('dacar-fb-is-hidden', !(enabled && type === 'image'));
            $panel.find('[data-fb-wm-opacity]').toggleClass('dacar-fb-is-hidden', !enabled);
        });
    };
    const syncCorporatePanel = () => {
        if (!$corpEnabled.length || !$corpPanel.length) {
            return;
        }
        $corpPanel.toggleClass('dacar-fb-is-hidden', !$corpEnabled.prop('checked'));
    };

    $corpEnabled.on('change', function() {
        if ($(this).prop('checked')) {
            $watermarkEnabled.prop('checked', false);
        }
        syncCorporatePanel();
        syncWatermarkPanel();
    });
    $watermarkEnabled.on('change', function() {
        if ($(this).prop('checked')) {
            $corpEnabled.prop('checked', false);
            syncCorporatePanel();
        }
        syncWatermarkPanel();
    });
    $('input[type="radio"][name="dacar_fb_settings[watermark][type]"]').on('change', syncWatermarkPanel);
    syncCorporatePanel();
    syncWatermarkPanel();

    $('[data-fb-opacity-range]').each(function() {
        const $range = $(this);
        const $value = $range.closest('.fb-opacity-control').find('[data-fb-opacity-value]');
        const updateOpacityValue = () => {
            $value.text($range.val());
        };
        updateOpacityValue();
        $range.on('input change', updateOpacityValue);
    });

    /* ===========================
       NUMERACION DOCUMENTAL
    ============================ */
    const setupNumberingLine = ({ seriesSelector, lengthSelector, previewSelector, noteSelector, fallback }) => {
        const $series = $(seriesSelector);
        const $length = $(lengthSelector);
        const $preview = $(previewSelector);
        const $note = $(noteSelector);
        if (!$series.length || !$length.length || !$preview.length) {
            return;
        }
        let keepSimpleSelection = false;

        const normalizeLength = () => {
            const raw = parseInt($length.val(), 10);
            if (Number.isNaN(raw)) {
                return 6;
            }
            return Math.max(6, Math.min(12, raw));
        };

        const normalizeSeries = (value) => {
            let series = String(value || '').trim().toUpperCase();
            if (series.endsWith('/')) {
                series = series.slice(0, -1);
            }
            if (!/^[A-Z0-9]{1,7}(?:\/[A-Z0-9]{1,7})?$/.test(series)) {
                return '';
            }
            return `${series}/`;
        };

        const applySeries = (rewrite) => {
            const normalized = normalizeSeries($series.val());
            $series.get(0).setCustomValidity(normalized ? '' : uiLabel("seriesValidationLabel", "Use one or two alphanumeric segments of up to 7 characters."));
            if (rewrite && normalized && $series.val() !== normalized) {
                $series.val(normalized);
            }
            return normalized;
        };

        const updateNumberingPreview = (rewrite) => {
            const maxLength = normalizeLength();
            const currentSeries = applySeries(!!rewrite);

            $length.val(maxLength);
            if (!currentSeries) {
                return;
            }
            $preview.text(`${currentSeries}${String(1).padStart(maxLength, '0')}/${new Date().getFullYear()}`);

            if ($note.length) {
                $note.text(uiLabel('seriesNoteFormat', 'Series %1$s with %2$d numeric digits.').replace('%1$s', String(currentSeries)).replace('%2$d', String(maxLength)));
            }
        };

        updateNumberingPreview(true);
        $series.on('input', function() { updateNumberingPreview(false); });
        $length.on('input change keyup blur click', updateNumberingPreview);
        $series.on('focus', function() {
            const currentValue = String($series.val() || '');
            if (currentValue.length >= 2) {
                this.select();
                keepSimpleSelection = true;
            }
        });
        $series.on('mouseup', function(e) {
            if (keepSimpleSelection) {
                e.preventDefault();
                keepSimpleSelection = false;
            }
        });
        $series.on('blur', function() {
            keepSimpleSelection = false;
            updateNumberingPreview(true);
        });
    };

    setupNumberingLine({
        seriesSelector: 'input[name="dacar_fb_settings[numbering][simplificada][prefix]"]',
        lengthSelector: 'input[name="dacar_fb_settings[numbering][simplificada][padding]"]',
        previewSelector: '.fb-phase-card:eq(0) .fb-numbering-preview__value',
        noteSelector: '.fb-phase-card:eq(0) .fb-numbering-preview__note',
        fallback: 'FS',
    });

    window.DacarFBAdminNumbering = setupNumberingLine;

    const $courtesyConfig = $('[data-fb-courtesy-config]');
    if ($courtesyConfig.length) {
        const $enabled = $('#fb-courtesy-enabled');
        const $fieldset = $courtesyConfig.find('[data-fb-courtesy-fields]');
        const $series = $courtesyConfig.find('[data-fb-courtesy-series]');
        const $padding = $courtesyConfig.find('[data-fb-courtesy-padding]');
        const $preview = $courtesyConfig.find('[data-fb-courtesy-preview]');
        const $badge = $courtesyConfig.find('[data-fb-courtesy-badge]');
        const authority = String($courtesyConfig.attr('data-authority') || 'unavailable');
        const year = String($courtesyConfig.attr('data-year') || new Date().getFullYear());

        const updateCourtesy = (rewrite) => {
            const canEdit = authority === 'premium' && $enabled.prop('checked');
            $fieldset.prop('disabled', !canEdit);
            if ($badge.length) {
                const isActive = $enabled.prop('checked');
                $badge
                    .text(isActive ? $badge.attr('data-active-label') : $badge.attr('data-inactive-label'))
                    .toggleClass('fb-phase-badge--active', isActive)
                    .toggleClass('fb-phase-badge--future', !isActive);
            }
            if (!canEdit || !$series.length || !$padding.length) {
                return;
            }
            let normalizedSeries = String($series.val() || '').trim().toUpperCase();
            if (normalizedSeries.endsWith('/')) {
                normalizedSeries = normalizedSeries.slice(0, -1);
            }
            const validSeries = /^[A-Z0-9]{1,7}(?:\/[A-Z0-9]{1,7})?$/.test(normalizedSeries)
                && !['FSFR', 'DCFR'].includes(normalizedSeries.split('/')[0]);
            $series.get(0).setCustomValidity(validSeries ? '' : uiLabel("seriesValidationLabel", "Use one or two alphanumeric segments of up to 7 characters."));
            const rawPadding = parseInt($padding.val(), 10);
            const normalizedPadding = Number.isNaN(rawPadding) ? 6 : Math.max(6, Math.min(12, rawPadding));
            $padding.val(normalizedPadding);
            if (!validSeries) {
                return;
            }
            if (rewrite) {
                $series.val(`${normalizedSeries}/`);
            }
            $preview.text(`${normalizedSeries}/${String(1).padStart(normalizedPadding, '0')}/${year}`);
        };

        $enabled.on('change', updateCourtesy);
        $series.on('input', function() { updateCourtesy(false); });
        $series.on('blur', function() { updateCourtesy(true); });
        $padding.on('input change blur', updateCourtesy);
        updateCourtesy(true);
    }

    const setupFreeDompdfPreviewScaling = () => {
        const root = document.querySelector('.fb-wrap');
        const papers = document.querySelectorAll('.fb-preview-paper--free-dompdf');
        if (!root || !papers.length || root.dataset.fbDompdfPreviewScalingReady === '1') {
            return;
        }
        root.dataset.fbDompdfPreviewScalingReady = '1';

        let naturalSize = null;
        const getNaturalSize = () => {
            if (naturalSize) {
                return naturalSize;
            }

            const probe = document.createElement('div');
            probe.style.cssText = 'position:absolute;visibility:hidden;pointer-events:none;width:210mm;height:297mm;left:-9999px;top:-9999px;';
            document.body.appendChild(probe);
            naturalSize = {
                width: probe.getBoundingClientRect().width,
                height: probe.getBoundingClientRect().height,
            };
            probe.parentNode.removeChild(probe);
            return naturalSize;
        };

        const updatePaper = (paper) => {
            const iframe = paper.querySelector('iframe');
            if (!iframe) {
                return;
            }

            const size = getNaturalSize();
            const available = paper.clientWidth || paper.getBoundingClientRect().width;
            if (!size.width || !available) {
                return;
            }

            const scale = Math.min(1, available / size.width);
            paper.style.setProperty('--fb-preview-scale', String(scale));
        };

        const updateAll = () => papers.forEach(updatePaper);

        if ('ResizeObserver' in window) {
            const observer = new ResizeObserver((entries) => {
                entries.forEach((entry) => updatePaper(entry.target));
            });
            papers.forEach((paper) => observer.observe(paper));
        }

        updateAll();
        window.addEventListener('load', updateAll);
        window.addEventListener('resize', updateAll);
    };

    const setupPreviewFormClone = () => {
        const previewForm = document.getElementById('fb-preview-form');
        const settingsForm = document.getElementById('fb-settings-form');
        if (!previewForm || !settingsForm || previewForm.dataset.fbSettingsCloneReady === '1') {
            return;
        }
        previewForm.dataset.fbSettingsCloneReady = '1';

        previewForm.addEventListener('submit', () => {
            previewForm.querySelectorAll('[data-fb-preview-clone="1"]').forEach((node) => {
                node.parentNode.removeChild(node);
            });

            settingsForm.querySelectorAll('input[name^="dacar_fb_settings["], select[name^="dacar_fb_settings["], textarea[name^="dacar_fb_settings["]').forEach((field) => {
                if (field.disabled || !field.name) {
                    return;
                }
                if ((field.type === 'checkbox' || field.type === 'radio') && !field.checked) {
                    return;
                }

                const clone = document.createElement('input');
                clone.type = 'hidden';
                clone.name = field.name;
                clone.value = field.value;
                clone.setAttribute('data-fb-preview-clone', '1');
                previewForm.appendChild(clone);
            });
        });
    };

    const setupWatermarkTextNormalization = () => {
        const inputs = Array.from(document.querySelectorAll('input[name="dacar_fb_settings[watermark][text]"]'));
        if (inputs.length === 0) {
            return;
        }

        const normalize = (input) => {
            const normalized = Array.from(String(input.value || '').toLocaleUpperCase('es-ES'))
                .slice(0, 20)
                .join('');
            if (input.value !== normalized) {
                input.value = normalized;
            }
        };

        const normalizeAll = () => inputs.forEach(normalize);

        inputs.forEach((input) => {
            if (input.dataset.dacarFbWatermarkNormalizationReady === '1') {
                return;
            }
            input.dataset.dacarFbWatermarkNormalizationReady = '1';
            input.addEventListener('input', () => normalize(input));
            input.addEventListener('change', () => normalize(input));
        });

        const previewForm = document.getElementById('fb-preview-form');
        if (previewForm && previewForm.dataset.dacarFbWatermarkNormalizationReady !== '1') {
            previewForm.dataset.dacarFbWatermarkNormalizationReady = '1';
            previewForm.addEventListener('submit', normalizeAll);
        }

        normalizeAll();
    };

    setupFreeDompdfPreviewScaling();
    setupWatermarkTextNormalization();
    setupPreviewFormClone();

    try {
        window.sessionStorage.removeItem('dacarFbPremiumPreviewAfterLocal');
        if (window.sessionStorage.getItem(premiumPreviewAfterTemplateKey) === '1') {
            const $button = $('[data-fb-visual-preview-all-trigger]').first();
            if ($button.length && visualTier() !== 'free') {
                window.sessionStorage.removeItem(premiumPreviewAfterTemplateKey);
                window.setTimeout(function() {
                    runPremiumPreview($button);
                }, 0);
            }
        }
    } catch (error) {
        // Sin almacenamiento de sesion queda disponible la actualización manual.
    }

});
