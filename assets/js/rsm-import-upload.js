/* RS Manager: send a data export in parts, so that it fits under the host's upload limit. */
(function () {
    'use strict';

    var cfg = window.rsmImportUpload;
    if (!cfg || !window.FormData || !window.fetch || !window.Blob || !Blob.prototype.slice) {
        return; // The forms post the whole file as before.
    }

    function format(text, values) {
        var i = 0;
        return String(text).replace(/%(\d+\$)?s/g, function (match, pos) {
            var index = pos ? parseInt(pos, 10) - 1 : i++;
            return values[index] !== undefined ? values[index] : '';
        });
    }

    function post(form, action, fields, blob) {
        var body = new FormData();
        body.append('action', action);
        body.append('_wpnonce', form.querySelector('input[name="_wpnonce"]').value);
        Object.keys(fields).forEach(function (key) {
            body.append(key, fields[key]);
        });
        if (blob) {
            body.append('chunk', blob, 'chunk.bin');
        }

        return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (response) {
                return response.text().then(function (text) {
                    var json = null;
                    try {
                        json = JSON.parse(text);
                    } catch (e) {
                        json = null;
                    }
                    if (json && json.success) {
                        return json.data;
                    }
                    var message = json && json.data && json.data.message ? json.data.message : cfg.network + ' (HTTP ' + response.status + ')';
                    var error = new Error(message);
                    error.fatal = !!json;
                    throw error;
                });
            });
    }

    // Retry a request that failed on the way (not one the site refused).
    function withRetry(run, tries) {
        return run().catch(function (error) {
            if (error.fatal || tries <= 1) {
                throw error;
            }
            return new Promise(function (resolve) {
                setTimeout(resolve, 1500);
            }).then(function () {
                return withRetry(run, tries - 1);
            });
        });
    }

    function setup(form) {
        var input = form.querySelector('input[type="file"][name="rsm_data_import"]');
        if (!input) {
            return;
        }

        var status = document.createElement('div');
        status.className = 'rsm-import-progress';
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        status.hidden = true;
        var bar = document.createElement('progress');
        bar.max = 100;
        bar.value = 0;
        var text = document.createElement('p');
        status.appendChild(bar);
        status.appendChild(text);
        form.appendChild(status);

        var busy = false;

        function show(message, percent) {
            status.hidden = false;
            text.textContent = message;
            if (typeof percent === 'number') {
                bar.value = Math.max(0, Math.min(100, percent));
                bar.hidden = false;
            }
        }

        function fail(error) {
            busy = false;
            bar.hidden = true;
            text.textContent = cfg.failed + ' ' + error.message;
            status.className = 'rsm-import-progress notice notice-error inline';
            Array.prototype.forEach.call(form.querySelectorAll('[type="submit"]'), function (button) {
                button.disabled = false;
            });
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (busy) {
                return;
            }

            var file = input.files && input.files[0];
            if (!file) {
                fail(new Error(cfg.noFile));
                return;
            }

            busy = true;
            status.className = 'rsm-import-progress';
            Array.prototype.forEach.call(form.querySelectorAll('[type="submit"]'), function (button) {
                button.disabled = true;
            });

            var update = form.querySelector('input[name="rsm_import_update"]');
            var updateValue = update && update.checked ? '1' : '';
            var uploadId = '';
            var chunkSize = 0;

            show(format(cfg.uploading, ['0%']), 0);

            post(form, 'rsm_import_start', { size: String(file.size) })
                .then(function (data) {
                    uploadId = data.upload_id;
                    chunkSize = data.chunk_size;

                    function next(offset) {
                        if (offset >= file.size) {
                            return Promise.resolve();
                        }
                        var blob = file.slice(offset, Math.min(file.size, offset + chunkSize));
                        return withRetry(function () {
                            return post(form, 'rsm_import_chunk', { upload_id: uploadId, offset: String(offset) }, blob);
                        }, 4).then(function (result) {
                            var received = parseInt(result.received, 10) || 0;
                            var percent = Math.floor((received / file.size) * 100);
                            show(format(cfg.uploading, [percent + '%']), percent);
                            return next(received);
                        });
                    }

                    return next(0);
                })
                .then(function () {
                    function media(offset) {
                        return withRetry(function () {
                            return post(form, 'rsm_import_media', { upload_id: uploadId, offset: String(offset) });
                        }, 3).then(function (result) {
                            var total = parseInt(result.total, 10) || 0;
                            var done = parseInt(result.offset, 10) || 0;
                            if (!total) {
                                return null;
                            }
                            show(format(cfg.media, [String(done), String(total)]), Math.floor((done / total) * 100));
                            return done < total && done > offset ? media(done) : null;
                        });
                    }

                    return media(0);
                })
                .then(function () {
                    show(cfg.importing, 100);
                    return post(form, 'rsm_import_finish', { upload_id: uploadId, rsm_import_update: updateValue });
                })
                .then(function (data) {
                    // The Settings page shows the outcome. A link that differs only
                    // by its #hash does not load the page, so reload it then.
                    var target = String(data.redirect);
                    var here = window.location.href.split('#')[0];
                    window.location.href = target;
                    if (target.split('#')[0] === here) {
                        window.location.reload();
                    }
                })
                .catch(fail);
        });
    }

    Array.prototype.forEach.call(document.querySelectorAll('form'), setup);
}());
