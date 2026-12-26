/* FileHost Video: Tools > FileHost offload. One video at a time, except the refresh, which asks for all. */
(function () {
    'use strict';

    var root = document.getElementById('filehost-offload');
    var ajax = root.getAttribute('data-ajax');
    var nonce = root.getAttribute('data-nonce');

    function call(action, id) {
        var body = new URLSearchParams({ action: action, nonce: nonce, id: id });

        return fetch(ajax, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); });
    }

    function replaceRow(id, html) {
        var row = root.querySelector('tr[data-id="' + id + '"]');

        if (row && html) {
            row.outerHTML = html;
        }
    }

    // Stops at the hourly limit of the API: the videos left stay as they are.
    function run(action, ids) {
        var stopped = false;

        return ids.reduce(function (p, id) {
            return p.then(function () {
                if (stopped) {
                    return null;
                }

                return call(action, id).then(function (json) {
                    var data = (json && json.data) || {};

                    if (data.row) {
                        replaceRow(id, data.row);
                    }

                    if (data.rows) {
                        Object.keys(data.rows).forEach(function (k) { replaceRow(k, data.rows[k]); });
                    }

                    if (data.message) {
                        window.alert(data.message);
                    }

                    stopped = !!data.stop;
                });
            });
        }, Promise.resolve());
    }

    function values(selector, attribute) {
        return Array.prototype.map.call(root.querySelectorAll(selector), function (node) { return node.getAttribute(attribute); });
    }

    root.addEventListener('click', function (e) {
        var t = e.target;

        if (t.matches('[data-filehost-all]')) {
            root.querySelectorAll('tbody input[type=checkbox]').forEach(function (c) { c.checked = t.checked; });
        }

        if (t.matches('[data-filehost-send]')) {
            run('filehost_offload_start', values('tbody input[type=checkbox]:checked', 'value'));
        }

        if (t.matches('[data-filehost-refresh]')) {
            var pending = values('tbody tr[data-pending]', 'data-id');

            if (pending.length) {
                run('filehost_offload_refresh', [pending.join(',')]);
            }
        }

        if (t.matches('[data-filehost-replace]')) {
            run('filehost_offload_replace', [t.getAttribute('data-id')]);
        }

        if (t.matches('[data-filehost-delete]') && window.confirm(t.getAttribute('data-confirm'))) {
            run('filehost_offload_delete', [t.getAttribute('data-id')]);
        }
    });
}());
