(function ($) {
    'use strict';
    // Observe successful native uploads without changing the uploader or its queue.
    $(function () {
        // Add New Media uses the short Core response and then fetches an HTML row.
        var items = document.getElementById('media-items');
        if (items && window.ajaxurl) {
            new MutationObserver(function () {
                $(items).find('.filename.new:not(.mqio-read)').each(function () {
                    var item = $(this).addClass('mqio-read');
                    var edit = item.find('a.edit-attachment').attr('href');
                    var id = edit && new URL(edit, document.baseURI).searchParams.get('post');
                    if (!id || !/^\d+$/.test(id)) {
                        return;
                    }
                    $.post(window.ajaxurl, {action: 'get-attachment', id: id}).done(function (result) {
                        var report = result && result.success && result.data.mqioReport;
                        if (report && report.message) {
                            $('<p role="status">').text(report.message).appendTo(item);
                        }
                    });
                });
            }).observe(items, {childList: true, subtree: true});
        }
        var queue = window.wp && wp.Uploader && wp.Uploader.queue;
        if (!queue) {
            return;
        }
        queue.on('add', function (model) {
            model.once('change:mqioReport', function (attachment, report) {
                if (!report || !report.message) {
                    return;
                }
                var list = $('#mqio-results');
                if (!list.length) {
                    list = $('<ul id="mqio-results" role="status" aria-live="polite"></ul>')
                        .css({position: 'fixed', bottom: 100, left: '4vw', zIndex: 160001, pointerEvents: 'none',
                            maxWidth: 'min(420px, 85vw)', maxHeight: '30vh', overflow: 'auto',
                            background: '#fff', color: '#1d2327', boxShadow: '0 1px 8px #0003'})
                        .appendTo(document.body);
                }
                var row = $('<li>').css({padding: 10, margin: 0})
                    .text((attachment.get('filename') || attachment.get('name') || '') + ' — ' + report.message)
                    .prependTo(list);
                window.setTimeout(function () { row.remove(); }, 18000);
            });
        });
    });
}(jQuery));
