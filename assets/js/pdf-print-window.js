(function () {
    'use strict';

    var bindPrintWindow = function () {
        var frame = document.getElementById('fb-print-frame');
        var button = document.getElementById('fb-print-button');
        var autoPrintScheduled = false;
        var printFrame = function () {
            try {
                frame.contentWindow.focus();
                frame.contentWindow.print();
            } catch (e) {
                window.print();
            }
        };
        var scheduleAutoPrint = function () {
            if (autoPrintScheduled) {
                return;
            }
            autoPrintScheduled = true;
            window.setTimeout(printFrame, 500);
        };

        button.addEventListener('click', printFrame);
        frame.addEventListener('load', scheduleAutoPrint);
        window.addEventListener('load', scheduleAutoPrint);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindPrintWindow);
    } else {
        bindPrintWindow();
    }
}());
