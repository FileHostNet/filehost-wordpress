/* FileHost Video: picker (library, upload, link import) for the block, the classic editor, the
 * DooPlay meta box and Media > FileHost. window.FileHostPicker.open(callback) calls back with
 * {file_code, title} once a video is chosen, uploaded or imported. */
(function () {
    'use strict';

    var C = window.FileHostAdmin || {};
    var T = C.i18n || {};

    function h(tag, attrs, children) {
        var node = document.createElement(tag);

        Object.keys(attrs || {}).forEach(function (k) {
            if (k === 'text') {
                node.textContent = attrs[k];
            } else if (k.indexOf('on') === 0) {
                node.addEventListener(k.slice(2), attrs[k]);
            } else {
                node.setAttribute(k, attrs[k]);
            }
        });

        (children || []).forEach(function (child) {
            if (child) {
                node.appendChild(typeof child === 'string' ? document.createTextNode(child) : child);
            }
        });

        return node;
    }

    function ajax(action, params, method) {
        var body = new URLSearchParams(Object.assign({ action: action, nonce: C.nonce }, params || {}));
        var url = C.ajax + (method === 'POST' ? '' : '?' + body.toString());

        return fetch(url, method === 'POST' ? { method: 'POST', credentials: 'same-origin', body: body } : { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                if (!json || !json.success) {
                    var error = new Error((json && json.data && json.data.message) || T.requestFailed);
                    error.retryAfter = (json && json.data && json.data.retry_after) || 0;
                    throw error;
                }

                return json.data;
            });
    }

    function duration(seconds) {
        seconds = Math.max(0, seconds | 0);
        var m = Math.floor(seconds / 60);
        var s = seconds % 60;

        return m >= 60 ? Math.floor(m / 60) + ':' + ('0' + (m % 60)).slice(-2) + ':' + ('0' + s).slice(-2) : m + ':' + ('0' + s).slice(-2);
    }

    // Extensions FileHost.net takes as video: some systems give .mkv, .ts and others no video type.
    var VIDEO = /\.(3gp|asf|avi|divx|flv|m2ts|m2v|m4v|mkv|mov|mp4|mpe?g|mts|mxf|ogg|ogv|qt|rm|rmvb|ts|vob|webm|wmv|xvid)$/i;

    /* ---- Waiting imports: one call for all of them ---- */

    var imports = [];
    var pollTimer = null;
    var polling = false;
    var pollDelay = 5000;
    var pollErrors = 0;
    var blockedUntil = 0;

    function schedulePoll() {
        clearTimeout(pollTimer);

        if (imports.length && !polling) {
            pollTimer = setTimeout(poll, Math.max(pollDelay, blockedUntil - Date.now()));
        }
    }

    function settle(item, error, code) {
        imports.splice(imports.indexOf(item), 1);

        if (error) {
            item.reject(error);
        } else {
            item.resolve(code);
        }
    }

    // Every 5 seconds at first, slower with time (up to a minute); after the hourly limit of the API
    // it goes on when the time it named is over.
    function poll() {
        polling = true;
        ajax('filehost_remote_list', { codes: imports.map(function (item) { return item.code; }).join(',') }).then(function (data) {
            pollErrors = 0;
            imports.slice().forEach(function (item) {
                var row = data.rows[item.code];

                if (!row) {
                    return;
                }

                if (row.problem) {
                    settle(item, new Error(row.problem));
                } else if (row.status === 'finished' && row.code) {
                    settle(item, null, row.code);
                } else if (Date.now() - item.since > 6 * 3600000) {
                    settle(item, new Error(T.stillImporting));
                } else {
                    item.onState(row.status);
                }
            });
        }).catch(function (error) {
            if (error.retryAfter) {
                blockedUntil = Date.now() + error.retryAfter * 1000;
            } else if (++pollErrors >= 5) {
                imports.slice().forEach(function (item) { settle(item, error); });
            }
        }).then(function () {
            polling = false;
            pollDelay = Math.min(60000, Math.round(pollDelay * 1.5));
            schedulePoll();
        });
    }

    /** Waits until a remote import has its video code. */
    function waitRemote(code, onState) {
        return new Promise(function (resolve, reject) {
            imports.push({ code: code, onState: onState, resolve: resolve, reject: reject, since: Date.now() });
            pollDelay = 5000;
            schedulePoll();
        });
    }

    /** Builds the picker UI into container; onPick({file_code, title}). */
    function buildPicker(container, onPick, onClose) {
        container.innerHTML = '';

        if (!C.hasKey) {
            container.appendChild(h('p', {}, [T.noKey + ' ', h('a', { href: C.settingsUrl, text: C.settingsUrl ? 'Settings > FileHost' : '' })]));
            return;
        }

        var tabs = h('div', { class: 'filehost-tablist', role: 'tablist' });
        var head = h('div', { class: 'filehost-tabs' }, [
            C.logo ? h('img', { class: 'filehost-logo', src: C.logo, alt: 'FileHost' }) : null,
            tabs,
            h('a', { class: 'filehost-open', href: C.base + '/dashboard', target: '_blank', rel: 'noopener', title: T.open, 'aria-label': T.open }, [h('span', { class: 'dashicons dashicons-external', 'aria-hidden': 'true' })])
        ]);
        var panes = h('div', { class: 'filehost-panes' });
        container.appendChild(head);
        container.appendChild(panes);
        var uid = 'filehost-' + Math.random().toString(36).slice(2, 7);

        function select(button) {
            Array.prototype.forEach.call(tabs.children, function (b, i) {
                var on = b === button;
                b.classList.toggle('is-active', on);
                b.setAttribute('aria-selected', String(on));
                b.tabIndex = on ? 0 : -1;
                panes.children[i].hidden = !on;
            });
        }

        function addTab(label, icon, pane) {
            var n = tabs.children.length;
            var button = h('button', { type: 'button', class: 'filehost-tab', role: 'tab', id: uid + '-tab' + n, 'aria-controls': uid + '-pane' + n }, [h('span', { class: 'dashicons dashicons-' + icon, 'aria-hidden': 'true' }), label]);
            pane.id = uid + '-pane' + n;
            pane.setAttribute('role', 'tabpanel');
            pane.setAttribute('aria-labelledby', uid + '-tab' + n);
            button.addEventListener('click', function () { select(button); });
            tabs.appendChild(button);
            panes.appendChild(pane);
            select(n ? tabs.querySelector('.is-active') : button);
        }

        // Arrow keys move between the tabs, as in any tab list (mirrored right to left).
        tabs.addEventListener('keydown', function (e) {
            var step = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;

            if (!step) {
                return;
            }

            var all = tabs.children;
            var at = Array.prototype.indexOf.call(all, e.target);
            var next = all[(at + (getComputedStyle(tabs).direction === 'rtl' ? -step : step) + all.length) % all.length];
            e.preventDefault();
            select(next);
            next.focus();
        });

        /* ---- Library ---- */
        var lib = h('div', { class: 'filehost-lib' });
        var folderSel = h('select', { class: 'filehost-folder', 'aria-label': T.folder }, [h('option', { value: '', text: T.allFolders })]);
        var search = h('input', { type: 'search', class: 'filehost-search', placeholder: T.search, 'aria-label': T.search });
        var grid = h('div', { class: 'filehost-grid' });
        var more = h('button', { type: 'button', class: 'button filehost-more', text: T.more });
        var state = { page: 1, pages: 1, folder: '', term: '', asked: 0 };
        lib.appendChild(h('div', { class: 'filehost-bar' }, [folderSel, search]));
        lib.appendChild(grid);
        lib.appendChild(more);

        function load(reset) {
            if (reset) {
                state.page = 1;
                grid.innerHTML = '';
            }

            var asked = ++state.asked;
            more.disabled = true;
            ajax('filehost_list', { folder: state.folder, search: state.term, page: state.page }).then(function (data) {
                // A newer request is under way: this answer would list its videos twice.
                if (asked !== state.asked) {
                    return;
                }

                state.pages = data.total_pages || 1;

                if (reset && data.folders && data.folders.length && !state.term && folderSel.options.length === 1) {
                    data.folders.forEach(function (f) { folderSel.appendChild(h('option', { value: f.fld_id, text: f.name })); });
                }

                (data.files || []).forEach(function (file) {
                    grid.appendChild(h('button', {
                        type: 'button',
                        class: 'filehost-card' + (file.canplay ? '' : file.failed ? ' is-failed' : ' is-processing'),
                        title: file.title,
                        onclick: function () { onPick({ file_code: file.file_code, title: file.title }); }
                    }, [
                        h('span', { class: 'filehost-thumb' }, [
                            file.thumbnail ? h('img', { src: file.thumbnail, alt: '', loading: 'lazy' }) : null,
                            file.private ? h('span', { class: 'filehost-private', text: T.private }) : null,
                            h('span', { class: 'filehost-len', text: file.canplay ? duration(file.length) : file.failed ? T.failed : T.processing })
                        ]),
                        h('span', { class: 'filehost-name', text: file.title })
                    ]));
                });

                if (!grid.children.length) {
                    grid.appendChild(h('p', { class: 'filehost-empty', text: T.empty }));
                }

                more.hidden = state.page >= state.pages;
                more.disabled = false;
            }).catch(function (e) {
                if (asked !== state.asked) {
                    return;
                }

                grid.innerHTML = '';
                grid.appendChild(h('p', { class: 'filehost-error', text: e.message }));
            });
        }

        var timer = null;
        folderSel.addEventListener('change', function () { state.folder = folderSel.value; state.term = ''; search.value = ''; load(true); });
        search.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () { state.term = search.value.trim(); load(true); }, 350);
        });
        more.addEventListener('click', function () { state.page++; load(false); });
        addTab(T.library, 'format-video', lib);
        load(true);

        if (C.canUpload) {
            /* ---- Upload ---- */
            var up = h('div', { class: 'filehost-up' });
            var input = h('input', { type: 'file', accept: 'video/*', multiple: 'multiple', hidden: 'hidden' });
            var drop = h('button', { type: 'button', class: 'filehost-drop', onclick: function () { input.click(); } }, [h('span', { class: 'filehost-drop-icon', 'aria-hidden': 'true' }), h('span', { text: T.choose })]);
            drop.firstChild.innerHTML = '<svg viewBox="0 0 44 52" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"><path d="M28 2H6a3 3 0 0 0-3 3v42a3 3 0 0 0 3 3h32a3 3 0 0 0 3-3V15zM28 2v10a3 3 0 0 0 3 3h10"/><path class="filehost-drop-arrow" d="M22 40V24m-7 7 7-7 7 7"/></svg>';
            var list = h('div', { class: 'filehost-list' });
            var M = C.upload || {};
            up.appendChild(input);
            up.appendChild(drop);
            up.appendChild(list);

            var uploadFiles = function (files) {
                Array.prototype.forEach.call(files, function (file) {
                    var bar = h('i');
                    var title = file.name.replace(/\.[^.]+$/, '');
                    var label = h('span', { class: 'filehost-row-name', text: file.name });
                    var status = h('span', { class: 'filehost-row-status', role: 'status' });
                    var row = h('div', { class: 'filehost-row' }, [h('div', { class: 'filehost-row-top' }, [h('span', { class: 'dashicons dashicons-video-alt3', 'aria-hidden': 'true' }), label, status]), h('div', { class: 'filehost-progress' }, [bar])]);
                    var sending = false;
                    list.appendChild(row);

                    function failed(message) {
                        row.classList.add('is-error');
                        status.textContent = message;
                    }

                    // Dropped files are not filtered by the dialog.
                    if (!/^video\//.test(file.type) && !VIDEO.test(file.name)) {
                        failed(T.notVideo);
                        return;
                    }

                    window.FileHostUploader.upload(file, {
                        getToken: function () { return ajax('filehost_token', {}, 'POST'); },
                        title: title,
                        messages: M,
                        onState: function (name, info) {
                            sending = name === 'uploading';

                            if (!sending) {
                                status.textContent = name === 'finishing' ? M.finishing : info.reason === 'queue' ? M.waitingQueue : M.waiting;
                            }
                        },
                        onProgress: function (done, all) {
                            var pct = all ? Math.round(done * 100 / all) : 0;
                            bar.style.width = pct + '%';

                            if (sending) {
                                status.textContent = pct + '%';
                            }
                        }
                    }).then(function (video) {
                        if (video.kind === 'file') {
                            failed(T.notVideo);
                            return;
                        }

                        status.textContent = '';
                        row.classList.add('is-done');
                        row.querySelector('.filehost-row-top').appendChild(h('button', {
                            type: 'button',
                            class: 'button button-small button-primary',
                            text: T.insert,
                            onclick: function () { onPick({ file_code: video.code, title: title }); }
                        }));
                        load(true);
                    }).catch(function (e) {
                        failed(e.message);
                    });
                });
            };

            input.addEventListener('change', function () { uploadFiles(input.files); input.value = ''; });
            drop.addEventListener('dragover', function (e) { e.preventDefault(); drop.classList.add('is-over'); });
            drop.addEventListener('dragleave', function () { drop.classList.remove('is-over'); });
            drop.addEventListener('drop', function (e) { e.preventDefault(); drop.classList.remove('is-over'); uploadFiles(e.dataTransfer.files); });
            addTab(T.upload, 'upload', up);

            /* ---- Import link ---- */
            var imp = h('form', { class: 'filehost-import' });
            var url = h('input', { type: 'url', required: 'required', class: 'regular-text', placeholder: T.linkPlaceholder, 'aria-label': T.link_label });
            var impList = h('div', { class: 'filehost-list' });
            imp.appendChild(h('div', { class: 'filehost-bar' }, [url, h('button', { type: 'submit', class: 'button button-primary', text: T.importBtn })]));
            imp.appendChild(impList);
            imp.addEventListener('submit', function (e) {
                e.preventDefault();
                var link = url.value.trim();
                var status = h('span', { class: 'filehost-row-status', role: 'status', text: T.queued });
                var row = h('div', { class: 'filehost-row' }, [h('div', { class: 'filehost-row-top' }, [h('span', { class: 'filehost-row-name', text: link }), status])]);
                impList.appendChild(row);
                url.value = '';

                ajax('filehost_remote', { url: link }, 'POST').then(function (res) {
                    return waitRemote(res.filecode, function (s) { status.textContent = s === 'working' ? T.working : T.queued; });
                }).then(function (code) {
                    status.textContent = T.ready;
                    row.classList.add('is-done');
                    row.querySelector('.filehost-row-top').appendChild(h('button', {
                        type: 'button',
                        class: 'button button-small button-primary',
                        text: T.insert,
                        onclick: function () { onPick({ file_code: code, title: '' }); }
                    }));
                    load(true);
                }).catch(function (err) {
                    row.classList.add('is-error');
                    status.textContent = err.message;
                });
            });
            addTab(T.link, 'admin-links', imp);
        }

        if (onClose) {
            head.appendChild(h('button', { type: 'button', class: 'filehost-close', 'aria-label': T.close, onclick: onClose }, [h('span', { class: 'dashicons dashicons-no-alt', 'aria-hidden': 'true' })]));
        }
    }

    /* ---- Modal ---- */
    var modal = null;
    var current = null;
    var opener = null;

    // Tab stays inside the open dialog.
    function trap(e) {
        var items = Array.prototype.filter.call(modal.querySelectorAll('a[href], button, input, select, textarea'), function (node) {
            return !node.disabled && node.tabIndex !== -1 && node.getClientRects().length;
        });
        var first = items[0];
        var last = items[items.length - 1];
        var at = document.activeElement;

        if (items.length && (!modal.contains(at) || at === (e.shiftKey ? first : last) || (e.shiftKey && at === modal.firstChild))) {
            e.preventDefault();
            (e.shiftKey ? last : first).focus();
        }
    }

    function open(callback) {
        current = callback;
        opener = document.activeElement;

        if (!modal) {
            modal = h('div', { class: 'filehost-modal', role: 'dialog', 'aria-modal': 'true', 'aria-label': T.title });
            var box = h('div', { class: 'filehost-modal-box', tabindex: '-1' });
            modal.appendChild(box);
            modal.addEventListener('click', function (e) { if (e.target === modal) { close(); } });
            document.addEventListener('keydown', function (e) {
                if (modal.hidden) {
                    return;
                }

                if (e.key === 'Escape') {
                    close();
                } else if (e.key === 'Tab') {
                    trap(e);
                }
            });
            document.body.appendChild(modal);
            buildPicker(box, function (video) {
                var cb = current;
                close();

                if (cb) {
                    cb(video);
                }
            }, close);
        }

        modal.hidden = false;
        document.body.classList.add('filehost-modal-open');
        // The dialog itself, not a tab: that showed a focus frame around the active tab after every click.
        modal.firstChild.focus();
    }

    function close() {
        if (modal) {
            modal.hidden = true;
        }

        document.body.classList.remove('filehost-modal-open');

        if (opener && opener.focus) {
            opener.focus();
        }

        opener = null;
    }

    window.FileHostPicker = { open: open, close: close, build: buildPicker };

    /* Classic editor button. */
    document.addEventListener('click', function (e) {
        var button = e.target.closest ? e.target.closest('.filehost-insert-button') : null;

        if (!button) {
            return;
        }

        e.preventDefault();
        var id = button.getAttribute('data-editor');
        open(function (video) {
            var code = '[filehost code="' + video.file_code + '"]';
            var area = document.getElementById(id);
            // With several editors on a screen, the one whose button was pressed.
            window.wpActiveEditor = id;

            if (window.wp && window.wp.media && window.wp.media.editor) {
                window.wp.media.editor.insert(code);
            } else if (window.send_to_editor) {
                window.send_to_editor(code);
            } else if (area) {
                area.value += code;
            }
        });
    });

    /* Media > FileHost: the picker on the page; a pick shows the shortcode to copy. */
    document.addEventListener('DOMContentLoaded', function () {
        var inline = document.getElementById('filehost-inline-picker');

        if (!inline) {
            return;
        }

        var out = h('input', { type: 'text', class: 'large-text code filehost-shortcode', readonly: 'readonly' });
        inline.parentNode.insertBefore(out, inline);
        out.hidden = true;
        buildPicker(inline, function (video) {
            out.hidden = false;
            out.value = '[filehost code="' + video.file_code + '"]';
            out.select();
        });
    });
}());
