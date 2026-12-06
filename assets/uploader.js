/*!
 * FileHost.net upload widget. Lets visitors of your site upload videos straight to your FileHost.net
 * account, without your API key ever reaching the browser.
 *
 * 1. On your server, get a browser upload token with your key (it expires, default 1 hour):
 *      GET https://filehost.net/api/upload/token?key=YOUR_API_KEY[&fld_id=FOLDER][&ttl=3600]
 *    and return its "result" object (or the whole answer) as JSON from an address of your site.
 * 2. On your page:
 *      <div data-filehost-uploader data-token-url="/filehost-token.php"></div>
 *      <script src="https://filehost.net/assets/js/filehost-uploader.js" defer></script>
 *    Finished uploads fire a "filehost:uploaded" event on that element: event.detail = {code, watch_url, embed_url}.
 * Or from your own code: FileHostUploader.upload(file, {token, uploadUrl, onProgress}).then(function (video) {...}).
 */
(function (root) {
    'use strict';

    var PARALLEL = 3;
    var RETRIES = 6;

    function request(method, url, token, body, headers) {
        return new Promise(function (resolve, reject) {
            var xhr = new XMLHttpRequest();
            xhr.open(method, url);
            xhr.setRequestHeader('Accept', 'application/json');

            if (token) {
                xhr.setRequestHeader('X-FileHost-Upload-Token', token);
            }

            Object.keys(headers || {}).forEach(function (name) { xhr.setRequestHeader(name, headers[name]); });
            xhr.onload = function () {
                var json = {};

                try { json = JSON.parse(xhr.responseText) || {}; } catch (e) { /* not JSON */ }

                resolve({ status: xhr.status, json: json });
            };
            xhr.onerror = function () { resolve({ status: 0, json: {} }); };
            xhr.onabort = function () { reject(new Error('aborted')); };
            xhr.send(body === undefined ? null : body);
        });
    }

    function retryable(status) {
        return status === 0 || status === 408 || status === 429 || (status >= 500 && status !== 507);
    }

    function wait(ms) {
        return new Promise(function (resolve) { setTimeout(resolve, ms); });
    }

    function fail(res, fallback) {
        return new Error((res && res.json && (res.json.message || res.json.msg)) || fallback || 'Upload failed.');
    }

    /**
     * Uploads one file. options: token (required), uploadUrl (from the token answer), title,
     * onProgress(sentBytes, totalBytes). Resolves {code, watch_url, embed_url}.
     */
    function upload(file, options) {
        options = options || {};
        var token = options.token;
        var base = String(options.uploadUrl || 'https://filehost.net/api/uploads/chunked').replace(/\/+$/, '');
        var origin = base.replace(/^(https?:\/\/[^/]+).*$/, '$1');
        var total = file.size;
        var sent = {};

        if (!token) {
            return Promise.reject(new Error('Missing upload token.'));
        }

        function progress() {
            if (options.onProgress) {
                var done = 0;
                Object.keys(sent).forEach(function (k) { done += sent[k]; });
                options.onProgress(Math.min(done, total), total);
            }
        }

        return request('POST', base, token, JSON.stringify({ name: file.name, size: total, modified: file.lastModified || 0, title: options.title || '' }), { 'Content-Type': 'application/json' }).then(function (start) {
            var up = start.json;

            if ((start.status !== 200 && start.status !== 201) || up.status !== 'ok') {
                throw fail(start, 'The upload could not start.');
            }

            function sendChunk(index, attempt) {
                var from = index * up.chunk_bytes;
                var part = file.slice(from, Math.min(total, from + up.chunk_bytes));
                var direct = up.chunk_url && up.chunk_token;
                var url = direct ? up.chunk_url + index : base + '/' + up.upload_id + '/' + index;
                var headers = { 'Content-Type': 'application/octet-stream' };

                if (direct) {
                    headers['X-Upload-Token'] = up.chunk_token;
                }

                return request('POST', url, direct ? null : token, part, headers).then(function (res) {
                    if (res.status === 200) {
                        sent[index] = part.size;
                        progress();
                        return;
                    }

                    if (retryable(res.status) && attempt < RETRIES) {
                        return wait(Math.min(30000, 1000 * Math.pow(2, attempt))).then(function () { return sendChunk(index, attempt + 1); });
                    }

                    throw fail(res);
                });
            }

            function pool(indexes) {
                var queue = indexes.slice();
                var workers = [];

                function next() {
                    return queue.length ? sendChunk(queue.shift(), 0).then(next) : Promise.resolve();
                }

                for (var i = 0; i < Math.min(PARALLEL, queue.length); i++) {
                    workers.push(next());
                }

                return Promise.all(workers);
            }

            function complete(round) {
                return request('POST', base + '/' + up.upload_id + '/complete', token).then(function (res) {
                    if ((res.status === 200 || res.status === 201) && res.json.status === 'ok') {
                        var code = res.json.code || (res.json.video && res.json.video.public_id) || (res.json.file && res.json.file.id) || '';

                        if (options.onProgress) {
                            options.onProgress(total, total);
                        }

                        return {
                            code: code,
                            watch_url: (res.json.video && res.json.video.watch_url) || origin + '/v/' + code,
                            embed_url: (res.json.video && res.json.video.embed_url) || origin + '/e/' + code
                        };
                    }

                    if (res.status === 409 && res.json.missing && res.json.missing.length && round < 3) {
                        return pool(res.json.missing).then(function () { return complete(round + 1); });
                    }

                    throw fail(res);
                });
            }

            return pool(up.missing || []).then(function () { return complete(0); });
        });
    }

    /* ---- Drop-in element ---- */

    var CSS = '.fhu{border:1px dashed #5b6070;border-radius:4px;padding:20px;text-align:center;font:14px/1.4 system-ui,sans-serif;color:inherit;cursor:pointer}'
        + '.fhu.is-over{border-color:#4a7dff;background:rgba(74,125,255,.08)}.fhu input{display:none}.fhu__list{margin-top:10px;text-align:left}'
        + '.fhu__item{margin-top:8px}.fhu__bar{height:6px;border-radius:4px;background:rgba(127,127,127,.25);overflow:hidden;margin-top:4px}'
        + '.fhu__bar i{display:block;height:100%;width:0;background:#4a7dff}.fhu__item.is-error{color:#e5534b}.fhu__item a{color:#4a7dff}';

    function getToken(url) {
        return fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function (r) {
            return r.json();
        }).then(function (json) {
            var data = json && json.result ? json.result : json;

            if (!data || !data.token) {
                throw new Error('No upload token.');
            }

            return data;
        });
    }

    function mount(el) {
        if (el.getAttribute('data-filehost-ready')) {
            return;
        }

        el.setAttribute('data-filehost-ready', '1');

        if (!document.getElementById('fhu-css')) {
            var style = document.createElement('style');
            style.id = 'fhu-css';
            style.textContent = CSS;
            document.head.appendChild(style);
        }

        var zone = document.createElement('label');
        zone.className = 'fhu';
        zone.innerHTML = '<input type="file" accept="video/*" multiple><span class="fhu__label"></span><div class="fhu__list"></div>';
        zone.querySelector('.fhu__label').textContent = el.getAttribute('data-label') || 'Drop videos here or click to choose';
        el.appendChild(zone);
        var input = zone.querySelector('input');
        var list = zone.querySelector('.fhu__list');

        function start(files) {
            Array.prototype.forEach.call(files, function (file) {
                var item = document.createElement('div');
                item.className = 'fhu__item';
                item.innerHTML = '<span class="fhu__name"></span><div class="fhu__bar"><i></i></div>';
                item.querySelector('.fhu__name').textContent = file.name;
                list.appendChild(item);
                var bar = item.querySelector('i');

                getToken(el.getAttribute('data-token-url')).then(function (data) {
                    return upload(file, {
                        token: data.token,
                        uploadUrl: data.upload_url,
                        onProgress: function (done, all) { bar.style.width = (all ? Math.round(done * 100 / all) : 0) + '%'; }
                    });
                }).then(function (video) {
                    var link = document.createElement('a');
                    link.href = video.watch_url;
                    link.target = '_blank';
                    link.rel = 'noopener';
                    link.textContent = file.name;
                    item.querySelector('.fhu__name').replaceChildren(link);
                    el.dispatchEvent(new CustomEvent('filehost:uploaded', { bubbles: true, detail: video }));
                }).catch(function (error) {
                    item.classList.add('is-error');
                    item.querySelector('.fhu__name').textContent = file.name + ': ' + error.message;
                    el.dispatchEvent(new CustomEvent('filehost:error', { bubbles: true, detail: { file: file.name, message: error.message } }));
                });
            });
        }

        input.addEventListener('change', function () { start(input.files); input.value = ''; });
        zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.classList.add('is-over'); });
        zone.addEventListener('dragleave', function () { zone.classList.remove('is-over'); });
        zone.addEventListener('drop', function (e) { e.preventDefault(); zone.classList.remove('is-over'); start(e.dataTransfer.files); });
    }

    function mountAll() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-filehost-uploader]'), mount);
    }

    root.FileHostUploader = { upload: upload, mount: mount };

    if (typeof document !== 'undefined') {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', mountAll);
        } else {
            mountAll();
        }
    }
}(typeof window !== 'undefined' ? window : this));
