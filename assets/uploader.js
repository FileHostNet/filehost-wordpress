/*!
 * FileHost.net upload widget. Lets visitors of your site upload videos straight to your FileHost.net
 * account, without your API key ever reaching the browser.
 *
 * 1. On your server, get a browser upload token with your key (it expires, default 1 hour):
 *      GET https://api.filehost.net/upload/token?key=YOUR_API_KEY[&fld_id=FOLDER][&ttl=3600]
 *    and return its "result" object (or the whole answer) as JSON from an address of your site.
 * 2. On your page:
 *      <div data-filehost-uploader data-token-url="/filehost-token.php"></div>
 *      <script src="https://filehost.net/assets/js/filehost-uploader.js" defer></script>
 *    Finished uploads fire a "filehost:uploaded" event on that element: event.detail = {code, kind, watch_url, embed_url}.
 * Or from your own code: FileHostUploader.upload(file, {token, uploadUrl, onProgress}).then(function (video) {...}).
 */
(function (root) {
    'use strict';

    var PARALLEL = 6;
    var PARALLEL_MAX = 8;
    var RETRIES = 6;
    var FILES = 2;                  // files sent at once, the others wait
    var UNANSWERED = 2;             // chunks without an answer before the fallback address is used
    var FINISH_MS = 15 * 60000;     // how long a finished upload is asked for its result

    var MESSAGES = {
        label: 'Drop videos here or click to choose',
        hint: '',
        waiting: 'Waiting',
        waitingQueue: 'Waiting for the encoding queue',
        uploading: 'Uploading {percent}% of {size}',
        finishing: 'Finishing',
        done: 'Done',
        failed: 'Failed: {message}',
        canceled: 'Canceled',
        cancel: 'Cancel',
        retry: 'Retry',
        cancelFile: 'Cancel {name}',
        retryFile: 'Retry {name}',
        notAccepted: 'This type of file is not accepted.',
        missingToken: 'Missing upload token.',
        noToken: 'No upload token.',
        tokenNotJson: 'The token address did not answer with JSON.',
        startFailed: 'The upload could not start.',
        uploadFailed: 'Upload failed.',
        connectionLost: 'Connection lost.',
        unconfirmed: 'Not confirmed yet. Retry asks again.'
    };

    function texts(own) {
        var out = {};

        [MESSAGES, own || {}].forEach(function (from) {
            Object.keys(from).forEach(function (k) { out[k] = String(from[k]); });
        });

        return out;
    }

    function fill(text, values) {
        return text.replace(/\{(\w+)\}/g, function (all, k) { return values[k] !== undefined ? values[k] : all; });
    }

    // open: a list the request is in while it runs, so that it can be aborted.
    function request(method, url, token, body, headers, onSent, open) {
        return new Promise(function (resolve, reject) {
            var xhr = new XMLHttpRequest();
            xhr.open(method, url);

            if (onSent && xhr.upload) {
                xhr.upload.onprogress = function (e) { onSent(e.loaded); };
            }

            xhr.setRequestHeader('Accept', 'application/json');

            if (token) {
                xhr.setRequestHeader('X-FileHost-Upload-Token', token);
            }

            Object.keys(headers || {}).forEach(function (name) { xhr.setRequestHeader(name, headers[name]); });

            function done() {
                if (open && open.indexOf(xhr) !== -1) {
                    open.splice(open.indexOf(xhr), 1);
                }
            }

            xhr.onload = function () {
                var json = {};
                done();

                try { json = JSON.parse(xhr.responseText) || {}; } catch (e) { /* not JSON */ }

                resolve({ status: xhr.status, json: json });
            };
            xhr.onerror = function () { done(); resolve({ status: 0, json: {} }); };
            xhr.onabort = function () { done(); reject(new Error('aborted')); };

            if (open) {
                open.push(xhr);
            }

            xhr.send(body === undefined ? null : body);
        });
    }

    function retryable(status) {
        return status === 0 || status === 408 || status === 429 || (status >= 500 && status !== 507);
    }

    // No answer of the server itself: the address may be out of reach.
    function unanswered(status) {
        return status === 0 || (status >= 502 && status <= 504) || (status >= 520 && status <= 524);
    }

    function fail(res, fallback) {
        return new Error((res.json && (res.json.message || res.json.msg)) || fallback);
    }

    function canceled(text) {
        var error = new Error(text.canceled);
        error.name = 'AbortError';

        return error;
    }

    /* ---- Queue: a few files at once, over all elements and calls ---- */

    var running = 0;
    var queued = [];
    var pending = 0;

    function warnLeave(e) {
        e.preventDefault();
        e.returnValue = '';
    }

    function countPending(step) {
        pending += step;

        if (root.addEventListener) {
            if (pending === 1 && step === 1) {
                root.addEventListener('beforeunload', warnLeave);
            } else if (!pending) {
                root.removeEventListener('beforeunload', warnLeave);
            }
        }
    }

    function nextFile() {
        while (running < FILES && queued.length) {
            running++;
            queued.shift()();
        }
    }

    /**
     * Uploads one file. options: token, or getToken() resolving the token answer (also asked once more
     * when the token expired before the start), uploadUrl (from the token answer), title, signal
     * (AbortSignal), messages, onProgress(sentBytes, totalBytes),
     * onState('waiting' | 'uploading' | 'finishing'). Resolves {code, kind, watch_url, embed_url}.
     */
    function upload(file, options) {
        options = options || {};
        var text = texts(options.messages);
        var signal = options.signal;
        // What a later call for the same file needs to ask for a result that was not confirmed.
        var keep = options.keep || {};
        var token = options.token;
        var base = String(options.uploadUrl || 'https://api.filehost.net/uploads/chunked').replace(/\/+$/, '');
        var total = file.size;

        if (!token && !options.getToken) {
            return Promise.reject(new Error(text.missingToken));
        }

        if (signal && signal.aborted) {
            return Promise.reject(canceled(text));
        }

        return new Promise(function (resolve, reject) {
            var over = false;
            var slot = false;
            var open = [];
            var timers = [];
            var sent = {};
            var moving = {};
            var resumed = 0;

            function state(name, info) {
                if (!over && options.onState) {
                    options.onState(name, info || {});
                }
            }

            function end(settle, value) {
                if (over) {
                    return;
                }

                over = true;
                timers.forEach(clearTimeout);
                open.slice().forEach(function (xhr) { xhr.abort(); });

                if (signal) {
                    signal.removeEventListener('abort', abort);
                }

                if (queued.indexOf(begin) !== -1) {
                    queued.splice(queued.indexOf(begin), 1);
                }

                countPending(-1);

                if (slot) {
                    running--;
                    nextFile();
                }

                settle(value);
            }

            function free(id) {
                request('POST', base + '/' + id + '/cancel', token).catch(function () {});
            }

            // Once the whole file is handed over it gets saved: nothing left to cancel then.
            function abort() {
                if (keep.finishing) {
                    return;
                }

                var up = keep.up;
                delete keep.up;
                end(reject, canceled(text));

                if (up) {
                    free(up.upload_id);
                }
            }

            function delay(ms) {
                return new Promise(function (done) { timers.push(setTimeout(done, ms)); });
            }

            // Never settles: for work that goes on after the upload has ended.
            function never() {
                return new Promise(function () {});
            }

            function renew() {
                return Promise.resolve(options.getToken()).then(function (data) {
                    token = data && data.token;

                    if (!token) {
                        throw new Error(text.noToken);
                    }

                    if (data.upload_url) {
                        base = String(data.upload_url).replace(/\/+$/, '');
                    }
                });
            }

            function start(renewed) {
                var body = JSON.stringify({ name: file.name, size: total, modified: file.lastModified || 0, title: options.title || '' });

                // Not in "open": an answer that comes after a cancel still names the upload to free.
                return request('POST', base, token, body, { 'Content-Type': 'application/json' }).then(function (res) {
                    var up = res.json;
                    var started = (res.status === 200 || res.status === 201) && up.status === 'ok';

                    if (over) {
                        if (started) {
                            free(up.upload_id);
                        }

                        return never();
                    }

                    if (started) {
                        keep.up = up;
                        keep.fallback = false;
                        return;
                    }

                    // The account's encoding queue is full: not an error, asked again until there is room.
                    if (res.status === 429 && up.status === 'wait') {
                        state('waiting', { reason: 'queue', message: up.message || '' });

                        return delay((Number(up.retry_after) || 60) * 1000).then(function () { return start(false); });
                    }

                    if (res.status === 401 && options.getToken && !renewed) {
                        return renew().then(function () { return start(true); });
                    }

                    throw fail(res, res.status ? text.startFailed : text.connectionLost);
                });
            }

            function sentBytes() {
                var done = resumed;
                Object.keys(sent).forEach(function (k) { done += sent[k]; });
                Object.keys(moving).forEach(function (k) { done += moving[k]; });
                return Math.min(done, total);
            }

            function progress() {
                if (!over && options.onProgress) {
                    options.onProgress(sentBytes(), total);
                }
            }

            // Chunks in flight: the first alone until it is under way (its preflight answered and
            // cached), then 3, more on a fast line (about 3 s of sending queued, at most 8) so the
            // pause after each chunk never leaves the line idle.
            function pool(indexes) {
                var up = keep.up;
                var queue = indexes.slice();
                var chunks = [];
                var active = 0;
                var underway = false;
                var failed = false;
                var misses = 0;
                var started = Date.now();
                var before = sentBytes();

                state('uploading');
                progress();

                // One URL for every chunk of the upload (index in X-Chunk-Index): the browser asks the
                // CORS preflight once per upload, not before every chunk.
                function sendChunk(index, attempt, onSent) {
                    var from = index * up.chunk_bytes;
                    var part = file.slice(from, Math.min(total, from + up.chunk_bytes));
                    var direct = up.chunk_url && up.chunk_token;
                    var other = direct && keep.fallback;
                    var url = direct ? (other ? up.chunk_url_fallback : up.chunk_url) + 'chunk' : base + '/' + up.upload_id + '/chunk';
                    var headers = { 'Content-Type': 'application/octet-stream', 'X-Chunk-Index': String(index) };

                    if (direct) {
                        headers['X-Upload-Token'] = up.chunk_token;
                    }

                    var answer = request('POST', url, direct ? null : token, part, headers, function (loaded) {
                        moving[index] = loaded;
                        progress();

                        if (onSent) {
                            onSent();
                        }
                    }, open);
                    // Also listed for this pool, so that a failed chunk can stop the others of it.
                    var xhr = open[open.length - 1];
                    chunks.push(xhr);

                    return answer.then(function (res) {
                        chunks.splice(chunks.indexOf(xhr), 1);
                        delete moving[index];

                        if (res.status === 200) {
                            misses = other ? misses : 0;
                            sent[index] = part.size;
                            progress();
                            return;
                        }

                        if (direct && !other && up.chunk_url_fallback && unanswered(res.status) && ++misses >= UNANSWERED) {
                            keep.fallback = true;
                        }

                        if (retryable(res.status) && attempt < RETRIES) {
                            return delay(Math.min(30000, 1000 * Math.pow(2, attempt))).then(function () {
                                return failed ? null : sendChunk(index, attempt + 1, onSent);
                            });
                        }

                        throw fail(res, res.status ? text.uploadFailed : text.connectionLost);
                    });
                }

                return new Promise(function (done, stop) {
                    function target() {
                        if (!underway) {
                            return 1;
                        }

                        var seconds = Math.max(0.5, (Date.now() - started) / 1000);
                        var ahead = Math.ceil(((sentBytes() - before) / seconds) * 3 / up.chunk_bytes);

                        return Math.max(PARALLEL, Math.min(PARALLEL_MAX, ahead + 2));
                    }

                    function next() {
                        if (failed || over) {
                            return;
                        }

                        while (active < target() && queue.length) {
                            active++;
                            sendChunk(queue.shift(), 0, function () {
                                underway = true;
                                next();
                            }).then(function () {
                                active--;
                                underway = true;
                                next();
                            }, function (error) {
                                if (failed) {
                                    return;
                                }

                                // One chunk failed for good: the others of this file stop too.
                                failed = true;
                                chunks.slice().forEach(function (xhr) { xhr.abort(); });
                                moving = {};
                                stop(error);
                            });
                        }

                        if (!active && !queue.length) {
                            done();
                        }
                    }

                    next();
                });
            }

            function result(json) {
                // The pages are on the site, not on the API host.
                var site = base.replace(/^(https?:\/\/[^/]+).*$/, '$1').replace('//api.', '//');
                var video = json.video || {};
                var plain = json.file || {};
                var code = json.code || video.public_id || plain.id || '';

                if (json.kind === 'file' || (!json.video && json.file)) {
                    return { code: code, kind: 'file', watch_url: plain.url || site + '/f/' + code, embed_url: '' };
                }

                return { code: code, kind: 'video', watch_url: video.watch_url || site + '/v/' + code, embed_url: video.embed_url || site + '/e/' + code };
            }

            // The server may still be at work when the answer is lost: asking again is safe (a finished
            // upload answers the same again), so a saved file is not shown as failed.
            function complete(round, since, errors) {
                keep.finishing = true;
                state('finishing');

                return request('POST', base + '/' + keep.up.upload_id + '/complete', token, undefined, null, null, open).then(function (res) {
                    var status = res.status;

                    if ((status === 200 || status === 201) && res.json.status === 'ok') {
                        if (options.onProgress) {
                            options.onProgress(total, total);
                        }

                        delete keep.up;
                        keep.finishing = false;

                        return result(res.json);
                    }

                    if (status === 409 && res.json.missing && res.json.missing.length && round < 3) {
                        keep.finishing = false;
                        sent = {};
                        resumed = Number(res.json.received_bytes) || 0;

                        return pool(res.json.missing).then(function () { return complete(round + 1, since, errors); });
                    }

                    errors += status === 500 ? 1 : 0;

                    if (unanswered(status) || status === 408 || status === 429 || (status === 500 && errors <= 3)
                        || (status === 409 && res.json.state === 'finishing')) {
                        if (Date.now() - since > FINISH_MS) {
                            // Kept: the next call asks again instead of sending the file a second time.
                            throw new Error(text.unconfirmed);
                        }

                        return delay((Number(res.json.retry_after) || 5) * 1000).then(function () { return complete(round, since, errors); });
                    }

                    delete keep.up;
                    keep.finishing = false;
                    throw fail(res, text.uploadFailed);
                });
            }

            function send() {
                if (over) {
                    return never();
                }

                if (keep.up && keep.finishing) {
                    return complete(0, Date.now(), 0);
                }

                state('uploading');

                return start(false).then(function () {
                    resumed = Number(keep.up.received_bytes) || 0;

                    return pool(keep.up.missing || []).then(function () { return complete(0, Date.now(), 0); });
                });
            }

            function begin() {
                slot = true;
                (token ? Promise.resolve() : renew()).then(send).then(function (value) {
                    end(resolve, value);
                }, function (error) {
                    end(reject, error);
                });
            }

            countPending(1);

            if (signal) {
                signal.addEventListener('abort', abort);
            }

            state('waiting', { reason: 'files' });
            queued.push(begin);
            nextFile();
        });
    }

    /* ---- Drop-in element ---- */

    // Colors follow the page (currentColor and see-through grays), so it fits light and dark sites.
    // --fhu-accent on the element or a parent sets the accent color.
    var CSS = '.fhu{--fhu-a:var(--fhu-accent,#2a62ff);--fhu-line:rgba(127,133,146,.32);font:15px/1.4 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:inherit;text-align:start}'
        + '.fhu__pick{display:flex;flex-direction:column;align-items:center;justify-content:center;width:100%;min-height:172px;box-sizing:border-box;margin:0;border:1px dashed rgba(127,133,146,.7);border-radius:4px;padding:24px 20px;background:rgba(127,133,146,.05);color:inherit;font:inherit;font-weight:600;text-align:center;cursor:pointer;transition:border-color .15s,background-color .15s}'
        + '.fhu__pick svg{display:block;width:44px;height:52px;margin:0 0 14px}.fhu__pick svg path+path{stroke:var(--fhu-a)}'
        + '.fhu__hint{display:block;margin-top:4px;font-size:13px;font-weight:400;opacity:.72}'
        + '.fhu__pick:hover,.fhu.is-over .fhu__pick{border-color:var(--fhu-a)}.fhu.is-over .fhu__pick{border-style:solid;background:rgba(74,125,255,.1)}.fhu input[type=file]{display:none}'
        + '.fhu__pick:focus-visible,.fhu__btn:focus-visible,.fhu__name a:focus-visible{outline:2px solid var(--fhu-a);outline-offset:2px}'
        + '.fhu__list{list-style:none;margin:12px 0 0;padding:0}.fhu__list:empty{display:none}'
        + '.fhu__item{display:grid;grid-template-columns:32px minmax(0,1fr) auto;column-gap:12px;align-items:center;margin:8px 0 0;padding:11px 14px;border:1px solid var(--fhu-line);border-radius:4px;list-style:none}'
        + '.fhu__icon{grid-column:1;grid-row:1/3;display:flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:4px;background:rgba(127,133,146,.14);color:var(--fhu-a)}.fhu__icon svg{display:block;width:18px;height:18px}'
        + '.fhu__name{grid-column:2;grid-row:1;min-width:0;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.fhu__name a{color:inherit;text-decoration:none}.fhu__name a:hover{text-decoration:underline}'
        + '.fhu__status{grid-column:2;grid-row:2;font-size:13px;opacity:.76;overflow-wrap:anywhere;font-variant-numeric:tabular-nums}'
        + '.fhu__btn{grid-column:3;grid-row:1/3;margin:0;padding:6px 12px;border:1px solid var(--fhu-line);border-radius:4px;background:transparent;color:inherit;font:inherit;font-size:13px;font-weight:600;line-height:1.4;cursor:pointer}.fhu__btn:hover{background:rgba(127,133,146,.14)}'
        + '.fhu__bar{grid-column:1/-1;grid-row:3;height:4px;margin-top:11px;border-radius:2px;background:rgba(127,133,146,.22);overflow:hidden}'
        + '.fhu__bar i{display:block;height:100%;width:0;border-radius:2px;background:var(--fhu-a);transition:width .2s linear}'
        + '.fhu__item[data-state=done] .fhu__icon{background:rgba(34,160,90,.14);color:#22a05a}'
        + '.fhu__item.is-error .fhu__icon{background:rgba(229,83,75,.14);color:#e5534b}.fhu__item.is-error .fhu__status{color:#e5534b;opacity:1}'
        + '.fhu__item [hidden]{display:none}'
        + '.fhu__live{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}'
        + '@media (prefers-reduced-motion:reduce){.fhu__pick,.fhu__bar i{transition:none}}';

    var LINE = ' fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"';
    var ICONS = {
        pick: '<svg viewBox="0 0 44 52" aria-hidden="true"' + LINE + ' stroke-width="2.5"><path d="M28 2H6a3 3 0 0 0-3 3v42a3 3 0 0 0 3 3h32a3 3 0 0 0 3-3V15zM28 2v10a3 3 0 0 0 3 3h10"/><path d="M22 40V24m-7 7 7-7 7 7"/></svg>',
        video: '<svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path opacity=".45" d="m17.5 10.200 3.700-2.300a.8.8 0 0 1 1.300.7v6.800a.8.8 0 0 1-1.300.7l-3.700-2.300z"/><rect x="1.500" y="5.500" width="14.500" height="13" rx="2"/></svg>',
        done: '<svg viewBox="0 0 24 24" aria-hidden="true"' + LINE + ' stroke-width="2.600"><path d="m4.500 12.500 5 5 10-11"/></svg>',
        failed: '<svg viewBox="0 0 24 24" aria-hidden="true"' + LINE + ' stroke-width="2.600"><path d="M12 5v8.500M12 18.500v.1"/></svg>'
    };

    // Extensions FileHost.net takes as video: some systems give .mkv, .ts and others no video type.
    var VIDEO = /\.(3gp|asf|avi|divx|flv|m2ts|m2v|m4v|mkv|mov|mp4|mpe?g|mts|mxf|ogg|ogv|qt|rm|rmvb|ts|vob|webm|wmv|xvid)$/;

    function accepted(file, accept) {
        var name = String(file.name).toLowerCase();
        var type = String(file.type || '').toLowerCase();
        var rules = String(accept).toLowerCase().split(',').map(function (r) { return r.trim(); }).filter(Boolean);

        return !rules.length || rules.some(function (rule) {
            if (rule === '*' || rule === '*/*') {
                return true;
            }

            if (rule.charAt(0) === '.') {
                return name.slice(-rule.length) === rule;
            }

            if (rule.slice(-2) === '/*') {
                return type.indexOf(rule.slice(0, -1)) === 0 || (rule === 'video/*' && VIDEO.test(name));
            }

            return type === rule;
        });
    }

    function sizeText(bytes) {
        var units = ['B', 'KB', 'MB', 'GB', 'TB'];
        var i = 0;

        while (bytes >= 1024 && i < units.length - 1) {
            bytes /= 1024;
            i++;
        }

        return bytes.toLocaleString(undefined, { maximumFractionDigits: 1 }) + ' ' + units[i];
    }

    function getToken(url, text) {
        return fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function (r) {
            return r.text();
        }, function () {
            throw new Error(text.connectionLost);
        }).then(function (body) {
            var json;

            try {
                json = JSON.parse(body);
            } catch (e) {
                throw new Error(text.tokenNotJson);
            }

            var data = json && json.result ? json.result : json;

            if (!data || !data.token) {
                throw new Error((json && (json.error || json.msg)) || text.noToken);
            }

            return data;
        });
    }

    function make(tag, className, content) {
        var node = document.createElement(tag);
        node.className = className;

        if (content !== undefined) {
            node.textContent = content;
        }

        return node;
    }

    /** options.messages replaces texts, as does the JSON in data-messages. */
    function mount(el, options) {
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

        var own = {};

        try { own = JSON.parse(el.getAttribute('data-messages') || '{}') || {}; } catch (e) { /* not JSON: the built-in texts */ }

        if (el.getAttribute('data-label')) {
            own.label = el.getAttribute('data-label');
        }

        if (el.getAttribute('data-hint')) {
            own.hint = el.getAttribute('data-hint');
        }

        Object.keys((options && options.messages) || {}).forEach(function (k) { own[k] = options.messages[k]; });
        var text = texts(own);
        var accept = el.hasAttribute('data-accept') ? el.getAttribute('data-accept') : 'video/*';

        var zone = make('div', 'fhu');
        var pick = make('button', 'fhu__pick');
        pick.type = 'button';
        pick.innerHTML = ICONS.pick;
        pick.appendChild(make('span', 'fhu__label', text.label));

        if (text.hint) {
            pick.appendChild(make('span', 'fhu__hint', text.hint));
        }

        var input = document.createElement('input');
        input.type = 'file';
        input.multiple = true;
        input.accept = accept;
        var list = make('ul', 'fhu__list');
        var live = make('div', 'fhu__live');
        live.setAttribute('role', 'status');
        live.setAttribute('aria-live', 'polite');
        [pick, input, list, live].forEach(function (node) { zone.appendChild(node); });
        el.appendChild(zone);

        function add(file) {
            var item = make('li', 'fhu__item');
            var icon = make('span', 'fhu__icon');
            var name = make('span', 'fhu__name');
            var status = make('span', 'fhu__status');
            var cancel = make('button', 'fhu__btn fhu__cancel', text.cancel);
            var retry = make('button', 'fhu__btn fhu__retry', text.retry);
            var bar = make('div', 'fhu__bar');
            var fillBar = document.createElement('i');
            var keep = {};
            var controller = null;
            var said = '';

            name.title = file.name;
            name.appendChild(make('bdi', '', file.name));
            cancel.type = retry.type = 'button';
            cancel.hidden = retry.hidden = true;
            cancel.setAttribute('aria-label', fill(text.cancelFile, { name: file.name }));
            retry.setAttribute('aria-label', fill(text.retryFile, { name: file.name }));
            bar.setAttribute('role', 'progressbar');
            bar.setAttribute('aria-label', file.name);
            bar.setAttribute('aria-valuemin', '0');
            bar.setAttribute('aria-valuemax', '100');
            bar.appendChild(fillBar);
            [icon, name, status, cancel, retry, bar].forEach(function (node) { item.appendChild(node); });
            list.appendChild(item);

            function percent(value) {
                fillBar.style.width = value + '%';
                bar.setAttribute('aria-valuenow', String(value));
            }

            // Screen readers hear each change of state once, not every percent.
            function show(key, message, spoken) {
                status.textContent = message;
                item.setAttribute('data-state', key);

                if (said !== key) {
                    said = key;
                    icon.innerHTML = ICONS[key] || ICONS.video;
                    live.textContent = file.name + ': ' + (spoken || message);
                }
            }

            // A button that goes away hands its focus on.
            function buttons(canCancel, canRetry) {
                var had = document.activeElement === cancel || document.activeElement === retry;
                cancel.hidden = !canCancel;
                retry.hidden = !canRetry;

                if (had) {
                    (canCancel ? cancel : canRetry ? retry : pick).focus();
                }
            }

            function failed(message, again) {
                item.classList.add('is-error');
                bar.hidden = true;
                show('failed', fill(text.failed, { message: message }));
                buttons(false, again);
                el.dispatchEvent(new CustomEvent('filehost:error', { bubbles: true, detail: { file: file.name, message: message } }));
            }

            function run() {
                var done = 0;
                var sending = false;
                controller = typeof AbortController === 'function' ? new AbortController() : null;
                item.classList.remove('is-error');
                bar.hidden = false;
                percent(done);
                buttons(!!controller, false);

                function uploading(spoken) {
                    show('uploading', fill(text.uploading, { percent: done, size: sizeText(file.size) }), spoken);
                }

                upload(file, {
                    getToken: function () { return getToken(el.getAttribute('data-token-url'), text); },
                    keep: keep,
                    signal: controller ? controller.signal : undefined,
                    messages: own,
                    onState: function (state, info) {
                        sending = state === 'uploading';

                        if (state === 'finishing') {
                            buttons(false, false);
                            show('finishing', text.finishing);
                        } else if (state === 'waiting') {
                            show('waiting', info.reason === 'queue' ? text.waitingQueue : text.waiting);
                        } else {
                            buttons(!!controller, false);
                            uploading();
                        }
                    },
                    onProgress: function (sent, all) {
                        done = all ? Math.round(sent * 100 / all) : 0;
                        percent(done);

                        if (sending) {
                            uploading();
                        }
                    }
                }).then(function (video) {
                    var link = make('a', '');
                    link.href = video.watch_url;
                    link.target = '_blank';
                    link.rel = 'noopener';
                    link.appendChild(make('bdi', '', file.name));
                    name.textContent = '';
                    name.appendChild(link);
                    percent(100);
                    bar.hidden = true;
                    show('done', text.done);
                    buttons(false, false);
                    el.dispatchEvent(new CustomEvent('filehost:uploaded', { bubbles: true, detail: video }));
                }, function (error) {
                    if (error.name === 'AbortError') {
                        bar.hidden = true;
                        show('canceled', text.canceled);
                        buttons(false, true);
                        return;
                    }

                    failed(error.message, true);
                });
            }

            cancel.addEventListener('click', function () { controller.abort(); });
            retry.addEventListener('click', run);

            if (accepted(file, accept)) {
                run();
            } else {
                failed(text.notAccepted, false);
            }
        }

        function start(files) {
            Array.prototype.forEach.call(files, add);
        }

        pick.addEventListener('click', function () { input.click(); });
        input.addEventListener('change', function () { start(input.files); input.value = ''; });
        zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.classList.add('is-over'); });
        zone.addEventListener('dragleave', function (e) { if (!zone.contains(e.relatedTarget)) { zone.classList.remove('is-over'); } });
        zone.addEventListener('drop', function (e) { e.preventDefault(); zone.classList.remove('is-over'); start(e.dataTransfer.files); });
    }

    function mountAll() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-filehost-uploader]'), function (el) { mount(el); });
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
