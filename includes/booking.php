<?php
/** Event-backed room admission through Appointment Booking. */
defined('ABSPATH') || exit;

use VideoWhisper\AppointmentBooking\Integration;

function vwconf_booking_available(): bool {
    return (!is_callable([Integration::class, 'companion_enabled_v1']) || Integration::companion_enabled_v1('videowhisper-video-conference')) &&
        is_callable([Integration::class, 'bind_event_resource_v1']) &&
        is_callable([Integration::class, 'event_admission_for_v1']) && is_callable([Integration::class, 'event_resource_matches_v1']);
}

/** The active signaling protocol supplies total participants, including the host. */
function vwconf_booking_profile(int $meeting): array {
    $default_profile = ['version' => 1, 'participants' => (int) vwconf_app_settings()['participants']];
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Versioned VideoWhisper conference extension.
    $profile = apply_filters('videowhisper_conference_room_capacity_v1', $default_profile, $meeting);
    if (is_array($profile) && ($profile['version'] ?? null) === 2 &&
        is_int($profile['participants'] ?? null) && $profile['participants'] >= 2 && $profile['participants'] <= 8) {
        return ['version' => 2, 'participants' => $profile['participants']];
    }
    return $default_profile;
}

function vwconf_booking_binding(int $meeting): array {
    $binding = get_post_meta($meeting, '_vwconf_booking', true);
    return is_array($binding) ? $binding : [];
}

/** A trusted optional companion supplies the managed media renderer and availability probe. */
function vwconf_managed_seminar_v1(): ?array {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Versioned managed-media extension.
    $provider = apply_filters('videowhisper_conference_managed_seminar_v1', null);
    if (!is_array($provider) || !is_callable($provider['ready'] ?? null) || !is_callable($provider['render'] ?? null)) return null;
    return $provider;
}

/** Create a members-only room on behalf of the current companion dashboard user. */
function vwconf_create_session_room_v1(string $title, string $slug, ?int $ends, bool $seminar = false) {
    if (!vwconf_can_manage() || !current_user_can('publish_vwconf_meetings')) return new WP_Error('vwconf_denied');
    if ($seminar) {
        $provider = vwconf_managed_seminar_v1();
        if ($ends !== null || !$provider || !($provider['ready'])()) return new WP_Error('vwconf_unconfigured');
    }
    $settings = vwconf_settings();
    if (!$seminar && (empty($settings['socket']) || empty($settings['account']) || empty($settings['token']))) return new WP_Error('vwconf_unconfigured');
    $meta = ['_vwconf_access' => 'members', '_vwconf_guests' => '0', '_vwconf_companion_room' => '1'];
    if ($seminar) $meta['_vwconf_managed_seminar'] = '1';
    if ($ends !== null) $meta['_vwconf_session_end'] = $ends;
    return wp_insert_post(wp_slash([
        'post_title' => $title, 'post_name' => $slug, 'post_type' => 'vwconf_meeting', 'post_status' => 'draft',
        'post_author' => get_current_user_id(), 'meta_input' => $meta,
    ]), true);
}

/** Prepare a native booking binding before the companion publishes the room. */
function vwconf_prepare_session_booking_v1(int $id, string $occurrence, int $page): int {
    $post = get_post($id);
    if (!$post || $post->post_type !== 'vwconf_meeting' || (int) $post->post_author !== get_current_user_id() ||
        $post->post_status !== 'draft' || !vwconf_can_manage($id) || !vwconf_booking_available() ||
        !Integration::event_url_v1($occurrence, $page)) return 0;
    $seminar = (bool) get_post_meta($id, '_vwconf_managed_seminar', true);
    if ($seminar) {
        $provider = vwconf_managed_seminar_v1();
        if (!$provider || !($provider['ready'])()) return 0;
    }
    $profile = $seminar ? ['version' => 3, 'participants' => 7] : vwconf_booking_profile($id);
    $binding = ['occurrence' => $occurrence, 'page' => $page, 'host' => get_current_user_id(), 'resource' => ($seminar ? 'ppv-seminar:' : 'ppv-conference:') . $id] + $profile;
    update_post_meta($id, '_vwconf_booking', $binding);
    update_post_meta($id, '_vwconf_booking_occurrence', $occurrence);
    return vwconf_booking_binding($id) === $binding && get_post_meta($id, '_vwconf_booking_occurrence', true) === $occurrence
        ? $profile['participants'] - 1 : 0;
}

