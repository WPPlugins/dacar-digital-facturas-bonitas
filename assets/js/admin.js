jQuery(function($){

$('.fb-pdf-order-form').on('submit', function(e) {
        const $form = $(this);
        const submitter = e.originalEvent && e.originalEvent.submitter ? e.originalEvent.submitter : null;
        const $button = submitter ? $(submitter) : $form.find('button[type="submit"]').first();
        if (!$button.length || $button.prop('disabled')) {
            return;
        }

        const loadingLabel = $button.data('fbLoadingLabel') || $button.text();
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

    const $courtesyConfig = $('[data-fb-courtesy-config]');
    if ($courtesyConfig.length) {
        const $enabled = $('#fb-courtesy-enabled');
        const $badge = $courtesyConfig.find('[data-fb-courtesy-badge]');

        const updateCourtesy = () => {
            if ($badge.length) {
                const isActive = $enabled.prop('checked');
                $badge
                    .text(isActive ? $badge.attr('data-active-label') : $badge.attr('data-inactive-label'))
                    .toggleClass('fb-phase-badge--active', isActive)
                    .toggleClass('fb-phase-badge--future', !isActive);
            }
        };

        $enabled.on('change', updateCourtesy);
        updateCourtesy();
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

    const setupWatermarkUppercase = () => {
        const input = document.getElementById('fb-watermark-text');
        if (!input || input.dataset.fbUppercaseReady === '1') {
            return;
        }
        input.dataset.fbUppercaseReady = '1';

        const normalize = () => {
            const uppercase = String(input.value || '').toLocaleUpperCase('es-ES');
            input.value = Array.from(uppercase).slice(0, 20).join('');
        };

        input.addEventListener('input', normalize);
        input.addEventListener('change', normalize);

        const previewForm = document.getElementById('fb-preview-form');
        if (previewForm) {
            previewForm.addEventListener('submit', normalize);
        }

        normalize();
    };

    setupFreeDompdfPreviewScaling();
    setupWatermarkUppercase();
    setupPreviewFormClone();

});
