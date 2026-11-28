<?php
/** Admin-only test of the configured conference path from the current browser. */
defined('ABSPATH') || exit;

function vwconf_setup_url(): string {
    return admin_url('edit.php?post_type=vwconf_meeting&page=vwconf-settings&tab=setup');
}

function vwconf_setup_settings(): ?array {
    $settings = vwconf_settings();
    foreach (['socket', 'account', 'token'] as $field) {
        if (!is_string($settings[$field] ?? null) || $settings[$field] === '') return null;
    }
    $parts = wp_parse_url($settings['socket']);
    if (empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || !in_array($parts['path'] ?? '', ['', '/'], true)) return null;
    $scheme = $parts['scheme'] ?? '';
    if ($scheme !== 'https' && !($scheme === 'http' && in_array($parts['host'], ['127.0.0.1', 'localhost'], true))) return null;
    if (!preg_match('/\A[A-Za-z0-9_.-]{1,255}\z/', $settings['account'])) return null;
    return $settings;
}

function vwconf_setup_fingerprint(array $settings): string {
    return hash_hmac('sha256', wp_json_encode([$settings['socket'], $settings['account'], $settings['token']]), wp_salt('auth'));
}

/** Reserve a synthetic channel that cannot authorize any real meeting. */
function vwconf_setup_probe(array $settings, int $admin): array {
    if (!user_can($admin, 'manage_options')) return [];
    $id = bin2hex(random_bytes(16));
    $user = 'Setup_' . $admin . '_' . $id;
    $state = ['admin' => $admin, 'proof' => vwconf_setup_fingerprint($settings), 'verified' => false, 'expires' => time() + 120];
    if (!set_transient('vwconf_setup_' . $id, $state, 120)) return [];
    $pin = VWCONF_Tickets::issue(wp_salt('auth'), $settings['account'], $user, vwconf_room(0) . '_' . $id, 'guest', 2, $state['expires'], $state['proof']);
    return ['id' => $id, 'socket' => rtrim($settings['socket'], '/') . '/conference', 'auth' => ['account' => $settings['account'], 'user' => $user, 'pin' => $pin]];
}

function vwconf_setup_verify_callback(array $claims, string $user, array $settings): bool {
    $prefix = vwconf_room(0) . '_';
    $room = $claims['room'];
    if (!str_starts_with($room, $prefix)) return false;
    $id = substr($room, strlen($prefix));
    if (!preg_match('/\A[a-f0-9]{32}\z/', $id)) return false;
    $key = 'vwconf_setup_' . $id;
    $probe = get_transient($key);
    if (!is_array($probe) || $probe['expires'] <= time() || !user_can($probe['admin'], 'manage_options') ||
        $user !== 'Setup_' . $probe['admin'] . '_' . $id || $claims['role'] !== 'guest' ||
        !hash_equals($probe['proof'], $claims['policy'] ?? '') || !hash_equals($probe['proof'], vwconf_setup_fingerprint($settings))) return false;

    if (!$probe['verified']) {
        $probe['verified'] = true;
        set_transient($key, $probe, max(1, $probe['expires'] - time()));
    }
    return true;
}

function vwconf_setup_ajax(): void {
    if (!vwconf_request_is('post')) wp_send_json_error(null, 405);
    if (!current_user_can('manage_options')) wp_send_json_error(null, 403);
    check_ajax_referer('vwconf_first_call', 'nonce');
    nocache_headers();
    $settings = vwconf_setup_settings();
    if (!$settings) wp_send_json_error(null, 409);

    $id = isset($_POST['probe']) && is_string($_POST['probe']) ? sanitize_key(wp_unslash($_POST['probe'])) : '';
    if ($id === '') {
        $probe = vwconf_setup_probe($settings, get_current_user_id());
        if (!$probe) wp_send_json_error(null, 503);
        wp_send_json_success($probe);
    }
    if (!preg_match('/\A[a-f0-9]{32}\z/', $id)) wp_send_json_error(null, 400);
    $probe = get_transient('vwconf_setup_' . $id);
    if (!is_array($probe) || $probe['admin'] !== get_current_user_id() || $probe['expires'] <= time() ||
        !hash_equals($probe['proof'], vwconf_setup_fingerprint($settings))) wp_send_json_error(null, 404);
    wp_send_json_success(['verified' => $probe['verified'] === true]);
}
add_action('wp_ajax_vwconf_setup_check', 'vwconf_setup_ajax');