function vwconf_session_remaining(int $id): ?int {
    if (!metadata_exists('post', $id, '_vwconf_session_end')) return null;
    $ends = (int) get_post_meta($id, '_vwconf_session_end', true);
    return $ends ? max(0, $ends - time()) : HOUR_IN_SECONDS;
}

function vwconf_companion_access(int $id, int $member, ?array $revision = null): bool {
    if (!get_post_meta($id, '_vwconf_companion_room', true)) return true;
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public companion authorization contract.
    return true === apply_filters('videowhisper_conference_companion_access_v1', false, $id, $member, $revision);
}

function vwconf_booking_form(WP_Post $meeting): string {
    if ($meeting->post_status !== 'publish' || (int) $meeting->post_author !== get_current_user_id() || !vwconf_can_manage($meeting->ID)) return '';
    if (get_post_meta($meeting->ID, '_vwconf_managed_seminar', true)) return '';
    $binding = vwconf_booking_binding($meeting->ID);
    if (!vwconf_booking_available()) {
        return $binding ? '<p>' . esc_html__('Activate Appointment Booking to open reservations for this conference.', 'videowhisper-video-conference') . '</p>' : '';
    }
    $profile = vwconf_booking_profile($meeting->ID);
    $seats = $profile['participants'] - 1;
    ob_start(); ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="vwconf-manage-form">
        <h3><?php esc_html_e('Conference reservations', 'videowhisper-video-conference'); ?></h3>
        <p><?php
            /* translators: 1: maximum attendee seats, 2: total room participants including the host. */
            echo esc_html(sprintf(__('Up to %1$d attendee seats. The room allows %2$d people including the host.', 'videowhisper-video-conference'), $seats, $profile['participants']));
        ?></p>
        <input type="hidden" name="action" value="vwconf_save_booking">
        <input type="hidden" name="meeting_id" value="<?php echo absint($meeting->ID); ?>">
        <input type="hidden" name="return_page" value="<?php echo absint(vwconf_current_management_page()); ?>">
        <?php wp_nonce_field('vwconf_save_booking_' . $meeting->ID); ?>
        <p><label><?php esc_html_e('Booking event', 'videowhisper-video-conference'); ?>
            <select name="occurrence" required><option value=""></option>
            <?php foreach (Integration::hosted_events_v1() as $event) {
                if ($event['start_utc'] <= time() || $event['capacity'] > $seats ||
                    ($binding && $binding['occurrence'] !== $event['occurrence_id'])) continue;
                echo '<option value="' . esc_attr($event['occurrence_id']) . '"' . selected($binding['occurrence'] ?? '', $event['occurrence_id'], false) . '>' .
                    esc_html($event['title'] . ' · ' . wp_date(get_option('date_format') . ' ' . get_option('time_format'), $event['start_utc'])) . '</option>';
            } ?>
            </select></label></p>
        <p><label><?php esc_html_e('Event registration page', 'videowhisper-video-conference'); ?>
            <select name="page" required><option value=""></option>
            <?php foreach (Integration::event_pages_v1() as $id => $title) {
                echo '<option value="' . absint($id) . '"' . selected($binding['page'] ?? 0, $id, false) . '>' . esc_html($title) . '</option>';
            } ?>
            </select></label></p>
        <p><?php esc_html_e('Choose an event you host and a published registration page. Attendees need a signed-in account. Private rooms also require the original invitation key.', 'videowhisper-video-conference'); ?></p>
        <button type="submit"><?php esc_html_e('Connect reservations', 'videowhisper-video-conference'); ?></button>
    </form>
    <?php return ob_get_clean();
}

