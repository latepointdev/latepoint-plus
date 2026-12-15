/**
 * Courses Admin JS
 * Handles quick-fill, manual add, and session management
 * Uses delegated events to work within LatePoint's dynamically-loaded side panel
 */
(function ($) {
    'use strict';

    var sessionIndex = 0;

    /**
     * Format minutes from midnight to HH:MM
     */
    function formatTime(minutes) {
        var h = Math.floor(minutes / 60);
        var m = minutes % 60;
        return ('0' + h).slice(-2) + ':' + ('0' + m).slice(-2);
    }

    /**
     * Get day name from date string
     */
    function getDayName(dateStr) {
        var days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        var d = new Date(dateStr + 'T12:00:00');
        return days[d.getDay()];
    }

    /**
     * Format date for display
     */
    function formatDate(dateStr) {
        var d = new Date(dateStr + 'T12:00:00');
        return d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
    }

    /**
     * Add a session row to the list
     */
    function addSessionRow(date, startTime, duration) {
        var $container = $('#lp-sessions-container');
        if (!$container.length) return;

        // Recount existing index
        sessionIndex = $container.find('.lp-session-row').length;

        // Check for duplicates
        var exists = false;
        $container.find('.lp-session-row').each(function () {
            if ($(this).data('date') === date &&
                $(this).find('input[name$="[start_time]"]').val() == startTime) {
                exists = true;
                return false;
            }
        });
        if (exists) return;

        var dayName = getDayName(date);
        var formattedDate = formatDate(date);
        var formattedTime = formatTime(parseInt(startTime));

        var html = '<div class="lp-session-row" data-date="' + date + '">' +
            '<input type="hidden" name="sessions[' + sessionIndex + '][date]" value="' + date + '">' +
            '<input type="hidden" name="sessions[' + sessionIndex + '][start_time]" value="' + startTime + '">' +
            '<input type="hidden" name="sessions[' + sessionIndex + '][duration]" value="' + duration + '">' +
            '<div class="lp-session-info">' +
            '  <span class="lp-session-day">' + dayName + '</span>' +
            '  <span class="lp-session-date">' + formattedDate + '</span>' +
            '  <span class="lp-session-time">' + formattedTime + '</span>' +
            '  <span class="lp-session-duration">' + duration + ' min</span>' +
            '</div>' +
            '<a href="#" class="lp-remove-session-btn" title="Remove">' +
            '  <i class="latepoint-icon latepoint-icon-x"></i>' +
            '</a>' +
            '</div>';

        $('#lp-empty-sessions').remove();
        $container.append(html);
        sessionIndex++;
        updateSessionCount();
        sortSessions();
    }

    /**
     * Update session count display
     */
    function updateSessionCount() {
        var count = $('#lp-sessions-container .lp-session-row').length;
        $('#lp-session-count').text(count);
        if (count > 0) {
            $('#lp-clear-sessions-btn').show();
        } else {
            $('#lp-clear-sessions-btn').hide();
            $('#lp-sessions-container').html(
                '<div class="lp-empty-sessions" id="lp-empty-sessions">' +
                '<p style="color:#999; text-align:center; padding:20px;">No sessions added yet. Use Quick Fill or add manually.</p>' +
                '</div>'
            );
        }
    }

    /**
     * Sort session rows by date then time
     */
    function sortSessions() {
        var $container = $('#lp-sessions-container');
        var $rows = $container.find('.lp-session-row');

        $rows.sort(function (a, b) {
            var dateA = $(a).data('date');
            var dateB = $(b).data('date');
            if (dateA !== dateB) return dateA < dateB ? -1 : 1;

            var timeA = parseInt($(a).find('input[name$="[start_time]"]').val());
            var timeB = parseInt($(b).find('input[name$="[start_time]"]').val());
            return timeA - timeB;
        });

        $rows.detach().appendTo($container);
    }

    /**
     * Get the AJAX URL for LatePoint backend calls
     */
    function getAjaxUrl() {
        if (typeof latepoint_timestamped_ajaxurl === 'function') return latepoint_timestamped_ajaxurl();
        if (typeof latepoint_helper !== 'undefined' && latepoint_helper.ajaxurl) return latepoint_helper.ajaxurl;
        if (typeof ajaxurl !== 'undefined') return ajaxurl;
        return '/wp-admin/admin-ajax.php';
    }

    // ===== Quick Fill =====
    $(document).on('click', '#lp-quick-fill-btn', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var $btn = $(this);

        var weekdays = [];
        $('.lp-qf-weekday:checked').each(function () {
            weekdays.push($(this).val());
        });

        if (weekdays.length === 0) {
            if (typeof latepoint_add_notification === 'function') {
                latepoint_add_notification('Please select at least one weekday', 'error');
            } else {
                alert('Please select at least one weekday');
            }
            return;
        }

        var route = $btn.data('route');
        var params = 'weekdays[]=' + weekdays.join('&weekdays[]=') +
            '&weeks=' + encodeURIComponent($('#lp-qf-weeks').val()) +
            '&start_date=' + encodeURIComponent($('#lp-qf-start-date').val()) +
            '&start_time=' + encodeURIComponent($('#lp-qf-time').val()) +
            '&duration=' + encodeURIComponent($('#lp-qf-duration').val()) +
            '&service_id=' + encodeURIComponent($('#lp-course-service').val() || '') +
            '&agent_id=' + encodeURIComponent($('#lp-course-agent').val() || '') +
            '&location_id=' + encodeURIComponent($('#lp-course-location').val() || '');

        var data = {
            action: 'latepoint_route_call',
            route_name: route,
            params: params,
            return_format: 'json'
        };

        // Add nonce
        if (typeof latepoint_helper !== 'undefined' && latepoint_helper.nonces) {
            data._wpnonce = latepoint_helper.nonces.backend;
        }

        $btn.addClass('os-loading');

        $.ajax({
            url: getAjaxUrl(),
            type: 'POST',
            data: data,
            dataType: 'json',
            success: function (response) {
                $btn.removeClass('os-loading');
                if (response.status === 'success' && response.dates) {
                    response.dates.forEach(function (d) {
                        addSessionRow(d.date, d.start_time, d.duration);
                    });
                    var msg = response.dates.length + ' sessions generated';
                    if (response.holidays_skipped > 0) {
                        msg += ' (' + response.holidays_skipped + ' holidays skipped)';
                    }
                    if (typeof latepoint_add_notification === 'function') {
                        latepoint_add_notification(msg, 'success');
                    }
                } else {
                    var errMsg = response.message || 'Error generating sessions';
                    if (typeof latepoint_add_notification === 'function') {
                        latepoint_add_notification(errMsg, 'error');
                    } else {
                        alert(errMsg);
                    }
                }
            },
            error: function () {
                $btn.removeClass('os-loading');
                if (typeof latepoint_add_notification === 'function') {
                    latepoint_add_notification('Error generating sessions', 'error');
                }
            }
        });
    });

    // ===== Manual Add =====
    $(document).on('click', '#lp-add-session-btn', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var date = $('#lp-manual-date').val();
        var startTime = $('#lp-manual-time').val();
        var duration = $('#lp-manual-duration').val();

        if (!date) {
            if (typeof latepoint_add_notification === 'function') {
                latepoint_add_notification('Please select a date', 'error');
            } else {
                alert('Please select a date');
            }
            return;
        }

        addSessionRow(date, startTime, duration);
    });

    // ===== Remove Session =====
    $(document).on('click', '.lp-remove-session-btn', function (e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).closest('.lp-session-row').fadeOut(200, function () {
            $(this).remove();
            updateSessionCount();
        });
    });

    // ===== Clear All =====
    $(document).on('click', '#lp-clear-sessions-btn', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (confirm('Remove all sessions?')) {
            $('#lp-sessions-container .lp-session-row').remove();
            updateSessionCount();
        }
    });

    // ===== Materials Upload (WordPress Media Library) =====
    var materialIndex = $('#lp-materials-list .lp-material-row').length;

    $(document).on('click', '#lp-add-material-btn', function (e) {
        e.preventDefault();
        e.stopPropagation();

        // Open WordPress media frame
        var frame = wp.media({
            title: 'Select Course Material',
            button: { text: 'Add Material' },
            multiple: true
        });

        frame.on('select', function () {
            var attachments = frame.state().get('selection').toJSON();
            attachments.forEach(function (attachment) {
                var name = attachment.title || attachment.filename;
                var url = attachment.url;
                var type = attachment.subtype || attachment.type || '';
                var html = '<div class="lp-material-row" style="display:flex; align-items:center; gap:8px; padding:8px 12px; background:#fff; border:1px solid #e8ecf1; border-radius:8px; margin-bottom:6px;">' +
                    '<i class="latepoint-icon latepoint-icon-file-text"></i>' +
                    '<span style="flex:1; font-size:13px;">' + $('<span>').text(name).html() + '</span>' +
                    '<input type="hidden" name="course_materials[' + materialIndex + '][name]" value="' + $('<span>').text(name).html() + '">' +
                    '<input type="hidden" name="course_materials[' + materialIndex + '][url]" value="' + $('<span>').text(url).html() + '">' +
                    '<input type="hidden" name="course_materials[' + materialIndex + '][type]" value="' + $('<span>').text(type).html() + '">' +
                    '<a href="#" class="lp-remove-material-btn" style="color:#e53935; font-size:16px;">' +
                    '<i class="latepoint-icon latepoint-icon-x"></i></a>' +
                    '</div>';
                $('#lp-materials-list').append(html);
                materialIndex++;
            });
        });

        frame.open();
    });

    $(document).on('click', '.lp-remove-material-btn', function (e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).closest('.lp-material-row').remove();
    });

    // ===== Pricing Type Toggle =====
    $(document).on('change', '#lp-course-pricing-type', function () {
        var val = $(this).val();
        if (val === 'per_session') {
            $('#lp-fixed-price-row').hide();
            $('#lp-per-session-price-row').show();
        } else {
            $('#lp-fixed-price-row').show();
            $('#lp-per-session-price-row').hide();
        }
    });

    // ===== Location Type Toggle =====
    $(document).on('change', '#lp-course-location-type', function () {
        var val = $(this).val();
        if (val === 'onsite') {
            $('#lp-course-online-fields').hide();
            $('#lp-course-onsite-fields').show();
        } else {
            $('#lp-course-online-fields').show();
            $('#lp-course-onsite-fields').hide();
        }
    });

    // ===== Un-enroll Attendee =====
    $(document).on('click', '.lp-unenroll-btn', function (e) {
        e.preventDefault();
        e.stopPropagation();

        if (!confirm('Un-enroll this customer from the course?')) return;

        var $btn = $(this);
        var $row = $btn.closest('.lp-attendee-row');
        var enrolmentId = $btn.data('enrolment-id');

        var route = 'courses__unenroll';
        var data = {
            action: 'latepoint_route_call',
            route_name: route,
            params: { enrolment_id: enrolmentId },
            return_format: 'json'
        };

        if (typeof latepoint_helper !== 'undefined' && latepoint_helper.nonces) {
            data._wpnonce = latepoint_helper.nonces.backend;
        }

        $btn.addClass('os-loading');

        $.ajax({
            url: getAjaxUrl(),
            type: 'POST',
            data: data,
            dataType: 'json',
            success: function (response) {
                if (response && response.status === 'success') {
                    $row.css({ opacity: 0.4 });
                    $row.find('.lp-unenroll-btn').remove();
                    $row.find('span[style*="e8f5e9"]').css({ background: '#fce4ec', color: '#c62828' }).text('Cancelled');
                    if (typeof latepoint_add_notification === 'function') {
                        latepoint_add_notification(response.message, 'success');
                    }
                } else {
                    if (typeof latepoint_add_notification === 'function') {
                        latepoint_add_notification(response.message || 'Error', 'error');
                    }
                }
                $btn.removeClass('os-loading');
            },
            error: function () {
                $btn.removeClass('os-loading');
            }
        });
    });

    // ===== Reload callback (used by delete action in index) =====
    window.latepoint_reload_after = function (response) {
        if (response.status === 'success') {
            setTimeout(function () { location.reload(); }, 300);
        }
    };

    // ===== After Save =====
    window.latepoint_course_saved = function (response) {
        if (response && response.status === 'success') {
            if (typeof latepoint_add_notification === 'function') {
                latepoint_add_notification(response.message, 'success');
            }
            // Close the side panel
            jQuery('.latepoint-side-panel-w').remove();
            // Reload the page after a short delay so notification is visible
            setTimeout(function () { location.reload(); }, 1000);
        }
    };

})(jQuery);
