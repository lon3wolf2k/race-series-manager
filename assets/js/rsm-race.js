(function () {
    // Headings come from textContent, which decodes &lt; and friends: escape
    // them again before they are written into the print window as HTML.
    function escapeHtml(text) {
        return String(text).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function openPrintWindow(title, styles, bodyHtml) {
        title = escapeHtml(title);
        var printWindow = window.open('', '', 'width=1100,height=780');
        if (!printWindow) {
            return;
        }

        // Lazy images never load in a window nobody scrolls, so load them all now.
        bodyHtml = bodyHtml.replace(/\sloading=(["'])lazy\1/gi, ' loading="eager"');

        var doc = printWindow.document;
        doc.open();
        doc.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + title + '</title>');
        doc.write('<style>' + styles + '</style>');
        doc.write('</head><body>');
        doc.write('<h1>' + title + '</h1>');
        doc.write(bodyHtml);
        doc.write('</body></html>');
        doc.close();

        var printed = false;
        function doPrint() {
            if (printed) {
                return;
            }
            printed = true;
            printWindow.focus();
            printWindow.print();
        }

        // Print only after every image has loaded (or failed), otherwise the
        // print preview shows empty frames.
        var images = Array.prototype.slice.call(doc.images || []);
        var pending = images.filter(function (img) { return !img.complete; });
        if (!pending.length) {
            setTimeout(doPrint, 50);
            return;
        }

        var left = pending.length;
        function done() {
            left -= 1;
            if (left <= 0) {
                setTimeout(doPrint, 50);
            }
        }
        pending.forEach(function (img) {
            img.addEventListener('load', done);
            img.addEventListener('error', done);
        });
        // Safety net: print anyway after 10 seconds.
        setTimeout(doPrint, 10000);
    }

    function handlePrintClick(event) {
        var trigger = event.target.closest('[data-rsm-print-target],[data-rsm-print-images]');
        if (!trigger) {
            return;
        }

        var titleSelector = trigger.getAttribute('data-rsm-print-title');
        var heading = titleSelector ? document.querySelector(titleSelector) : null;
        var printTitle = heading ? heading.textContent.trim() : document.title;

        var tableSelector = trigger.getAttribute('data-rsm-print-target');
        if (tableSelector) {
            var table = document.querySelector(tableSelector);
            if (!table) {
                return;
            }

            event.preventDefault();

            var tableStyles = '\
                body { font-family: Arial, sans-serif; padding: 24px; color: #111; }\
                h1 { font-size: 20px; margin: 0 0 12px; }\
                table { width: 100%; border-collapse: collapse; font-size: 13px; }\
                th, td { border: 1px solid #d1d5db; padding: 8px 10px; text-align: left; }\
                thead th { background: #f3f4f6; font-weight: 700; text-transform: uppercase; letter-spacing: 0.02em; }\
                @media print { body { padding: 0; } }';

            openPrintWindow(printTitle, tableStyles, table.outerHTML);
            return;
        }

        var imageSelector = trigger.getAttribute('data-rsm-print-images');
        if (imageSelector) {
            var imageContainer = document.querySelector(imageSelector);
            if (!imageContainer) {
                return;
            }

            event.preventDefault();

            var imagesHtml = imageContainer.innerHTML;
            var imageStyles = '\
                @page { size: A4 landscape; margin: 10mm; }\
                * { box-sizing: border-box; }\
                body { font-family: Arial, sans-serif; margin: 0; padding: 16px; color: #111; }\
                h1 { font-size: 18px; margin: 0 0 8px; }\
                h3 { font-size: 13px; margin: 0 0 4px; font-weight: 700; color: #111; }\
                .rsm-print-block { margin: 0 0 10px; text-align: center; page-break-inside: avoid; break-inside: avoid; }\
                .rsm-print-block h3 { text-align: left; }\
                .rsm-print-image { display: block; margin: 0 auto; max-width: 100%; width: auto; height: auto; max-height: 62vh; object-fit: contain; border: 0; border-radius: 0; box-shadow: none; }\
                .rsm-print-block + .rsm-print-block .rsm-print-image { max-height: 24vh; }\
                .rsm-print-block:only-of-type .rsm-print-image { max-height: 88vh; }\
                @media print {\
                    body { padding: 0; }\
                    .rsm-print-image { max-height: 118mm; }\
                    .rsm-print-block + .rsm-print-block .rsm-print-image { max-height: 42mm; }\
                    .rsm-print-block:only-of-type .rsm-print-image { max-height: 170mm; }\
                }';

            openPrintWindow(printTitle, imageStyles, imagesHtml);
        }
    }

    document.addEventListener('click', handlePrintClick);
})();