function vwconf_booking_save(): void {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The room-scoped nonce follows.
    $id = isset($_POST['meeting_id']) && is_string($_POST['meeting_id']) ? absint(wp_unslash($_POST['meeting_id'])) : 0;
    check_admin_referer('vwconf_save_booking_' . $id);
    $meeting = get_post($id);
    if (!vwconf_request_is('post') || !$meeting || $meeting->post_type !== 'vwconf_meeting' ||
        $meeting->post_status !== 'publish' || get_current_user_id() !== (int) $meeting->post_author ||
        !vwconf_can_manage($id) || !vwconf_booking_available() || get_post_meta($id, '_vwconf_managed_seminar', true)) {
        wp_die(esc_html__('You cannot connect reservations for this conference.', 'videowhisper-video-conference'), '', ['response' => 403]);
    }
    $event = isset($_POST['occurrence']) && is_string($_POST['occurrence']) ? sanitize_text_field(wp_unslash($_POST['occurrence'])) : '';
    $page = isset($_POST['page']) && is_string($_POST['page']) ? absint(wp_unslash($_POST['page'])) : 0;
    $return = isset($_POST['return_page']) && is_string($_POST['return_page']) ? absint(wp_unslash($_POST['return_page'])) : 0;
    if (!Integration::event_url_v1($event, $page)) vwconf_management_result('booking_failed', $return);
    $profile = vwconf_booking_profile($id);
    $next = ['occurrence' => $event, 'page' => $page, 'host' => get_current_user_id()] + $profile;
    global $wpdb;
    $lock = hash('sha256', DB_NAME . ':' . $wpdb->postmeta . ':vwconf_booking:' . $id);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Serialize native room assignment.
    if (1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock))) vwconf_management_result('booking_failed', $return);
    $result = 'booking_failed';
    try {
        wp_cache_delete($id, 'post_meta');
        $old = vwconf_booking_binding($id);
        if (!$old || array_diff_key($old, ['page' => true]) === array_diff_key($next, ['page' => true])) {
            // Gate the room before Booking commits. A retry can repair an interrupted initial save.
            $saved = $old === $next || update_post_meta($id, '_vwconf_booking', $next);
            if ($saved) {
                $bound = Integration::bind_event_resource_v1($event, 'conference:' . $id, $profile['participants'] - 1);
                if ($bound === true) {
                    update_post_meta($id, '_vwconf_booking_occurrence', $event);
                    $result = 'booking_saved';
                }
                elseif (!$old) delete_post_meta($id, '_vwconf_booking', $next);
                else update_post_meta($id, '_vwconf_booking', $old, $next);
            }
        }
    } finally {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release this room's lock.
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
    vwconf_management_result($result, $return);
}
add_action('admin_post_vwconf_save_booking', 'vwconf_booking_save');

function vwconf_booking_seat(WP_Post $meeting, array $binding, int $member, int $revision, int $seat_revision): ?array {
    if (!vwconf_booking_available() || $member < 1 || $meeting->post_type !== 'vwconf_meeting' || $meeting->post_status !== 'publish' ||
        (int) $meeting->post_author !== ($binding['host'] ?? null)) return null;
    $seminar = !empty(get_post_meta($meeting->ID, '_vwconf_managed_seminar', true));
    if ($seminar && (!vwconf_managed_seminar_v1() || ($binding['resource'] ?? '') !== 'ppv-seminar:' . $meeting->ID)) return null;
    $profile = $seminar ? ['version' => 3, 'participants' => 7] : vwconf_booking_profile($meeting->ID);
    if ($profile['version'] !== $binding['version'] || $profile['participants'] < $binding['participants']) return null;
    if (!Integration::event_resource_matches_v1($binding['occurrence'], $binding['resource'] ?? 'conference:' . $meeting->ID, $binding['participants'] - 1)) return null;
    $seat = Integration::event_admission_for_v1($binding['occurrence'], $member, $revision, $seat_revision);
    if (is_wp_error($seat) || $seat['capacity'] >= $binding['participants']) return null;
    $role = $seat['role'] === 'host' ? 'host' : 'guest';
    return vwconf_claim_allowed($meeting, $member, $role) ? $seat + ['conference_role' => $role] : null;
}

function vwconf_booking_admission_page(WP_Post $meeting, array $binding): array {
    $seat = vwconf_booking_available() ? Integration::event_seat_v1($binding['occurrence']) : null;
    $active = is_array($seat) ? vwconf_booking_seat($meeting, $binding, get_current_user_id(), $seat['event_revision'], $seat['seat_revision']) : null;
    if ($active) return $active;
    $registration = vwconf_booking_available() ? Integration::event_url_v1($binding['occurrence'], $binding['page']) : '';
    $waiting = is_array($seat) && $seat['event_status'] === 'open' && in_array($seat['seat_status'], ['host', 'confirmed'], true) && $seat['start_utc'] > time();
    status_header($waiting ? 200 : 403);
    $message = __('This conference requires a current reservation and a signed-in account.', 'videowhisper-video-conference');
    if ($waiting) {
        /* translators: %s: conference start date and time in the site time zone. */
        $message = sprintf(__('Your conference opens at %s. Return to this page to join.', 'videowhisper-video-conference'),
            wp_date(get_option('date_format') . ' ' . get_option('time_format') . ' (T)', $seat['start_utc']));
    }
    ?><!doctype html><html <?php language_attributes(); ?>><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php esc_html_e('Conference reservations', 'videowhisper-video-conference'); ?></title></head><body><main>
    <h1><?php esc_html_e('Conference reservations', 'videowhisper-video-conference'); ?></h1><p><?php echo esc_html($message); ?></p>
    <?php if (!$waiting && $registration): ?><p><a href="<?php echo esc_url($registration); ?>"><?php esc_html_e('View event registration', 'videowhisper-video-conference'); ?></a></p><?php endif; ?>
    </main></body></html><?php
    exit;
}

