/* RS Manager: upload the offline map (.pmtiles) in parts, so that it fits under the host's upload limit. */
(function () {
    'use strict';

    var cfg = window.rsmOfflineMapUpload;
    var form = document.querySelector('form[data-rsm-offline-map-form]');
    if (!cfg || !form) {
        return;
    }

    var input = form.querySelector('input[type="file"]');
    var button = form.querySelector('[type="submit"]');

    if (!window.FormData || !window.fetch || !window.Blob || !Blob.prototype.slice) {
        if (button) {
            button.disabled = true;
        }
        return;
    }

    function post(action, fields, blob) {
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
        status.hidden = false;
        text.textContent = cfg.failed + ' ' + error.message;
        status.className = 'rsm-import-progress notice notice-error inline';
        if (button) {
            button.disabled = false;
        }
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (busy) {
            return;
        }

        var file = input && input.files && input.files[0];
        if (!file) {
            fail(new Error(cfg.noFile));
            return;
        }

        busy = true;
        status.className = 'rsm-import-progress';
        if (button) {
            button.disabled = true;
        }

        var uploadId = '';
        var chunkSize = 0;

        show(cfg.uploading.replace('%s', '0%'), 0);

        post('rsm_offline_map_start', { size: String(file.size), name: file.name })
            .then(function (data) {
                uploadId = data.upload_id;
                chunkSize = data.chunk_size;

                function next(offset) {
                    if (offset >= file.size) {
                        return Promise.resolve();
                    }
                    var blob = file.slice(offset, Math.min(file.size, offset + chunkSize));
                    return withRetry(function () {
                        return post('rsm_offline_map_chunk', { upload_id: uploadId, offset: String(offset) }, blob);
                    }, 4).then(function (result) {
                        var received = parseInt(result.received, 10) || 0;
                        var percent = Math.floor((received / file.size) * 100);
                        show(cfg.uploading.replace('%s', percent + '%'), percent);
                        return next(received);
                    });
                }

                return next(0);
            })
            .then(function () {
                show(cfg.checking);
                bar.removeAttribute('value');
                return post('rsm_offline_map_finish', { upload_id: uploadId });
            })
            .then(function (data) {
                window.location.href = data.redirect;
            })
            .catch(fail);
    });
})();
