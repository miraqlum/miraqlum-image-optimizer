(function (window, document, $) {
    'use strict';

    if (!window.MQIO || !MQIO.enabled) {
        return;
    }

    var patchedSettings = [];

    function isPng(file) {
        return !!file && (/\.png$/i.test(file.name || '') || file.type === 'image/png');
    }

    function choosePngMode(files) {
        if (MQIO.pngMode !== 'ask') {
            return;
        }

        var pngs = Array.prototype.filter.call(files || [], isPng);
        if (!pngs.length) {
            return;
        }

        var message = pngs.length === 1
            ? MQIO.askSingle
            : MQIO.askBatch.replace('%d', pngs.length);
        var mode = window.confirm(message) ? 'webp' : 'keep';

        pngs.forEach(function (file) {
            file.__mqioPngMode = mode;
        });
    }

    function setUploadPngMode(uploader, file) {
        if (!uploader || !uploader.settings) {
            return;
        }
        if (!uploader.settings.multipart_params) {
            uploader.settings.multipart_params = {};
        }

        if (MQIO.pngMode === 'ask' && isPng(file)) {
            if (!file.__mqioPngMode) {
                file.__mqioPngMode = window.confirm(MQIO.askSingle) ? 'webp' : 'keep';
            }
            uploader.settings.multipart_params.mqio_png_mode = file.__mqioPngMode;
        } else {
            delete uploader.settings.multipart_params.mqio_png_mode;
        }
    }

    function bindPngHandlers(uploader) {
        if (!uploader || typeof uploader.bind !== 'function' || uploader.__mqioPngBound) {
            return;
        }
        uploader.__mqioPngBound = true;

        uploader.bind('FilesAdded', function (up, files) {
            choosePngMode(files);
        });

        uploader.bind('BeforeUpload', function (up, file) {
            setUploadPngMode(up, file);
        });
    }

    function patchUploaderSettings(settings) {
        if (!settings || typeof settings !== 'object' || patchedSettings.indexOf(settings) !== -1) {
            return;
        }
        patchedSettings.push(settings);

        var originalPreinit = settings.preinit;
        settings.preinit = function (uploader) {
            if (typeof originalPreinit === 'function') {
                originalPreinit(uploader);
            } else if (originalPreinit && typeof originalPreinit === 'object') {
                Object.keys(originalPreinit).forEach(function (eventName) {
                    if (typeof originalPreinit[eventName] === 'function') {
                        uploader.bind(eventName, originalPreinit[eventName]);
                    }
                });
            }

            bindPngHandlers(uploader);
        };
    }

    function patchWordPressUploaders() {
        // Classic Media -> Add New uploader (plupload-handlers.js).
        if (window.wpUploaderInit) {
            patchUploaderSettings(window.wpUploaderInit);
        }

        // wp.Uploader / media modal uploaders use these defaults.
        if (window._wpPluploadSettings && window._wpPluploadSettings.defaults) {
            patchUploaderSettings(window._wpPluploadSettings.defaults);
        }
    }

    // Patch before WordPress creates uploaders on DOM ready, then repeat on ready
    // for admin screens that expose their uploader settings later in page setup.
    patchWordPressUploaders();
    $(patchWordPressUploaders);

    // The settings page preview is deliberately simple and does not attempt
    // to reproduce WordPress' full sanitize_file_name() implementation.
    $(function () {
        var $input = $('#mqio-suffix');
        var $preview = $('#mqio-suffix-preview');
        if ($input.length && $preview.length) {
            $input.on('input', function () {
                var v = String($input.val() || '')
                    .toLowerCase()
                    .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                    .replace(/[^a-z0-9]+/g, '-')
                    .replace(/^-+|-+$/g, '');
                $preview.text(v || '');
            });
        }
    });
})(window, document, jQuery);