function vwconf_setup_room(): ?WP_Post {
    $id = absint(get_user_option('vwconf_setup_meeting'));
    $post = $id ? get_post($id) : null;
    if ($post && $post->post_type === 'vwconf_meeting' && $post->post_status === 'publish' &&
        (int) $post->post_author === get_current_user_id() && get_post_meta($id, '_vwconf_setup_room', true) === '1' &&
        vwconf_access_mode($id) === 'private' && preg_match('/\A[a-f0-9]{64}\z/', get_post_meta($id, '_vwconf_access_key', true))) return $post;
    return null;
}

function vwconf_setup_publish_room(int $id): bool {
    $published = wp_update_post(['ID' => $id, 'post_status' => 'publish'], true);
    return !is_wp_error($published) && $published > 0 && get_post_status($id) === 'publish';
}

function vwconf_setup_create_room(): void {
    if (!vwconf_request_is('post')) wp_die(esc_html__('POST is required.', 'videowhisper-video-conference'), '', ['response' => 405]);
    if (!current_user_can('manage_options') || !vwconf_can_manage() || !current_user_can('publish_vwconf_meetings')) {
        wp_die(esc_html__('You cannot create conference rooms.', 'videowhisper-video-conference'), '', ['response' => 403]);
    }
    check_admin_referer('vwconf_setup_create_room');
    if (!vwconf_setup_settings()) {
        wp_safe_redirect(vwconf_setup_url()); exit;
    }
    if (!vwconf_setup_room()) {
        $post = wp_insert_post([
            'post_type' => 'vwconf_meeting',
            'post_status' => 'draft',
            'post_author' => get_current_user_id(),
            'post_title' => __('Private conference test', 'videowhisper-video-conference'),
            'meta_input' => ['_vwconf_setup_room' => '1', '_vwconf_access' => 'private', '_vwconf_guests' => '0', '_vwconf_access_key' => bin2hex(random_bytes(32))],
        ], true);
        if (is_wp_error($post) || !$post || vwconf_access_mode($post) !== 'private' || strlen(get_post_meta($post, '_vwconf_access_key', true)) !== 64 ||
            !vwconf_setup_publish_room($post)) {
            wp_die(esc_html__('The private test room could not be created.', 'videowhisper-video-conference'), '', ['response' => 500]);
        }
        update_user_option(get_current_user_id(), 'vwconf_setup_meeting', $post);
    }
    wp_safe_redirect(vwconf_setup_url()); exit;
}
add_action('admin_post_vwconf_setup_create_room', 'vwconf_setup_create_room');

