/* FileHost Video: the FileHost players box of a movie or episode, and Tools > FileHost players. */
(function () {
    'use strict';

    var box = document.querySelector('.filehost-dp');

    function call(action, params) {
        var body = new URLSearchParams(Object.assign({ action: action, nonce: box.getAttribute('data-nonce'), post: box.getAttribute('data-post') }, params));

        return fetch(box.getAttribute('data-ajax'), { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); });
    }

    function done(json) {
        if (json && json.success) {
            box.querySelector('.filehost-dp-list').innerHTML = json.data.list;
        } else if (json && json.data && json.data.message) {
            window.alert(json.data.message);
        }
    }

    if (box) {
        box.addEventListener('click', function (e) {
            if (e.target.matches('[data-filehost-dp-add]') && window.FileHostPicker) {
                window.FileHostPicker.open(function (video) {
                    call('filehost_dp_add', { code: video.file_code, label: box.querySelector('.filehost-dp-label').value }).then(done);
                });
            }

            var remove = e.target.getAttribute('data-filehost-dp-remove');

            if (remove) {
                call('filehost_dp_remove', { code: remove }).then(done);
            }
        });
    }

    var form = document.querySelector('form.filehost-match');

    if (!form) {
        return;
    }

    var pairs = function () { return Array.prototype.slice.call(form.querySelectorAll('.filehost-pair')); };

    form.addEventListener('change', function (e) {
        if (e.target.matches('.filehost-pairs-all')) {
            pairs().forEach(function (c) { c.checked = e.target.checked; });
        }
    });

    // One field for all pairs: PHP drops the fields after max_input_vars (1000 by default).
    form.addEventListener('submit', function () {
        var field = form.querySelector('input[name="pairs"]') || form.appendChild(document.createElement('input'));
        field.type = 'hidden';
        field.name = 'pairs';
        field.value = pairs().filter(function (c) { return c.checked; }).map(function (c) { return c.value; }).join(',');
        pairs().forEach(function (c) { c.disabled = true; });
    });

    window.addEventListener('pageshow', function () {
        pairs().forEach(function (c) { c.disabled = false; });
    });
}());