function vwconf_booking_nonce(int $meeting, int $revision, int $seat): string {
    return 'vwconf_booking_' . $meeting . '_' . $revision . '_' . $seat . '_' . vwconf_access_policy($meeting);
}

function vwconf_booking_check(): void {
    nocache_headers();
    header('Cache-Control: private, no-store, max-age=0');
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Verify the tuple-scoped WordPress session nonce below.
    $id = isset($_POST['meeting']) && is_string($_POST['meeting']) ? absint(wp_unslash($_POST['meeting'])) : 0;
    $rev = isset($_POST['revision']) && is_string($_POST['revision']) ? absint(wp_unslash($_POST['revision'])) : 0;
    $sr = isset($_POST['seat']) && is_string($_POST['seat']) ? absint(wp_unslash($_POST['seat'])) : 0;
    $nonce = isset($_POST['_wpnonce']) && is_string($_POST['_wpnonce']) ? sanitize_text_field(wp_unslash($_POST['_wpnonce'])) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    $post = $id ? get_post($id) : null;
    $binding = $post ? vwconf_booking_binding($id) : [];
    $valid = $post && $post->post_type === 'vwconf_meeting' && vwconf_request_is('post') &&
        wp_verify_nonce($nonce, vwconf_booking_nonce($id, $rev, $sr)) &&
        vwconf_companion_access($id, get_current_user_id(), $binding ? [$rev, $sr] : null);
    if ($valid && !$binding && !$rev && !$sr && vwconf_can_join($post)) {
        $seconds = vwconf_session_remaining($id);
        if ($seconds) {
            vwconf_companion_activity($id);
            wp_send_json_success(['milliseconds' => min(5000, $seconds * 1000)]);
        }
    }
    $seat = $valid && $binding ? vwconf_booking_seat($post, $binding, get_current_user_id(), $rev, $sr) : null;
    if (!$seat) wp_send_json_error(null, 403);
    if ($seat['conference_role'] === 'host') vwconf_companion_activity($id);
    wp_send_json_success(['milliseconds' => max(0, min(5000, (int) floor($seat['end_utc'] * 1000 - microtime(true) * 1000)))]);
}
function vwconf_companion_activity(int $id): void {
    if (!get_post_meta($id, '_vwconf_companion_room', true)) return;
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public companion activity notification.
    do_action('videowhisper_conference_companion_activity_v1', $id, get_current_user_id());
}
add_action('wp_ajax_vwconf_booking_check', 'vwconf_booking_check');
add_action('wp_ajax_nopriv_vwconf_booking_check', 'vwconf_booking_check');

/** Check signed revisions against the authenticated signaling callback's member. */
function vwconf_booking_callback(WP_Post $meeting, array $claim, int $member): ?array {
    $binding = vwconf_booking_binding($meeting->ID);
    $revision = $claim['booking'] ?? [];
    if (!$binding) return $revision ? null : $claim;
    $seat = $revision ? vwconf_booking_seat($meeting, $binding, $member, $revision[0], $revision[1]) : null;
    if (!$seat || $claim['role'] !== $seat['conference_role']) return null;
    unset($claim['booking']);
    $claim['version'] = $binding['version'];
    $claim['maxParticipants'] = $binding['participants'];
    if ($claim['version'] === 2) {
        $claim['capture'] = ['width' => 640, 'height' => 360, 'frameRate' => 15, 'videoBitrate' => 180, 'audioBitrate' => 32];
    }
    return $claim;
}

function vwconf_booking_event_link(string $url, string $event, int $site): string {
    if ($url || $site !== get_current_blog_id()) return $url;
    $rooms = get_posts(['post_type' => 'vwconf_meeting', 'post_status' => 'publish', 'numberposts' => 1,
        'vwconf_booking_query' => true,
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Match the dedicated occurrence marker, never expose other room metadata.
        'meta_query' => [['key' => '_vwconf_booking_occurrence', 'value' => $event]]]);
    return $rooms ? vwconf_meeting_url($rooms[0]) : '';
}
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public Booking companion contract.
add_filter('videowhisper_appointment_booking_event_link_v1', 'vwconf_booking_event_link', 10, 3);
