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
                    throw new Error((json && json.data && json.data.message) || 'Request failed.');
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

    /** Polls a remote import until it has a file code. */
    function waitRemote(code, onState) {
        return new Promise(function (resolve, reject) {
            var tries = 0;

            (function poll() {
                ajax('filehost_remote_status', { code: code }).then(function (row) {
                    var status = row && row.status;
                    onState(status);

                    if (status === 'finished' && row.final_file_code) {
                        resolve(row.final_file_code);
                    } else if (status === 'error') {
                        reject(new Error(T.failed));
                    } else if (++tries > 720) {
                        reject(new Error(T.failed));
                    } else {
                        setTimeout(poll, 5000);
                    }
                }).catch(reject);
            }());
        });
    }

    /** Builds the picker UI into container; onPick({file_code, title}). */
    function buildPicker(container, onPick, onClose) {
        container.innerHTML = '';

        if (!C.hasKey) {
            container.appendChild(h('p', {}, [T.noKey + ' ', h('a', { href: C.settingsUrl, text: C.settingsUrl ? 'Settings > FileHost' : '' })]));
            return;
        }

        var tabs = h('div', { class: 'filehost-tabs', role: 'tablist' });
        var panes = h('div', { class: 'filehost-panes' });
        container.appendChild(tabs);
        container.appendChild(panes);

        function addTab(label, pane, active) {
            var button = h('button', { type: 'button', class: 'filehost-tab' + (active ? ' is-active' : ''), role: 'tab', text: label });
            pane.hidden = !active;
            button.addEventListener('click', function () {
                Array.prototype.forEach.call(tabs.children, function (b) { b.classList.remove('is-active'); });
                Array.prototype.forEach.call(panes.children, function (p) { p.hidden = true; });
                button.classList.add('is-active');
                pane.hidden = false;
            });
            tabs.appendChild(button);
            panes.appendChild(pane);
        }

        /* ---- Library ---- */
        var lib = h('div', { class: 'filehost-lib' });
        var folderSel = h('select', { class: 'filehost-folder' }, [h('option', { value: '', text: T.allFolders })]);
        var search = h('input', { type: 'search', class: 'filehost-search', placeholder: T.search });
        var grid = h('div', { class: 'filehost-grid' });
        var more = h('button', { type: 'button', class: 'button filehost-more', text: T.more });
        var state = { page: 1, pages: 1, folder: '', term: '' };
        lib.appendChild(h('div', { class: 'filehost-bar' }, [folderSel, search]));
        lib.appendChild(grid);
        lib.appendChild(more);

        function load(reset) {
            if (reset) {
                state.page = 1;
                grid.innerHTML = '';
            }

            more.disabled = true;
            ajax('filehost_list', { folder: state.folder, search: state.term, page: state.page }).then(function (data) {
                state.pages = data.total_pages || 1;

                if (reset && data.folders && data.folders.length && !state.term && folderSel.options.length === 1) {
                    data.folders.forEach(function (f) { folderSel.appendChild(h('option', { value: f.fld_id, text: f.name })); });
                }

                (data.files || []).forEach(function (file) {
                    grid.appendChild(h('button', {
                        type: 'button',
                        class: 'filehost-card' + (file.canplay ? '' : ' is-processing'),
                        title: file.title,
                        onclick: function () { onPick({ file_code: file.file_code, title: file.title }); }
                    }, [
                        h('span', { class: 'filehost-thumb' }, [
                            file.thumbnail ? h('img', { src: file.thumbnail, alt: '', loading: 'lazy' }) : null,
                            h('span', { class: 'filehost-len', text: file.canplay ? duration(file.length) : T.processing })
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
        addTab(T.library, lib, true);
        load(true);

        if (C.canUpload) {
            /* ---- Upload ---- */
            var up = h('div', { class: 'filehost-up' });
            var input = h('input', { type: 'file', accept: 'video/*', multiple: 'multiple', hidden: 'hidden' });
            var drop = h('label', { class: 'filehost-drop' }, [input, h('span', { class: 'dashicons dashicons-upload' }), h('span', { text: T.choose })]);
            var list = h('div', { class: 'filehost-list' });
            up.appendChild(drop);
            up.appendChild(list);

            var uploadFiles = function (files) {
                Array.prototype.forEach.call(files, function (file) {
                    var bar = h('i');
                    var label = h('span', { class: 'filehost-row-name', text: file.name });
                    var status = h('span', { class: 'filehost-row-status' });
                    var row = h('div', { class: 'filehost-row' }, [h('div', { class: 'filehost-row-top' }, [label, status]), h('div', { class: 'filehost-progress' }, [bar])]);
                    list.appendChild(row);

                    ajax('filehost_token', {}, 'POST').then(function (tok) {
                        return window.FileHostUploader.upload(file, {
                            token: tok.token,
                            uploadUrl: tok.upload_url,
                            title: file.name.replace(/\.[^.]+$/, ''),
                            onProgress: function (done, all) {
                                var pct = all ? Math.round(done * 100 / all) : 0;
                                bar.style.width = pct + '%';
                                status.textContent = pct + '%';
                            }
                        });
                    }).then(function (video) {
                        status.textContent = '';
                        row.classList.add('is-done');
                        row.querySelector('.filehost-row-top').appendChild(h('button', {
                            type: 'button',
                            class: 'button button-small button-primary',
                            text: T.insert,
                            onclick: function () { onPick({ file_code: video.code, title: file.name.replace(/\.[^.]+$/, '') }); }
                        }));
                    }).catch(function (e) {
                        row.classList.add('is-error');
                        status.textContent = e.message;
                    });
                });
            };

            input.addEventListener('change', function () { uploadFiles(input.files); input.value = ''; });
            drop.addEventListener('dragover', function (e) { e.preventDefault(); drop.classList.add('is-over'); });
            drop.addEventListener('dragleave', function () { drop.classList.remove('is-over'); });
            drop.addEventListener('drop', function (e) { e.preventDefault(); drop.classList.remove('is-over'); uploadFiles(e.dataTransfer.files); });
            addTab(T.upload, up, false);

            /* ---- Import link ---- */
            var imp = h('form', { class: 'filehost-import' });
            var url = h('input', { type: 'url', required: 'required', class: 'regular-text', placeholder: T.linkPlaceholder });
            var impList = h('div', { class: 'filehost-list' });
            imp.appendChild(h('div', { class: 'filehost-bar' }, [url, h('button', { type: 'submit', class: 'button button-primary', text: T.importBtn })]));
            imp.appendChild(impList);
            imp.addEventListener('submit', function (e) {
                e.preventDefault();
                var link = url.value.trim();
                var status = h('span', { class: 'filehost-row-status', text: T.queued });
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
                }).catch(function (err) {
                    row.classList.add('is-error');
                    status.textContent = err.message;
                });
            });
            addTab(T.link, imp, false);
        }

        if (onClose) {
            tabs.appendChild(h('button', { type: 'button', class: 'filehost-close', 'aria-label': T.close, onclick: onClose }, [h('span', { class: 'dashicons dashicons-no-alt' })]));
        }
    }

    /* ---- Modal ---- */
    var modal = null;
    var current = null;

    function open(callback) {
        current = callback;

        if (!modal) {
            modal = h('div', { class: 'filehost-modal', role: 'dialog', 'aria-modal': 'true', 'aria-label': T.title });
            var box = h('div', { class: 'filehost-modal-box' });
            modal.appendChild(box);
            modal.addEventListener('click', function (e) { if (e.target === modal) { close(); } });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal && !modal.hidden) { close(); } });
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
    }

    function close() {
        if (modal) {
            modal.hidden = true;
        }

        document.body.classList.remove('filehost-modal-open');
    }

    window.FileHostPicker = { open: open, close: close, build: buildPicker };

    /* Classic editor button. */
    document.addEventListener('click', function (e) {
        var button = e.target.closest ? e.target.closest('.filehost-insert-button') : null;

        if (!button) {
            return;
        }

        e.preventDefault();
        open(function (video) {
            var code = '[filehost code="' + video.file_code + '"]';

            if (window.wp && window.wp.media && window.wp.media.editor) {
                window.wp.media.editor.insert(code);
            } else if (window.send_to_editor) {
                window.send_to_editor(code);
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
