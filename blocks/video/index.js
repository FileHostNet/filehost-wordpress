/* FileHost Video block: a FileHost.net player, rendered on the server (filehost_render_block). */
(function (wp) {
    'use strict';

    var el = wp.element.createElement;
    var __ = wp.i18n.__;
    var be = wp.blockEditor;
    var c = wp.components;
    var cfg = window.FileHostBlock || { embedBase: 'https://filehost.net/e/' };

    function codeFrom(value) {
        value = String(value || '').trim();
        var m = value.match(/\/(?:[a-z]{2}\/)?(?:v|e|d)\/([A-Za-z0-9_-]{4,64})/);

        if (m) {
            return m[1];
        }

        return /^[A-Za-z0-9_-]{4,64}$/.test(value) ? value : '';
    }

    function pick(setAttributes) {
        if (window.FileHostPicker) {
            window.FileHostPicker.open(function (video) {
                setAttributes({ code: video.file_code, title: video.title || '' });
            });
        }
    }

    // The FileHost mark, in the list of blocks and on the block.
    var mark = el('svg', { viewBox: '0 0 32 32', width: 24, height: 24, 'aria-hidden': true },
        el('rect', { width: 32, height: 32, rx: 7, fill: '#2a62ff' }),
        el('g', { fill: '#fff', transform: 'translate(16 16) scale(.64) translate(-16 -16) skewX(-14) translate(3.24 0)' },
            el('rect', { x: 6, y: 4, width: 6.5, height: 24, rx: 1.2 }),
            el('path', { d: 'M15.2 4h12.3l-2.5 6.5h-9.8a1.2 1.2 0 0 1-1.2-1.2V5.2A1.2 1.2 0 0 1 15.2 4ZM15.2 13.5h8.3L21 20h-5.8a1.2 1.2 0 0 1-1.2-1.2v-4.1a1.2 1.2 0 0 1 1.2-1.2Z' })
        )
    );

    wp.blocks.registerBlockType('filehost/video', {
        icon: mark,
        edit: function (props) {
            var a = props.attributes;
            var set = props.setAttributes;
            var blockProps = be.useBlockProps ? be.useBlockProps() : {};
            var draft = wp.element.useState('');
            // What is not set on the block comes from Settings > FileHost, as on the page.
            var responsive = a.responsive === undefined ? cfg.responsive !== false : a.responsive;
            var width = a.width || cfg.width || 640;
            var height = a.height || cfg.height || 360;

            var inspector = el(be.InspectorControls, null,
                el(c.PanelBody, { title: __('Player', 'filehost-video') },
                    el(c.ToggleControl, { label: __('Full width', 'filehost-video'), checked: responsive, onChange: function (v) { set({ responsive: v }); } }),
                    el(c.TextControl, { type: 'number', label: __('Width', 'filehost-video'), value: a.width || '', onChange: function (v) { set({ width: parseInt(v, 10) || 0 }); } }),
                    el(c.TextControl, { type: 'number', label: __('Height', 'filehost-video'), value: a.height || '', onChange: function (v) { set({ height: parseInt(v, 10) || 0 }); } }),
                    a.code ? el(c.Button, { variant: 'secondary', onClick: function () { set({ code: '', title: '' }); } }, __('Change video', 'filehost-video')) : null
                )
            );

            if (!a.code) {
                return el('div', blockProps, inspector,
                    el(c.Placeholder, { icon: mark, label: __('FileHost Video', 'filehost-video') },
                        cfg.hasKey === false
                            ? el('a', { href: cfg.settingsUrl }, __('Add your API key', 'filehost-video'))
                            : cfg.canPick === false ? null : el(c.Button, { variant: 'primary', onClick: function () { pick(set); } }, __('Choose or upload', 'filehost-video')),
                        el('form', {
                            className: 'filehost-block-paste',
                            onSubmit: function (e) {
                                e.preventDefault();
                                var code = codeFrom(draft[0]);

                                if (code) {
                                    set({ code: code });
                                }
                            }
                        },
                            el('input', { type: 'text', className: 'components-text-control__input', placeholder: __('FileHost.net link or code', 'filehost-video'), value: draft[0], onChange: function (e) { draft[1](e.target.value); } }),
                            el(c.Button, { variant: 'secondary', type: 'submit' }, __('Embed', 'filehost-video'))
                        )
                    )
                );
            }

            var frame = responsive
                ? { position: 'absolute', inset: 0, width: '100%', height: '100%', border: 0 }
                : { width: width, maxWidth: '100%', height: height, border: 0 };
            frame.pointerEvents = props.isSelected ? 'auto' : 'none';

            return el('div', blockProps, inspector,
                el('div', { style: responsive ? { position: 'relative', width: '100%', paddingTop: (height / width * 100) + '%' } : {} },
                    el('iframe', { src: cfg.embedBase + encodeURIComponent(a.code), title: a.title || 'FileHost.net', style: frame, allowFullScreen: true })
                )
            );
        },
        save: function () {
            return null;
        }
    });
}(window.wp));