function vwconf_setup_tab(): void {
    $settings = vwconf_setup_settings();
    $room = vwconf_setup_room();
    ?>
    <section id="vwconf-first-call" data-ajax="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('vwconf_first_call')); ?>">
        <h2><?php esc_html_e('First call checklist', 'videowhisper-video-conference'); ?></h2>
        <ol>
            <li>
                <p><strong><?php esc_html_e('Configure the server', 'videowhisper-video-conference'); ?></strong></p>
                <p><?php echo $settings ? esc_html__('Server and account settings are saved.', 'videowhisper-video-conference') : esc_html__('Save the server origin, account and token before running checks.', 'videowhisper-video-conference'); ?></p>
                <p><a href="<?php echo esc_url(admin_url('edit.php?post_type=vwconf_meeting&page=vwconf-settings&tab=settings')); ?>"><?php esc_html_e('Manual server settings', 'videowhisper-video-conference'); ?></a> · <a href="<?php echo esc_url(admin_url('edit.php?post_type=vwconf_meeting&page=vwconf-settings&tab=connect')); ?>"><?php esc_html_e('VideoWhisper connection', 'videowhisper-video-conference'); ?></a></p>
            </li>
            <li>
                <p><strong><?php esc_html_e('Test signaling, callback and TURN', 'videowhisper-video-conference'); ?></strong></p>
                <p><?php esc_html_e('Runs from this browser against your configured server. The check tests a TURN relay allocation and uses no camera or microphone.', 'videowhisper-video-conference'); ?></p>
                <p><code><?php echo esc_html(rest_url('videowhisper-conference/v1/auth')); ?></code></p>
                <button type="button" class="button button-secondary" data-vwconf-run <?php disabled(!$settings); ?>><?php esc_html_e('Run connection checks', 'videowhisper-video-conference'); ?></button>
                <ul aria-live="polite">
                    <li><strong><?php esc_html_e('Signaling', 'videowhisper-video-conference'); ?></strong> <span data-vwconf-signal><?php esc_html_e('Not checked', 'videowhisper-video-conference'); ?></span></li>
                    <li><strong><?php esc_html_e('Callback', 'videowhisper-video-conference'); ?></strong> <span data-vwconf-callback><?php esc_html_e('Not checked', 'videowhisper-video-conference'); ?></span></li>
                    <li><strong><?php esc_html_e('TURN', 'videowhisper-video-conference'); ?></strong> <span data-vwconf-turn><?php esc_html_e('Not checked', 'videowhisper-video-conference'); ?></span></li>
                </ul>
            </li>
            <li>
                <p><strong><?php esc_html_e('Make a private test call', 'videowhisper-video-conference'); ?></strong></p>
                <p><?php esc_html_e('Open the room and share its invitation with a second participant. Check devices in the lobby, join with consent and confirm you can hear and see each other.', 'videowhisper-video-conference'); ?></p>
                <?php if (!vwconf_site_allows(0)) : ?>
                    <p><?php esc_html_e('Your Access settings require guests to sign in with an allowed role. Use an eligible second account to test.', 'videowhisper-video-conference'); ?></p>
                <?php endif; ?>
                <?php if ($room) : ?>
                    <p><a class="button button-primary" href="<?php echo esc_url(vwconf_meeting_url($room)); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Open private test room', 'videowhisper-video-conference'); ?></a>
                        <a href="<?php echo esc_url(get_edit_post_link($room, 'raw')); ?>"><?php esc_html_e('Manage test room', 'videowhisper-video-conference'); ?></a></p>
                    <p><label for="vwconf-setup-invite"><?php esc_html_e('Test invitation link', 'videowhisper-video-conference'); ?></label><br>
                        <input id="vwconf-setup-invite" class="regular-text" type="url" readonly value="<?php echo esc_url(vwconf_meeting_url($room, true)); ?>">
                        <button type="button" class="button" data-vwconf-copy><?php esc_html_e('Copy invite', 'videowhisper-video-conference'); ?></button>
                        <span data-vwconf-copy-result role="status"></span></p>
                <?php elseif ($settings && vwconf_can_manage() && current_user_can('publish_vwconf_meetings')) : ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="vwconf_setup_create_room">
                        <?php wp_nonce_field('vwconf_setup_create_room'); ?>
                        <button type="submit" class="button button-primary"><?php esc_html_e('Create private test room', 'videowhisper-video-conference'); ?></button>
                    </form>
                <?php endif; ?>
            </li>
        </ol>
    </section>
    <?php
    wp_enqueue_script('vwconf-setup', plugins_url('assets/setup.js', dirname(__DIR__) . '/videowhisper-video-conference.php'), [], VWCONF_VERSION, true);
    wp_add_inline_script('vwconf-setup', 'window.vwconfSetupLabels=' . wp_json_encode([
        'checking' => __('Checking…', 'videowhisper-video-conference'),
        'transport' => __('WebSocket connected. Conference admission was refused or timed out. Verify the account and conference support.', 'videowhisper-video-conference'),
        'unreachable' => __('Could not open the WebSocket. Check the server URL, TLS and network access.', 'videowhisper-video-conference'),
        'ready' => __('Connected to the conference service.', 'videowhisper-video-conference'),
        'verified' => __('This WordPress callback verified the test ticket.', 'videowhisper-video-conference'),
        'callbackFailed' => __('This WordPress site did not verify the test ticket. Check the account token and loginURL, then refresh the signaling account.', 'videowhisper-video-conference'),
        'checkFailed' => __('WordPress could not run the check. Reload the page and confirm the server settings.', 'videowhisper-video-conference'),
        'skipped' => __('Skipped until the conference service connects.', 'videowhisper-video-conference'),
        'turnMissing' => __('The signaling server did not supply a TURN relay. Ask the server operator to configure TURN.', 'videowhisper-video-conference'),
        'turnOK' => __('Allocated a TURN relay from this browser. Confirm media in the private test call.', 'videowhisper-video-conference'),
        'turnFailed' => __('No TURN relay was allocated. Check the relay configuration and try another network.', 'videowhisper-video-conference'),
        'copied' => __('Invitation copied.', 'videowhisper-video-conference'),
        'copyManually' => __('Select and copy the invitation link.', 'videowhisper-video-conference'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';', 'before');
}
