<?php
/** Generated streaming account client v1; source wordpress/tools/connect, revision d7a34d5affb1. */
namespace VWCONF\StreamingConnect;
defined( 'ABSPATH' ) || exit;

/** Shared CRM transport and native WordPress Connect controls. */
trait ConnectCore {
    private static function provider(): string {
        return 'https://consult.videowhisper.com';
    }

    /** The adapter supplies only its fixed CRM routes. Credentials stay server-side. */
    private static function provider_json( string $route, ?array $payload, int $timeout, array $headers = array() ): array {
        $url = self::provider() . '/wp-json/video-live-support/v1/' . $route;
        $arguments = array(
            'timeout' => $timeout,
            'redirection' => 0,
            'limit_response_size' => 262144,
            'headers' => array( 'Content-Type' => 'application/json' ) + $headers,
        );
        if ( null === $payload ) {
            $response = wp_safe_remote_get( $url, $arguments );
        } else {
            $arguments['body'] = wp_json_encode( $payload );
            if ( ! is_string( $arguments['body'] ) ) throw new \RuntimeException( 'provider' );
            $response = wp_safe_remote_post( $url, $arguments );
        }
        if ( is_wp_error( $response ) ) throw new \RuntimeException( 'network' );

        return array( wp_remote_retrieve_response_code( $response ), json_decode( wp_remote_retrieve_body( $response ), true ) );
    }

    private static function connect_post( string $nonce ): array {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'You cannot manage this connection.', 'videowhisper-video-conference' ), '', array( 'response' => 403 ) );
        $method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
        if ( 'post' !== $method ) wp_die( esc_html__( 'POST is required.', 'videowhisper-video-conference' ), '', array( 'response' => 405 ) );
        check_admin_referer( $nonce );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Workflow handlers validate their fields before use.
        return wp_unslash( $_POST );
    }

    /** Native admin-post form. The contact adapter has a shared legacy action selector. */
    private static function form_start( string $action, string $operation, string $nonce, string $product = '' ): string {
        $plugin = $product ? '<input type="hidden" name="plugin" value="' . esc_attr( $product ) . '">' : '';
        return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">' . $plugin . '<input type="hidden" name="operation" value="' . esc_attr( $operation ) . '">' . wp_nonce_field( $nonce, '_wpnonce', true, false );
    }

    private static function connect_query( string $key ): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Selection of a read-only admin view.
        return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_key( wp_unslash( $_GET[ $key ] ) ) : '';
    }

    private static function connect_styles( string $slug, string $page, string $file ): void {
        add_action( 'admin_enqueue_scripts', static function () use ( $slug, $page, $file ) {
            $query = array();
            wp_parse_str( wp_parse_url( $page, PHP_URL_QUERY ) ?? '', $query );
            if ( current_user_can( 'manage_options' ) && self::connect_query( 'page' ) === ( $query['page'] ?? '' ) ) {
                wp_enqueue_style( $slug . '-connect', plugins_url( $file, __FILE__ ), array(), 'd7a34d5affb1' );
            }
        } );
    }

    private static function navigation( string $base, string $key, string $selected, string $title, array $tabs ): void {
        echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr( $title ) . '">';
        foreach ( $tabs as $value => $label ) {
            $active = $value === $selected;
            $url = $value ? add_query_arg( $key, $value, $base ) : $base;
            echo '<a class="nav-tab ' . esc_attr( $active ? 'nav-tab-active' : '' ) . '" href="' . esc_url( $url ) . '"';
            if ( $active ) echo ' aria-current="page"';
            echo '>' . esc_html( $label ) . '</a>';
        }
        echo '</nav>';
    }

    private static function workflow_tabs( string $base, bool $support ): void {
        self::navigation( $base, 'connect_view', $support ? 'support' : '', __( 'VideoWhisper connection', 'videowhisper-video-conference' ), array(
            '' => __( 'Account', 'videowhisper-video-conference' ), 'support' => __( 'Support', 'videowhisper-video-conference' ),
        ) );
    }

    private static function contact_navigation( string $base, string $selected ): void {
        self::navigation( $base, 'contact', $selected, __( 'Contact options', 'videowhisper-video-conference' ), array(
            'existing' => __( 'Existing contact', 'videowhisper-video-conference' ), 'new' => __( 'New contact', 'videowhisper-video-conference' ),
        ) );
    }

    private static function contact_inputs( string $slug, bool $name = false, bool $code = false ): void {
        $prefix = $slug . ( $code ? '-code-' : '-contact-' );
        echo '<table class="form-table" role="presentation"><tbody>';
        if ( $name ) echo '<tr><th scope="row"><label for="' . esc_attr( $prefix . 'name' ) . '">' . esc_html__( 'Name', 'videowhisper-video-conference' ) . '</label></th><td><input class="regular-text" id="' . esc_attr( $prefix . 'name' ) . '" name="name" minlength="3" maxlength="100" autocomplete="name" required></td></tr>';
        echo '<tr><th scope="row"><label for="' . esc_attr( $prefix . 'email' ) . '">' . esc_html__( 'Email', 'videowhisper-video-conference' ) . '</label></th><td><input class="regular-text" id="' . esc_attr( $prefix . 'email' ) . '" type="email" name="email" autocomplete="email" maxlength="200" required></td></tr>';
        if ( $code ) echo '<tr><th scope="row"><label for="' . esc_attr( $prefix . 'pin' ) . '">' . esc_html__( 'PIN or login code', 'videowhisper-video-conference' ) . '</label></th><td><input id="' . esc_attr( $prefix . 'pin' ) . '" name="pin" type="password" autocomplete="one-time-code" maxlength="128" required></td></tr>';
        echo '</tbody></table>';
    }

    private static function policy_links( string $slug ): void {
        $support = add_query_arg( array( 'Website' => home_url( '/' ), 'Plugin' => $slug ), self::provider() . '/' );
        echo '<footer class="vws-connect-footer"><a href="https://www.videowhisper.com/view.php?p=Terms+of+Use" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Provider terms', 'videowhisper-video-conference' ) . '</a><a href="https://www.videowhisper.com/view.php?p=Privacy+Policy" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Provider privacy policy', 'videowhisper-video-conference' ) . '</a><a href="' . esc_url( $support ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Contact support', 'videowhisper-video-conference' ) . '</a></footer>';
    }

    private static function support_fields( string $slug, bool $theme ): void {
        $id = $slug . '-support-message';
        echo '<p>' . esc_html__( 'Review the assigned department, its fields and the details you selected before sending the request in VideoWhisper.', 'videowhisper-video-conference' ) . '</p>';
        echo '<table class="form-table" role="presentation"><tbody><tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html__( 'Message', 'videowhisper-video-conference' ) . '</label></th><td><textarea class="large-text" id="' . esc_attr( $id ) . '" name="message" rows="6" maxlength="10000"></textarea></td></tr>';
        echo '<tr><th scope="row">' . esc_html__( 'Optional site details', 'videowhisper-video-conference' ) . '</th><td><fieldset class="vws-connect-choices"><legend class="screen-reader-text">' . esc_html__( 'Optional site details', 'videowhisper-video-conference' ) . '</legend>';
        echo '<label><input type="checkbox" name="videowhisper_plugins" value="1"> ' . esc_html__( 'VideoWhisper plugins, versions and activation status', 'videowhisper-video-conference' ) . '</label>';
        $all = $theme ? __( 'All installed WordPress plugins and the active theme, including versions and activation status', 'videowhisper-video-conference' ) : __( 'All installed plugins, versions and activation status', 'videowhisper-video-conference' );
        echo '<label><input type="checkbox" name="all_plugins" value="1"> ' . esc_html( $all ) . '</label></fieldset></td></tr></tbody></table>';
        echo '<button type="submit" class="button button-primary">' . esc_html__( 'Review support request on VideoWhisper', 'videowhisper-video-conference' ) . '</button></form>';
    }

    private static function support_payload( array $input, string $slug, bool $include_theme ): array {
        $message = $input['message'] ?? '';
        if ( ! is_string( $message ) || strlen( $message ) > 10000 ) throw new \RuntimeException( 'support_message' );
        $body = array( 'message' => sanitize_textarea_field( $message ) );
        $all = '1' === ( $input['all_plugins'] ?? '' );
        if ( ! $all && '1' !== ( $input['videowhisper_plugins'] ?? '' ) ) return $body;

        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $inventory = array();
        foreach ( get_plugins() as $file => $plugin ) {
            $directory = dirname( $file );
            $vendor = $directory === $slug || str_starts_with( $directory, 'videowhisper-' ) ||
                false !== stripos( wp_strip_all_tags( $plugin['Author'] ?? '' ) . ' ' . ( $plugin['AuthorURI'] ?? '' ), 'videowhisper' );
            if ( ! $all && ! $vendor ) continue;
            $status = is_plugin_active_for_network( $file ) ? 'network-active' : ( is_plugin_active( $file ) ? 'active' : 'inactive' );
            $inventory[] = self::inventory_row( $plugin['Name'], $plugin['Version'], $status );
        }
        if ( count( $inventory ) > 300 ) throw new \RuntimeException( 'support_inventory_limit' );
        if ( $inventory ) $body[ $all ? 'all_plugins' : 'videowhisper_plugins' ] = $inventory;
        if ( $all && $include_theme ) {
            $theme = wp_get_theme();
            $body['theme'] = array( self::inventory_row( $theme->get( 'Name' ), $theme->get( 'Version' ), 'active' ) );
        }
        if ( strlen( wp_json_encode( $body ) ) > 60000 ) throw new \RuntimeException( 'support_inventory_limit' );
        return $body;
    }

    private static function inventory_row( string $name, string $version, string $status ): array {
        return array(
            'name' => wp_check_invalid_utf8( substr( sanitize_text_field( $name ), 0, 180 ), true ),
            'version' => wp_check_invalid_utf8( substr( sanitize_text_field( $version ), 0, 60 ), true ),
            'status' => $status,
        );
    }

    /** A modern draft is restricted to one fixed origin, path, query and fragment. */
    private static function modern_review_url( $url ): string {
        $prefix = self::provider() . '/?vws_support_review=1#vws-draft=';
        if ( ! is_string( $url ) || ! str_starts_with( $url, $prefix ) ||
            ! preg_match( '/\A[a-f0-9]{64}\z/', substr( $url, strlen( $prefix ) ) ) ) {
            throw new \RuntimeException( 'support_link' );
        }
        return $url;
    }

    /** Call only with a destination already validated by the adapter. */
    private static function redirect_review( string $url ): void {
        nocache_headers();
        header( 'Referrer-Policy: no-referrer' );
        $allow = static fn( $hosts ) => array_merge( $hosts, array( wp_parse_url( self::provider(), PHP_URL_HOST ) ) );
        add_filter( 'allowed_redirect_hosts', $allow );
        try {
            wp_safe_redirect( $url, 303 );
        } finally {
            remove_filter( 'allowed_redirect_hosts', $allow );
        }
        exit;
    }
}


/** Optional CRM onboarding; neither this connection nor a plan label grants meeting access. */
final class Connection {
    use ConnectCore;


    private static array $adapter = array();
    public static function boot( array $adapter ): void {
        self::$adapter = $adapter;
        self::connect_styles( $adapter['slug'], $adapter['page'], 'class-streaming-connect.css' );
        add_action( 'admin_post_' . $adapter['action'], array( __CLASS__, 'post' ) );
        if ( ! empty( $adapter['legacy_callbacks'] ) ) return;
        add_action( 'rest_api_init', array( __CLASS__, 'register_proof' ), 20 );
        add_filter( 'rest_dispatch_request', static function ( $result, $request, $route ) {
            return null === $result && '/videowhisper-streaming-connect/v1/proof' === $route && 'POST' === $request->get_method() && self::$adapter['slug'] === $request->get_param('plugin') ? self::proof( $request ) : $result;
        }, 10, 3 );
    }
    private static function key(): string { return self::$adapter['option'] . '_' . get_current_blog_id() . '_' . get_current_user_id(); }
    private static function state(): array {
        $value = get_option( self::key(), null );
        if ( null === $value && isset( self::$adapter['previous'] ) ) $value = ( self::$adapter['previous'] )();
        $state = is_array( $value ) && empty( $value['ignore_previous'] ) ? $value : array();
        if ( isset( self::$adapter['current_account'], $state['selected_name'] ) && $state['selected_name'] !== ( self::$adapter['current_account'] )() ) {
            unset( $state['selected_name'], $state['selected_id'], $state['account_details'], $state['callback_required'] );
        }
        return $state;
    }
    private static function save( array $state ): void { update_option( self::key(), $state, false ); }
    private static function failure(): \RuntimeException { return new \RuntimeException( 'connection_request_failed' ); }
    private static function text( array $input, string $key, int $max = 200 ): string {
        $value = $input[ $key ] ?? '';
        if ( ! is_string( $value ) || strlen( $value ) > $max ) throw self::failure();
        return sanitize_text_field( $value );
    }
    /** Credentials remain server-side and may only be sent to the fixed HTTPS CRM origin. */
    private static function request( string $operation, array $body = array() ): array {
        if ( ! in_array( $operation, array( 'config', 'register', 'login', 'confirm', 'accounts', 'account_new', 'settings', 'callback-capabilities', 'callback-provision', 'support-intake' ), true ) ) throw self::failure();
        $payload = null;
        if ( ! in_array( $operation, array( 'config', 'callback-capabilities' ), true ) ) {
            $body['client_plugin'] = self::$adapter['provider_slug'] ?? self::$adapter['slug'];
            $body['client_site_url'] = home_url( '/' );
            $payload = $body;
        }
        list( $status, $data ) = self::provider_json( 'remote/' . $operation, $payload, 20, array( 'Referer' => home_url( '/' ) ) );
        if ( 'register' === $operation && 200 !== $status ) {
            // Older Consult versions return prose containing contact details. Only pass local outcome codes to the browser.
            $reason = is_string( $data['error'] ?? null ) ? $data['error'] : '';
            if ( 400 === $status && preg_match( '/^(?:Invalid Name\b|Username is already in use\b|Name is required\b)/i', $reason ) ) {
                throw new \RuntimeException( 'registration_name' );
            }
            if ( 409 === $status && true === ( $data['confirmed'] ?? false ) ) throw new \RuntimeException( 'registration_login' );
            if ( 429 === $status ) throw new \RuntimeException( 'registration_wait' );
        }
        if ( 200 !== $status ) throw self::failure();
        if ( ! is_array( $data ) || isset( $data['error'] ) || isset( $data['code'] ) ) throw self::failure();
        return $data;
    }
    private static function credentials( array $state ): array {
        if ( ! empty( $state['shared_contact'] ) ) {
            $contact = self::shared_contact();
            if ( ! $contact || ( $state['contact_id'] ?? null ) !== $contact['contact_id'] ) throw new \RuntimeException( 'shared_contact_changed' );
            $state = $contact + $state;
        }
        if ( empty( $state['consent'] ) || ! is_int( $state['contact_id'] ?? null ) || $state['contact_id'] < 1 ||
            ! is_string( $state['remote_token'] ?? null ) || ! preg_match( '/\A[A-Za-z0-9_.-]{20,512}\z/', $state['remote_token'] ) ||
            ! is_int( $state['expires'] ?? null ) || ( 0 !== $state['expires'] && $state['expires'] <= time() ) ) throw self::failure();
        return array( 'contact_id' => $state['contact_id'], 'remote_token' => $state['remote_token'] );
    }

    /** A product uses the trusted site's contact only after a native administrator opts in. */
    private static function shared_contact(): array {
        if ( ! current_user_can( 'manage_options' ) ) return array();
        /** @var array $source Trusted local provider. Credentials are consumed only in PHP. */
        $source = apply_filters( 'videowhisper_connect_contact_source_v1', array(), self::$adapter['slug'] );
        if ( ! $source ) $source = apply_filters( 'vwsm_onboarding_contact_source_v1', array() );
        if ( ! is_array( $source ) || self::provider() !== ( $source['origin'] ?? null ) ||
            ! is_scalar( $source['contact_id'] ?? null ) || absint( $source['contact_id'] ) < 1 ||
            ! is_scalar( $source['expires'] ?? null ) || ( 0 !== (int) $source['expires'] && (int) $source['expires'] <= time() ) ||
            ! is_string( $source['remote_token'] ?? null ) || ! preg_match( '/\A[A-Za-z0-9_.-]{20,512}\z/', $source['remote_token'] ) ) return array();
        return array(
            'contact_id' => absint( $source['contact_id'] ),
            'remote_token' => $source['remote_token'],
            'expires' => (int) $source['expires'],
            'account_token' => is_string( $source['account_token'] ?? null ) ? $source['account_token'] : '',
            'label' => self::label( $source['label'] ?? '' ),
        );
    }

    private static function contact_revision( array $contact ): string {
        return hash_hmac( 'sha256', wp_json_encode( array( $contact, self::key(), wp_get_session_token() ) ), wp_salt( 'auth' ) );
    }

    /** One active streaming product owns an account's login callback on this site. */
    private static function account_in_use( string $token ): bool {
        $products = array(
            'ppv-live-webcams' => array( 'VWliveWebcams', 'VWliveWebcamsOptions', 'vwsToken' ),
            'videowhisper-live-streaming-integration' => array( 'VWliveStreaming', 'VWliveStreamingOptions', 'vwsToken' ),
            'webcam-2way-videochat' => array( 'VWvideoChat', 'VWvideoChatOptions', 'vwsToken' ),
            'videowhisper-video-conference' => array( null, 'vwconf_settings', 'token' ),
        );
        foreach ( $products as $slug => list( $host, $option, $key ) ) {
            if ( self::$adapter['slug'] === $slug || ( $host ? ! class_exists( $host, false ) : ! function_exists( 'vwconf_settings' ) ) ) continue;
            $existing = get_option( $option, array() );
            if ( is_array( $existing ) && is_string( $existing[ $key ] ?? null ) && hash_equals( $token, $existing[ $key ] ) ) return true;
        }
        return false;
    }
    private static function form_config( $data ): array {
        if ( ! is_array( $data ) || ! is_array( $data['form'] ?? null ) || ! is_array( $data['fields'] ?? null ) || count( $data['fields'] ) > 60 ) throw self::failure();
        $form = array( 'fields' => array() );
        foreach ( array( 'name', 'instructions', 'terms', 'termsUrl' ) as $key ) {
            $v = $data['form'][ $key ] ?? '';
            if ( ! is_string( $v ) || strlen( $v ) > 8000 ) throw self::failure();
            $form[ $key ] = 'termsUrl' === $key ? esc_url_raw( $v, array( 'https' ) ) : wp_strip_all_tags( $v );
        }
        foreach ( $data['fields'] as $field ) {
            if ( ! is_array( $field ) || ! is_string( $field['name'] ?? null ) || strlen( $field['name'] ) > 100 || '' === $field['name'] || preg_match( '/[\x00-\x1f\x7f\[\]]/', $field['name'] ) ||
                isset( $form['fields'][ $field['name'] ] ) || ! in_array( $field['type'] ?? 'text', array( 'text', 'textarea', 'select', 'multiselect', 'toggle', 'email', 'url' ), true ) ) throw self::failure();
            $options = $field['options'] ?? array();
            if ( ! is_array( $options ) || count( $options ) > 100 ) throw self::failure();
            foreach ( $options as $option ) if ( ! is_string( $option ) || strlen( $option ) > 500 ) throw self::failure();
            $instructions = $field['instructions'] ?? '';
            $placeholder = $field['placeholder'] ?? '';
            if ( ! is_string( $instructions ) || strlen( $instructions ) > 2000 || ! is_string( $placeholder ) || strlen( $placeholder ) > 500 ) throw self::failure();
            $form['fields'][ $field['name'] ] = array( 'type' => $field['type'] ?? 'text', 'options' => array_values( $options ), 'required' => ! empty( $field['required'] ), 'instructions' => wp_strip_all_tags( $instructions ), 'placeholder' => wp_strip_all_tags( $placeholder ) );
        }
        return $form;
    }
    private static function saved_form(): array {
        $value = get_transient( self::key() . '_form' );
        if ( ! is_array( $value ) || ! is_array( $value['fields'] ?? null ) || count( $value['fields'] ) > 60 ) return array();
        $fields = array();
        foreach ( $value['fields'] as $name => $field ) {
            if ( ! is_string( $name ) || ! is_array( $field ) ) return array();
            $fields[] = array_merge( $field, array( 'name' => $name ) );
        }
        try { return self::form_config( array( 'form' => $value, 'fields' => $fields ) ); }
        catch ( \Throwable $error ) { return array(); }
    }
    private static function accounts( array $response ): array {
        if ( ! is_array( $response['accounts'] ?? null ) || count( $response['accounts'] ) > 200 ) throw self::failure();
        $out = array();
        foreach ( $response['accounts'] as $row ) {
            if ( ! is_array( $row ) || ! is_numeric( $row['id'] ?? null ) || (int) $row['id'] < 1 || ! is_string( $row['name'] ?? null ) ||
                ! preg_match( '/\A[A-Za-z0-9_.-]{1,96}\z/', $row['name'] ) || ! is_string( $row['token'] ?? null ) || strlen( $row['token'] ) < 8 || strlen( $row['token'] ) > 512 ) throw self::failure();
            $out[ (int) $row['id'] ] = $row;
        }
        return $out;
    }
    private static function site_host( string $value ): string {
        $url = str_contains( $value, '://' ) ? $value : 'https://' . $value;
        return preg_replace( '/^www\./', '', strtolower( rtrim( (string) wp_parse_url( $url, PHP_URL_HOST ), '.' ) ) );
    }
    private static function name_matches_site( string $name, string $host ): bool {
        if ( '' === $host ) return false;
        return (bool) preg_match( '/(?:^|[^a-z0-9.])' . preg_quote( $host, '/' ) . '(?:$|[^a-z0-9.])/i', $name )
            || str_ends_with( strtolower( $name ), '.' . $host );
    }
    private static function project_accounts( array $state, array $response, array $accounts ): array {
        $host = self::site_host( home_url( '/' ) );
        $state['accounts'] = array();
        $state['site_accounts'] = array();
        unset( $state['updater_account_id'] );
        $shared = empty( $state['shared_contact'] ) ? array() : self::shared_contact();
        $current = isset( self::$adapter['current_account'] ) ? ( self::$adapter['current_account'] )() : '';
        foreach ( $accounts as $id => $account ) {
            $state['accounts'][ $id ] = $account['name'];
            if ( $current !== '' && $account['name'] === $current && empty( $state['selected_name'] ) ) {
                $state['selected_id'] = $id;
                $state['selected_name'] = $current;
            }
            if ( ( $shared['contact_id'] ?? 0 ) === ( $state['contact_id'] ?? null ) && ! empty( $shared['account_token'] ) &&
                hash_equals( $shared['account_token'], $account['token'] ) ) $state['updater_account_id'] = $id;
            $associations = array( $account['lifecycle']['domain'] ?? null, $account['website'] ?? null, $account['domain'] ?? null, $account['site_url'] ?? null );
            foreach ( $associations as $association ) {
                if ( '' !== $host && is_string( $association ) && strlen( $association ) <= 2048 && self::site_host( $association ) === $host ) {
                    $state['site_accounts'][ $id ] = $host;
                    break;
                }
            }
        }

        $quota = $response['accounts_quota'] ?? null;
        foreach ( array( 'organization_name', 'organization_plan_name' ) as $field ) {
            if ( array_key_exists( $field, $response ) ) $state[ $field ] = self::label( $response[ $field ] );
            elseif ( is_array( $quota ) && array_key_exists( $field, $quota ) ) $state[ $field ] = self::label( $quota[ $field ] );
        }
        // Use provider counts. Listed accounts may exclude other members' accounts, paused projects and paid exemptions.
        unset( $state['quota'] );
        if ( is_array( $quota ) && in_array( $quota['scope'] ?? null, array( 'organization', 'contact', 'unavailable' ), true ) ) {
            $value = array( 'scope' => $quota['scope'] );
            foreach ( array( 'used', 'remaining', 'limit' ) as $field ) {
                if ( array_key_exists( $field, $quota ) && ( null === $quota[ $field ] || ( is_int( $quota[ $field ] ) && $quota[ $field ] >= 0 ) ) ) $value[ $field ] = $quota[ $field ];
            }
            if ( is_bool( $quota['can_create'] ?? null ) ) $value['can_create'] = $quota['can_create'];
            $value['new_account_plan_name'] = self::label( $quota['new_account_plan_name'] ?? $response['new_account_plan_name'] ?? '' );
            $state['quota'] = $value;
        }
        return $state;
    }
    private static function label( $value ): string {
        return is_string( $value ) && strlen( $value ) <= 200 ? sanitize_text_field( $value ) : '';
    }
    private static function selected_id( array $state ): int {
        $id = $state['selected_id'] ?? 0;
        if ( is_int( $id ) && $id > 0 ) return $id;
        if ( ! is_string( $state['selected_name'] ?? null ) || ! is_array( $state['accounts'] ?? null ) ) return 0;
        $matches = array_keys( $state['accounts'], $state['selected_name'], true );
        return 1 === count( $matches ) ? absint( $matches[0] ) : 0;
    }
    private static function account_details( array $account, array $response, array $inspection ): array {
        $info = is_array( $response['account'] ?? null ) ? $response['account'] : array();
        $limits = array();
        foreach ( array(
            'bitrate' => 'Video Bitrate (kbps)', 'audioBitrate' => 'Audio Bitrate (kbps)',
            'width' => 'Max Width', 'height' => 'Max Height', 'frameRate' => 'Max Framerate',
            'connections' => 'Max Connections', 'totalBitrate' => 'Total Bitrate (kbps)',
        ) as $key => $provider_label ) {
            $value = $info['plan'][ $provider_label ] ?? $account['plan_properties'][ $key ] ?? null;
            if ( is_numeric( $value ) && is_finite( (float) $value ) && (float) $value >= 0 && (float) $value <= 1000000000 ) $limits[ $key ] = (float) $value;
        }
        return array(
            'plan_name' => self::label( $info['plan_name'] ?? $account['plan_name'] ?? '' ),
            'limits' => $limits,
            'missing' => $inspection['missing'],
            'different' => $inspection['different'],
            'hosts' => $inspection['hosts'],
            'refreshed' => time(),
        );
    }
    private static function sorted_accounts( array $state ): array {
        $host = self::site_host( home_url( '/' ) );
        $accounts = is_array( $state['accounts'] ?? null ) ? $state['accounts'] : array();
        $local = array(); $other = array();
        foreach ( $accounts as $id => $name ) {
            if ( ! is_string( $name ) ) continue;
            if ( self::site_account( $state, (int) $id, $name, $host ) ) $local[ $id ] = $name;
            else $other[ $id ] = $name;
        }
        $current = self::selected_id( $state );
        $preferred = $current ?: ( $state['updater_account_id'] ?? 0 );
        return array_intersect_key( $accounts, array( $preferred => true ) ) + $local + $other;
    }
    private static function quota_summary( array $state ): bool {
        $quota = is_array( $state['quota'] ?? null ) ? $state['quota'] : array();
        echo '<h3>' . esc_html__( 'Create a testing account', 'videowhisper-video-conference' ) . '</h3>';
        if ( ! empty( $state['organization_name'] ) ) {
            /* translators: 1: organization name, 2: organization plan name. */
            echo '<p>' . esc_html( sprintf( __( 'Organization: %1$s. Organization plan: %2$s.', 'videowhisper-video-conference' ), $state['organization_name'], ( $state['organization_plan_name'] ?? '' ) ?: __( 'Not reported', 'videowhisper-video-conference' ) ) ) . '</p>';
        }
        if ( isset( $quota['used'] ) && array_key_exists( 'remaining', $quota ) ) {
            $remaining = null === $quota['remaining'] ? __( 'Unlimited', 'videowhisper-video-conference' ) : number_format_i18n( $quota['remaining'] );
            /* translators: 1: accounts counted toward the provider’s creation quota, 2: available new slots. */
            $format = 'organization' === $quota['scope'] ? __( 'Shared organization accounts in use: %1$s. Slots available to you: %2$s.', 'videowhisper-video-conference' ) : __( 'Accounts in use under your allowance: %1$s. Slots available: %2$s.', 'videowhisper-video-conference' );
            echo '<p>' . esc_html( sprintf( $format, number_format_i18n( $quota['used'] ), $remaining ) ) . '</p>';
        } else {
            echo '<p>' . esc_html__( 'The provider has not reported account availability. Refresh the account list to check again.', 'videowhisper-video-conference' ) . '</p>';
        }
        /* translators: %s: account plan name provided by the CRM. */
        echo '<p>' . esc_html( sprintf( __( 'New account plan: %s', 'videowhisper-video-conference' ), ( $quota['new_account_plan_name'] ?? '' ) ?: __( 'Confirmed by the provider when the account is created', 'videowhisper-video-conference' ) ) ) . '</p>';
        return false !== ( $quota['can_create'] ?? true );
    }
    private static function site_account( array $state, int $id, string $name, string $host ): bool {
        return self::name_matches_site( $name, $host ) || ( '' !== $host && ( $state['site_accounts'][ $id ] ?? null ) === $host );
    }
    private static function proposed_name(): string {
        $host = strtolower( rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ), '.' ) );
        $name = preg_replace( '/^videowhisper-/', '', self::$adapter['slug'] ) . '.' . $host;
        return strlen( $name ) <= 96 && strpos( $host, '.' ) !== false && filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) && ! filter_var( $host, FILTER_VALIDATE_IP ) ? $name : '';
    }
    /** Validate the adapter settings and project only its callback fields. */
    private static function inspect_account( array $account, array $response ): array {
        $settings = $response['settings'] ?? null;
        if ( ! is_array( $settings ) || ! is_string( $settings['vwsToken'] ?? null ) || ! hash_equals( $account['token'], $settings['vwsToken'] ) || $account['name'] !== ( $settings['vwsAccount'] ?? null ) ) throw self::failure();
        $fingerprints = $response['callback_fingerprints'] ?? array();
        if ( ! is_array( $fingerprints ) ) throw self::failure();
        $desired = call_user_func( self::$adapter['properties'] );
        $expected = array(); $missing = array(); $different = array(); $hosts = array();
        foreach ( $desired as $key => $url ) {
            $found = $fingerprints[ $key ] ?? null;
            $exposed = $settings[ $key ] ?? '';
            if ( ! is_string( $exposed ) || ( null !== $found && ( ! is_string( $found ) || ! preg_match( '/\A[a-f0-9]{64}\z/', $found ) ) ) ) throw self::failure();
            if ( '' !== $exposed ) {
                $value_hash = hash( 'sha256', $exposed );
                if ( null !== $found && ! hash_equals( $found, $value_hash ) ) throw self::failure();
                $found = $value_hash;
            }
            $expected[ $key ] = $found;
            if ( null === $found ) $missing[] = $key;
            elseif ( ! hash_equals( hash( 'sha256', $url ), $found ) ) {
                $different[] = $key;
                $host = wp_parse_url( $exposed, PHP_URL_HOST ) ?: ( $response['callback_hosts'][ $key ] ?? '' );
                $hosts[ $key ] = is_string( $host ) && filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) ? $host : '';
            }
        }
        if ( isset( self::$adapter['validate'] ) ) call_user_func( self::$adapter['validate'], $settings );
        return compact( 'settings', 'desired', 'expected', 'missing', 'different', 'hosts' );
    }
    private static function capabilities(): array {
        try { $caps = self::request( 'callback-capabilities' ); }
        catch ( \Throwable $error ) { return array(); }
        return 1 === ( $caps['version'] ?? null ) && true === ( $caps['atomic'] ?? null ) && true === ( $caps['site_proof'] ?? null ) && is_array( $caps['products'] ?? null ) && in_array( self::$adapter['slug'], $caps['products'], true ) ? $caps : array();
    }
    private static function review_key(): string { return self::key() . '_callback_review'; }
    private static function review_session( array $credentials ): string {
        return hash_hmac( 'sha256', wp_json_encode( array( $credentials, home_url( '/' ), self::$adapter['slug'] ) ), wp_salt( 'auth' ) );
    }
    /** Serialize the account binding and any reviewed callback change on this WordPress site. */
    private static function apply_account( string $operation, array $state, array $credentials, array $account, array $details, array $inspection, ?array $review ): void {
        global $wpdb;
        $lock = 'vws_stream_account_' . md5( $wpdb->options );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Database session lock spans the binding and readback.
        if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) throw new \RuntimeException( 'account_busy' );
        try {
            wp_cache_delete( 'alloptions', 'options' );
            if ( self::account_in_use( $account['token'] ) ) throw new \RuntimeException( 'account_in_use' );
            if ( 'confirm_callback' === $operation ) {
                if ( $review['expected'] !== $inspection['expected'] || $review['desired'] !== $inspection['desired'] ||
                    $review['account_name'] !== $account['name'] || ! hash_equals( $review['account_hash'], hash( 'sha256', $account['token'] ) ) ) throw new \RuntimeException( 'callback_changed' );
                list( $inspection, $details ) = self::provision( $credentials, $account, $inspection, true );
            } elseif ( $inspection['different'] && ! empty( self::$adapter['legacy_callbacks'] ) ) {
                throw new \RuntimeException( 'account_callback_conflict' );
            } elseif ( $inspection['different'] ) {
                $caps = self::capabilities();
                $next = array(
                    'id' => bin2hex( random_bytes( 24 ) ), 'session' => self::review_session( $credentials ),
                    'account_id' => (int) $account['id'], 'account_name' => $account['name'], 'account_hash' => hash( 'sha256', $account['token'] ),
                    'expected' => $inspection['expected'], 'desired' => $inspection['desired'],
                    'hosts' => $inspection['hosts'], 'different' => $inspection['different'], 'missing' => $inspection['missing'],
                    'available' => true === ( $caps['reviewed_replacement'] ?? null ),
                );
                if ( ! set_transient( self::review_key(), $next, 10 * MINUTE_IN_SECONDS ) ) throw self::failure();
                return; // A callback conflict always pauses for review, including ordinary import.
            } elseif ( in_array( $operation, array( 'provision', 'callback_selected' ), true ) && $inspection['missing'] ) {
                list( $inspection, $details ) = self::provision( $credentials, $account, $inspection, false );
            }
            if ( isset( self::$adapter['import_account'] ) ) {
                ( self::$adapter['import_account'] )( $inspection['settings'], $account, $state, $details );
            } else {
                call_user_func( self::$adapter['import'], $inspection['settings'] );
            }
            $state['callback_required'] = $inspection['missing'];
            $state['selected_id'] = (int) $account['id'];
            $state['selected_name'] = $account['name'];
            $state['account_details'] = self::account_details( $account, $details, $inspection );
            self::save( $state );
            delete_transient( self::review_key() );
        } finally {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the database session lock.
            $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
        }
    }

    private static function provision( array $credentials, array $account, array $inspection, bool $replace ): array {
        if ( ! is_callable( self::$adapter['validate'] ?? null ) ) throw self::failure();
        $capabilities = self::capabilities();
        if ( ! $capabilities || ( $replace && true !== ( $capabilities['reviewed_replacement'] ?? null ) ) ) throw new \RuntimeException( 'provider_update' );
        $properties = $inspection['desired']; $expected = $inspection['expected'];
        $nonce = bin2hex( random_bytes( 24 ) ); $proof_key = bin2hex( random_bytes( 32 ) ); $expires = time() + 90;
        $pending = array( 'nonce' => $nonce, 'expires' => $expires, 'site' => home_url( '/' ), 'provider' => self::provider(), 'plugin' => self::$adapter['slug'], 'account_id' => (int) $account['id'], 'properties_hash' => hash( 'sha256', wp_json_encode( $properties ) ), 'key' => $proof_key, 'user_id' => get_current_user_id() );
        $body = $credentials + array( 'token' => $account['token'], 'plugin' => $pending['plugin'], 'site' => $pending['site'], 'account_id' => $pending['account_id'], 'properties' => $properties, 'expected' => $expected, 'nonce' => $nonce, 'expires' => $expires, 'proof_key' => $proof_key );
        if ( $replace ) {
            $body['replace'] = true;
            $pending['replacement_hash'] = hash( 'sha256', wp_json_encode( $expected ) );
        }
        $proof_name = self::$adapter['option'] . '_proof_' . hash( 'sha256', $nonce );
        if ( ! set_transient( $proof_name, $pending, 90 ) ) throw self::failure();
        try {
            $configured = self::request( 'callback-provision', $body );
            if ( 1 !== ( $configured['version'] ?? null ) || $pending['account_id'] !== ( $configured['account_id'] ?? null ) || $nonce !== ( $configured['nonce'] ?? null ) || ! is_array( $configured['configured'] ?? null ) ) throw self::failure();
            foreach ( $properties as $name => $value ) if ( hash( 'sha256', $value ) !== ( $configured['configured'][ $name ] ?? null ) ) throw self::failure();
            $response = self::request( 'settings', $credentials + array( 'token' => $account['token'] ) );
            $verified = self::inspect_account( $account, $response );
            if ( $verified['missing'] || $verified['different'] ) throw self::failure();
            return array( $verified, $response );
        } finally { delete_transient( $proof_name ); }
    }
    /** Public for owned native regression fixtures; native post() owns capability/nonce handling. */
    public static function perform( string $operation, array $input ): void {
        if ( ! current_user_can( 'manage_options' ) ) throw self::failure();
        $state = self::state();
        if ( 'disconnect' === $operation ) {
            if ( isset( self::$adapter['previous'] ) ) self::save( array( 'ignore_previous' => true ) );
            else delete_option( self::key() );
            delete_transient( self::review_key() );
            return;
        }
        if ( 'use_shared_contact' === $operation ) {
            $contact = self::shared_contact();
            $revision = self::text( $input, 'contact_revision', 64 );
            if ( ! $contact || ! hash_equals( self::contact_revision( $contact ), $revision ) ) throw new \RuntimeException( 'shared_contact_changed' );
            $next = array( 'contact_id' => $contact['contact_id'], 'shared_contact' => true, 'consent' => time() );
            $response = self::request( 'accounts', self::credentials( $next ) );
            if ( ! hash_equals( $revision, self::contact_revision( self::shared_contact() ) ) ) throw new \RuntimeException( 'shared_contact_changed' );
            self::save( self::project_accounts( $next, $response, self::accounts( $response ) ) );
            delete_transient( self::review_key() );
            return;
        }
        if ( in_array( $operation, array( 'load', 'login', 'register' ), true ) ) {
            if ( '1' !== ( $input['consent'] ?? '' ) ) throw self::failure();
            if ( 'load' === $operation ) {
                $form = self::form_config( self::request( 'config' ) );
                set_transient( self::key() . '_form', $form, 15 * MINUTE_IN_SECONDS );
                return;
            }
            $email = self::text( $input, 'email' );
            if ( ! is_email( $email ) ) throw self::failure();
            $body = array( 'email' => $email );
            if ( 'register' === $operation ) {
                $form = self::saved_form();
                if ( ! $form || '1' !== ( $input['terms'] ?? '' ) ) throw self::failure();
                $body['name'] = self::text( $input, 'name', 100 );
                if ( strlen( $body['name'] ) < 3 ) throw new \RuntimeException( 'registration_name' );
                $fields = $input['fields'] ?? array();
                if ( ! is_array( $fields ) || array_diff_key( $fields, $form['fields'] ) ) throw self::failure();
                $body['fields'] = array();
                if ( isset( $form['fields']['Website'] ) ) {
                    $body['fields']['Website'] = home_url( '/' );
                }
                foreach ( $form['fields'] as $key => $field ) {
                    if ( 'Website' === $key ) continue;
                    $value = $fields[ $key ] ?? ( 'multiselect' === $field['type'] ? array() : '' );
                    if ( 'multiselect' === $field['type'] ) {
                        if ( ! is_array( $value ) || count( $value ) > 100 ) throw self::failure();
                        foreach ( $value as $choice ) if ( ! is_string( $choice ) || ! in_array( $choice, $field['options'], true ) ) throw self::failure();
                    } elseif ( ! is_string( $value ) || strlen( $value ) > 2000 || ( 'select' === $field['type'] && '' !== $value && ! in_array( $value, $field['options'], true ) ) ) throw self::failure();
                    if ( $field['required'] && ( '' === $value || array() === $value ) ) throw self::failure();
                    $body['fields'][ $key ] = is_array( $value ) ? array_map( 'sanitize_text_field', $value ) : sanitize_textarea_field( $value );
                }
                $current_form = self::form_config( self::request( 'config' ) );
                if ( ! hash_equals( hash( 'sha256', wp_json_encode( $form ) ), hash( 'sha256', wp_json_encode( $current_form ) ) ) ) throw self::failure();
            }
            self::request( $operation, $body );
            self::save( array( 'pending_email' => $email, 'consent' => time() ) );
            return;
        }
        if ( in_array( $operation, array( 'confirm', 'code_login' ), true ) ) {
            // A supplied code goes directly to confirm and never requests a replacement email.
            $email = 'code_login' === $operation ? self::text( $input, 'email' ) : ( $state['pending_email'] ?? '' );
            $consented = 'code_login' === $operation ? '1' === ( $input['consent'] ?? null ) : ! empty( $state['consent'] );
            $pin = self::text( $input, 'pin', 128 );
            if ( ! $consented || ! is_string( $email ) || ! is_email( $email ) || '' === $pin ) throw self::failure();
            $data = self::request( 'confirm', array( 'email' => $email, 'pin' => $pin ) );
            if ( true !== ( $data['confirmed'] ?? false ) ) throw self::failure();
            $next = array( 'contact_id' => $data['contact_id'] ?? null, 'remote_token' => $data['remote_token'] ?? null, 'expires' => $data['remote_token_expires'] ?? null, 'consent' => time() );
            if ( ! is_int( $next['expires'] ) || $next['expires'] < 0 ) throw self::failure();
            $next['expires'] = min( $next['expires'] ?: time() + 30 * DAY_IN_SECONDS, time() + 30 * DAY_IN_SECONDS );
            self::credentials( $next );
            $next = self::project_accounts( $next, $data, self::accounts( $data ) );
            self::save( $next );
            delete_transient( self::review_key() );
            delete_transient( self::key() . '_form' );
            return;
        }
        if ( 'cancel_callback' === $operation ) { delete_transient( self::review_key() ); return; }
        $credentials = self::credentials( $state );
        $selected_actions = array( 'refresh_selected', 'sync_selected', 'callback_selected' );
        if ( ! in_array( $operation, array_merge( array( 'accounts', 'create', 'import', 'provision', 'confirm_callback' ), $selected_actions ), true ) ) throw self::failure();
        $on_selected = in_array( $operation, $selected_actions, true );
        if ( ! empty( self::$adapter['legacy_callbacks'] ) && in_array( $operation, array( 'provision', 'confirm_callback', 'callback_selected' ), true ) ) throw self::failure();
        $selected_id = self::selected_id( $state );
        $creation = array();
        if ( 'create' === $operation ) {
            if ( '1' !== ( $input['create_approved'] ?? '' ) ) throw self::failure();
            $creation['website'] = home_url( '/' );
            $proposed = self::proposed_name();
            $caps = self::capabilities();
            if ( '' !== $proposed && true === ( $caps['named_accounts'] ?? null ) ) $creation['proposed_name'] = $proposed;
            elseif ( '1' !== ( $input['allow_legacy_name'] ?? '' ) ) throw new \RuntimeException( 'naming_unavailable' );
        }
        $review = null;
        if ( 'confirm_callback' === $operation ) {
            $review = get_transient( self::review_key() );
            $review_id = self::text( $input, 'review_id', 48 );
            if ( ! is_array( $review ) || '' === $review_id || ! hash_equals( $review['id'], $review_id ) ||
                ! hash_equals( $review['session'], self::review_session( $credentials ) ) ) throw new \RuntimeException( 'callback_changed' );
            delete_transient( self::review_key() );
        }
        $response = self::request( 'create' === $operation ? 'account_new' : 'accounts', $credentials + $creation );
        $accounts = self::accounts( $response );
        $state = self::project_accounts( $state, $response, $accounts );
        if ( $on_selected || in_array( $operation, array( 'import', 'provision', 'confirm_callback' ), true ) ) {
            $id = $review ? (string) $review['account_id'] : ( $on_selected ? (string) $selected_id : self::text( $input, 'account_id', 12 ) );
            if ( ! ctype_digit( $id ) || ! isset( $accounts[ (int) $id ] ) ) throw self::failure();
            $account = $accounts[ (int) $id ];
            $details = self::request( 'settings', $credentials + array( 'token' => $account['token'] ) );
            $inspection = self::inspect_account( $account, $details );
            if ( ! empty( $state['shared_contact'] ) && ! hash_equals( $credentials['remote_token'], self::credentials( $state )['remote_token'] ) ) throw new \RuntimeException( 'shared_contact_changed' );
            if ( 'refresh_selected' === $operation ) {
                $state['selected_id'] = (int) $id;
                $state['selected_name'] = $account['name'];
                $state['account_details'] = self::account_details( $account, $details, $inspection );
                self::save( $state );
                return;
            }
            self::apply_account( $operation, $state, $credentials, $account, $details, $inspection, $review );
            return;
        }
        if ( 'create' === $operation ) {
            unset( $state['created_name'] );
            $created = $response['account']['id'] ?? 0;
            if ( is_int( $created ) && isset( $accounts[ $created ] ) ) $state['created_name'] = $accounts[ $created ]['name'];
        }
        self::save( $state );
    }
    public static function support_review_url( array $input ): string {
        $state = self::state();
        $result = self::request( 'support-intake', self::credentials( $state ) + array(
            'account_id' => self::selected_id( $state ),
        ) + self::support_payload( $input, self::$adapter['slug'], false ) );
        return self::modern_review_url( $result['review_url'] ?? null );
    }

    public static function post(): void {
        $input = self::connect_post( self::$adapter['action'] );
        if ( get_current_user_id() !== wp_validate_auth_cookie( '', 'logged_in' ) ||
            ( isset( self::$adapter['uses_provider'] ) && ! ( self::$adapter['uses_provider'] )() ) ) {
            wp_die( esc_html__( 'Open this connection screen in a signed-in WordPress administrator session.', 'videowhisper-video-conference' ), '', array( 'response' => 403 ) );
        }
        $message = 'success'; $operation = '';
        try {
            $operation = self::text( $input, 'operation', 30 );
            if ( 'support' === $operation ) {
                self::redirect_review( self::support_review_url( $input ) );
            }
            if ( 'import' === $operation && '1' === ( $input['configure_callback'] ?? '' ) ) $operation = 'provision';
            self::perform( $operation, $input );
        } catch ( \Throwable $error ) {
            $known = array( 'provider_update', 'callback_changed', 'naming_unavailable', 'shared_contact_changed', 'account_callback_conflict', 'account_in_use', 'account_busy' );
            $message = in_array( $error->getMessage(), $known, true ) ? $error->getMessage() : 'failed';
            if ( 'register' === $operation ) {
                $known = array( 'registration_name', 'registration_login', 'registration_wait' );
                $message = in_array( $error->getMessage(), $known, true ) ? $error->getMessage() : 'registration_failed';
            }
        }
        $query = array( 'connection_result' => $message, 'contact' => in_array( $operation, array( 'load', 'register' ), true ) ? 'new' : 'existing' );
        if ( 'registration_login' === $message ) $query['contact'] = 'existing';
        if ( 'support' === $operation ) $query = array( 'connect_view' => 'support', 'connection_result' => 'support_failed' );
        if ( in_array( $operation, array( 'accounts', 'create', 'use_shared_contact' ), true ) || ( 'success' !== $message && in_array( $operation, array( 'import', 'provision' ), true ) ) ) $query['accounts'] = '1';
        wp_safe_redirect( add_query_arg( $query, admin_url( self::$adapter['page'] ) ) );
        exit;
    }
    public static function register_proof(): void {
        if ( ! isset( rest_get_server()->get_routes()['/videowhisper-streaming-connect/v1/proof'] ) ) register_rest_route( 'videowhisper-streaming-connect/v1', '/proof', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => array( __CLASS__, 'proof' ) ) );
    }
    public static function proof( \WP_REST_Request $request ) {
        $data = $request->get_json_params();
        $deny = new \WP_Error( 'vwconf_callback_proof', __( 'Callback website proof rejected.', 'videowhisper-video-conference' ), array( 'status' => 403 ) );
        if ( strlen($request->get_body()) > 8192 || ! is_array($data) || 1 !== ($data['version'] ?? null) || ! is_string($data['nonce'] ?? null) || ! preg_match('/\A[a-f0-9]{48}\z/', $data['nonce']) ) return $deny;
        $pending = get_transient( self::$adapter['option'] . '_proof_' . hash('sha256', $data['nonce']) );
        if ( ! is_array($pending) || ! user_can($pending['user_id'] ?? 0, 'manage_options') || ! is_int($data['expires'] ?? null) || $data['expires'] < time() || $data['expires'] > time() + 120 ) return $deny;
        foreach (array('nonce','expires','site','provider','plugin','account_id','properties_hash') as $field) if (($data[$field] ?? null) !== ($pending[$field] ?? null)) return $deny;
        if ($pending['site'] !== home_url('/') || $pending['provider'] !== self::provider() || $pending['plugin'] !== self::$adapter['slug']) return $deny;
        if ( ( $data['replacement_hash'] ?? null ) !== ( $pending['replacement_hash'] ?? null ) ) return $deny;
        $text = implode("\n", array('vws-streaming-callback-v1',$data['nonce'],$data['expires'],$data['site'],$data['provider'],$data['plugin'],$data['account_id'],$data['properties_hash']));
        if ( isset( $pending['replacement_hash'] ) ) $text .= "\n" . $pending['replacement_hash'];
        return new \WP_REST_Response(array('proof'=>hash_hmac('sha256',$text,$pending['key'])),200,array('Cache-Control'=>'private, no-store'));
    }
    private static function form( string $operation ): void {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared form renderer escapes each attribute.
        echo self::form_start( self::$adapter['action'], $operation, self::$adapter['action'] );
    }
    private static function consent(): void {
        echo '<p><label><input type="checkbox" name="consent" value="1" required> ' . esc_html__( 'I agree to send this website and plugin identifier, my contact details and selected registration answers to VideoWhisper CRM for account setup and support.', 'videowhisper-video-conference' ) . '</label></p>';
    }
    private static function render_callback_review( array $state ): void {
        $review = get_transient( self::review_key() );
        try { $credentials = self::credentials( $state ); }
        catch ( \Throwable $error ) { return; }
        if ( ! is_array( $review ) || ! hash_equals( $review['session'], self::review_session( $credentials ) ) ) return;
        echo '<div class="vws-connect-card" id="vws-callback-review"><h3>' . esc_html__( 'Review callback changes', 'videowhisper-video-conference' ) . '</h3>';
        /* translators: %s: streaming account name. */
        echo '<p>' . esc_html( sprintf( __( 'Streaming account: %s', 'videowhisper-video-conference' ), $review['account_name'] ) ) . '</p>';
        echo '<p>' . esc_html__( 'Replacing a callback can interrupt applications that use the previous address. Confirm this streaming account is ready to use with this installation.', 'videowhisper-video-conference' ) . '</p><dl>';
        foreach ( array_merge( $review['different'], $review['missing'] ) as $property ) {
            $host = $review['hosts'][ $property ] ?? '';
            if ( $host ) {
                /* translators: %s: hostname of the provider account's current callback. */
                $current = sprintf( __( 'Currently configured on %s', 'videowhisper-video-conference' ), $host );
            } else {
                $current = in_array( $property, $review['missing'], true ) ? __( 'Currently empty', 'videowhisper-video-conference' ) : __( 'A different address is configured', 'videowhisper-video-conference' );
            }
            echo '<dt><strong>' . esc_html( $property ) . '</strong></dt><dd>' . esc_html( $current ) . '<br>' . esc_html__( 'Proposed callback', 'videowhisper-video-conference' ) . ' <code>' . esc_html( $review['desired'][ $property ] ) . '</code></dd>';
        }
        echo '</dl>';
        if ( $review['available'] ) {
            self::form( 'confirm_callback' );
            echo '<input type="hidden" name="review_id" value="' . esc_attr( $review['id'] ) . '"><p><button class="button button-primary">' . esc_html__( 'Confirm and replace callback', 'videowhisper-video-conference' ) . '</button></p></form>';
        } else {
            echo '<p>' . esc_html__( 'The provider needs an update before this change can be confirmed here. Contact support to review the callback on your account.', 'videowhisper-video-conference' ) . '</p>';
        }
        self::form( 'cancel_callback' );
        echo '<button class="button">' . esc_html__( 'Dismiss callback review', 'videowhisper-video-conference' ) . '</button></form></div>';
    }
    private static function render_selected_account( array $state ): void {
        $details = is_array( $state['account_details'] ?? null ) ? $state['account_details'] : array();
        $limits = array(
            'bitrate' => __( 'Video bitrate limit (kbps)', 'videowhisper-video-conference' ),
            'audioBitrate' => __( 'Audio bitrate limit (kbps)', 'videowhisper-video-conference' ),
            'width' => __( 'Maximum video width', 'videowhisper-video-conference' ),
            'height' => __( 'Maximum video height', 'videowhisper-video-conference' ),
            'frameRate' => __( 'Maximum frame rate', 'videowhisper-video-conference' ),
            'connections' => __( 'Maximum connections', 'videowhisper-video-conference' ),
            'totalBitrate' => __( 'Total bitrate limit (kbps)', 'videowhisper-video-conference' ),
        );
        echo '<div class="vws-connect-card"><h3>' . esc_html__( 'Connected streaming account', 'videowhisper-video-conference' ) . '</h3><dl class="vws-connect-detail">';
        echo '<dt>' . esc_html__( 'Account name', 'videowhisper-video-conference' ) . '</dt><dd><strong>' . esc_html( $state['selected_name'] ) . '</strong></dd>';
        echo '<dt>' . esc_html__( 'Streaming plan', 'videowhisper-video-conference' ) . '</dt><dd>' . esc_html( ( $details['plan_name'] ?? '' ) ?: __( 'Refresh account details to retrieve the current plan.', 'videowhisper-video-conference' ) ) . '</dd>';
        foreach ( $limits as $key => $label ) {
            if ( isset( $details['limits'][ $key ] ) && is_numeric( $details['limits'][ $key ] ) ) {
                $number = (float) $details['limits'][ $key ];
                echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( number_format_i18n( $number, floor( $number ) === $number ? 0 : 2 ) ) . '</dd>';
            }
        }
        foreach ( call_user_func( self::$adapter['properties'] ) as $key => $url ) {
            $status = __( 'Refresh account details to check the provider callback.', 'videowhisper-video-conference' );
            if ( $details ) {
                $status = __( 'Configured for this site', 'videowhisper-video-conference' );
                if ( in_array( $key, $details['missing'], true ) ) $status = __( 'Callback setup required', 'videowhisper-video-conference' );
                elseif ( in_array( $key, $details['different'], true ) ) {
                    $host = $details['hosts'][ $key ] ?? '';
                    /* translators: %s: hostname of the currently configured callback. */
                    $status = $host ? sprintf( __( 'A different callback is configured on %s', 'videowhisper-video-conference' ), $host ) : __( 'A different callback is configured', 'videowhisper-video-conference' );
                }
            }
            echo '<dt>' . esc_html( $key ) . '</dt><dd>' . esc_html( $status ) . '<br><code>' . esc_html( $url ) . '</code></dd>';
        }
        if ( ! empty( $details['refreshed'] ) ) echo '<dt>' . esc_html__( 'Last refreshed', 'videowhisper-video-conference' ) . '</dt><dd>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $details['refreshed'] ) ) . '</dd>';
        echo '</dl><div class="vws-connect-actions">';
        $actions = array(
            'refresh_selected' => __( 'Refresh account details', 'videowhisper-video-conference' ),
            'sync_selected' => __( 'Sync streaming settings', 'videowhisper-video-conference' ),
            'callback_selected' => __( 'Review or configure callback', 'videowhisper-video-conference' ),
        );
        if ( ! empty( self::$adapter['legacy_callbacks'] ) ) unset( $actions['callback_selected'] );
        foreach ( $actions as $operation => $label ) {
            self::form( $operation );
            echo '<button class="button">' . esc_html( $label ) . '</button></form>';
        }
        echo '</div><p><a href="' . esc_url( add_query_arg( 'accounts', '1', admin_url( self::$adapter['page'] ) ) ) . '">' . esc_html__( 'Switch or create an account', 'videowhisper-video-conference' ) . '</a></p></div>';
    }
    private static function render_support(): void {
        echo '<div class="vws-connect-card"><h3>' . esc_html__( 'Request setup or account support', 'videowhisper-video-conference' ) . '</h3>';
        self::form( 'support' );
        self::support_fields( self::$adapter['slug'], false );
        echo '</div>';
    }

    public static function render(): void {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $state = self::state();
        echo '<section class="vws-streaming-connect vws-connect-shell"><h2>' . esc_html__( 'Connect to VideoWhisper', 'videowhisper-video-conference' ) . '</h2><p>' . esc_html__( 'Optional turnkey streaming setup: request an account where offered, or connect an existing streaming account and configure compatible settings automatically. Manual server settings remain available without connecting. Service availability, capacity and plan terms are determined by the provider.', 'videowhisper-video-conference' ) . '</p>';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only allowlisted status message, no state change.
        $result = isset( $_GET['connection_result'] ) && is_string( $_GET['connection_result'] ) ? sanitize_key( wp_unslash( $_GET['connection_result'] ) ) : '';
        $registration_errors = array(
            'registration_name'   => __( 'Choose a different contact name with at least three characters. Use your own name and avoid reserved names such as Admin.', 'videowhisper-video-conference' ),
            'registration_login'  => __( 'This email is already registered. Use the existing contact form below to request a login code.', 'videowhisper-video-conference' ),
            'registration_wait'   => __( 'Too many registration attempts. Wait before trying again. If a code has arrived, use the existing contact form.', 'videowhisper-video-conference' ),
            'registration_failed' => __( 'Registration could not be confirmed. Check your email address and the required fields. If a code has arrived, use the existing contact form.', 'videowhisper-video-conference' ),
        );
        if ( isset( $registration_errors[ $result ] ) ) echo '<div class="notice notice-error inline" role="alert"><p>' . esc_html( $registration_errors[ $result ] ) . '</p></div>';
        if ( 'provider_update' === $result ) echo '<div class="notice notice-warning inline"><p><strong>' . esc_html( self::$adapter['name'] ?? self::$adapter['slug'] ) . ': </strong>' . esc_html__( 'This provider needs the safe callback provisioning update. No callback or manual setting was changed. Use manual setup or ask the provider to enable the atomic callback API.', 'videowhisper-video-conference' ) . '</p></div>';
        if ( 'failed' === $result ) echo '<div class="notice notice-error inline"><p><strong>' . esc_html( self::$adapter['name'] ?? self::$adapter['slug'] ) . ': </strong>' . esc_html__( 'The request failed. Check the email code, selected account and provider availability. If you were configuring a callback, start a new review to verify the current value. Existing streaming settings were retained.', 'videowhisper-video-conference' ) . '</p></div>';
        if ( 'support_failed' === $result ) echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The support draft could not be prepared. Check the connection and try again.', 'videowhisper-video-conference' ) . '</p></div>';
        if ( 'callback_changed' === $result ) echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The callback review expired or the account changed. Select the account again to review its current callback.', 'videowhisper-video-conference' ) . '</p></div>';
        if ( 'naming_unavailable' === $result ) echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The provider could not use the proposed account name. You can retry with the default account name if you approve that option below.', 'videowhisper-video-conference' ) . '</p></div>';
        if ( 'shared_contact_changed' === $result ) echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The shared contact changed or expired. Refresh the Updater connection and choose the contact again.', 'videowhisper-video-conference' ) . '</p></div>';
        if ( 'account_callback_conflict' === $result ) echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'This account has a login callback for another plugin or site. Choose a separate account for this plugin.', 'videowhisper-video-conference' ) . '</p></div>';
        if ( 'account_in_use' === $result ) echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Another active streaming plugin already uses this account. Choose a different account.', 'videowhisper-video-conference' ) . '</p></div>';
        if ( 'account_busy' === $result ) echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Another streaming account change is in progress. Try again shortly.', 'videowhisper-video-conference' ) . '</p></div>';
        $shared = self::shared_contact();
        $shared_active = ! empty( $state['shared_contact'] ) && $shared && $shared['contact_id'] === ( $state['contact_id'] ?? null );
        if ( $shared_active ) {
            echo '<p><strong>' . esc_html( $shared['label'] ?: __( 'Shared VideoWhisper contact', 'videowhisper-video-conference' ) ) . '</strong></p>';
        } elseif ( $shared ) {
            echo '<div class="vws-connect-card"><h3>' . esc_html( $shared['label'] ?: __( 'Shared VideoWhisper contact', 'videowhisper-video-conference' ) ) . '</h3><p>' . esc_html__( 'Use the existing contact to load accounts from VideoWhisper. Choose the streaming account for this plugin separately.', 'videowhisper-video-conference' ) . '</p>';
            self::form( 'use_shared_contact' );
            echo '<input type="hidden" name="contact_revision" value="' . esc_attr( self::contact_revision( $shared ) ) . '"><button class="button button-primary">' . esc_html__( 'Use this contact', 'videowhisper-video-conference' ) . '</button></form></div>';
        } elseif ( ! empty( $state['shared_contact'] ) ) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Renew the shared contact in its source plugin, or connect a different contact here.', 'videowhisper-video-conference' ) . '</p></div>';
        }
        if ( isset( $state['pending_email'] ) ) {
            echo '<div class="vws-connect-card"><h3>' . esc_html__( 'Confirm your email', 'videowhisper-video-conference' ) . '</h3>';
            self::form( 'confirm' );
            echo '<p>' . esc_html__( 'Check your email for the latest code. Confirmation may finish creating the account requested during registration.', 'videowhisper-video-conference' ) . '</p><table class="form-table" role="presentation"><tbody><tr><th scope="row"><label for="vws-connect-pin">' . esc_html__( 'Email confirmation or login code', 'videowhisper-video-conference' ) . '</label></th><td><input id="vws-connect-pin" name="pin" type="password" autocomplete="one-time-code" maxlength="128" required></td></tr></tbody></table><button class="button button-primary">' . esc_html__( 'Confirm email and finish account setup', 'videowhisper-video-conference' ) . '</button></form></div>';
        } elseif ( isset( $state['remote_token'] ) || $shared_active ) {
            if ( ! $shared_active && ( ! is_int( $state['expires'] ?? null ) || ( 0 !== $state['expires'] && $state['expires'] <= time() ) ) ) echo '<div class="notice notice-warning inline"><p><strong>' . esc_html( self::$adapter['name'] ?? self::$adapter['slug'] ) . ': </strong>' . esc_html__( 'This CRM login session expired. Disconnect it below, then request a new email code. Imported manual settings continue to work.', 'videowhisper-video-conference' ) . '</p></div>';
            $support = 'support' === self::connect_query( 'connect_view' );
            self::workflow_tabs( admin_url( self::$adapter['page'] ), $support );
            if ( $support ) {
                self::render_support();
                self::policy_links( self::$adapter['slug'] );
                echo '</section>';
                return;
            }
            self::render_callback_review( $state );
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This flag only changes the rendered panel.
            $picker = isset( $_GET['accounts'] ) && '1' === $_GET['accounts'];
            $has_selection = ! empty( $state['selected_name'] ) && self::selected_id( $state );
            if ( $has_selection && ! $picker ) {
                self::render_selected_account( $state );
            } else {
            if ( $has_selection ) echo '<p><a href="' . esc_url( admin_url( self::$adapter['page'] ) ) . '">' . esc_html__( 'Back to connected account', 'videowhisper-video-conference' ) . '</a></p>';
            echo '<div class="vws-connect-card"><h3>' . esc_html__( 'Your streaming accounts', 'videowhisper-video-conference' ) . '</h3><table class="widefat striped vws-connect-accounts"><thead><tr><th scope="col">' . esc_html__( 'Streaming account', 'videowhisper-video-conference' ) . '</th><th scope="col">' . esc_html__( 'Setup', 'videowhisper-video-conference' ) . '</th></tr></thead><tbody>';
            $host = self::site_host( home_url( '/' ) );
            foreach ( self::sorted_accounts( $state ) as $id => $name ) {
                $match = self::site_account( $state, (int) $id, $name, $host );
                echo '<tr class="' . esc_attr( $match ? 'vws-connect-site-account' : '' ) . '"><td><strong>' . esc_html( $name ) . '</strong>';
                if ( $match ) echo ' <span class="vws-connect-site-label">' . esc_html__( 'Related to this site', 'videowhisper-video-conference' ) . '</span>';
                if ( self::selected_id( $state ) === (int) $id ) echo ' <span class="vws-connect-site-label">' . esc_html__( 'Current account for this plugin', 'videowhisper-video-conference' ) . '</span>';
                elseif ( ( $state['updater_account_id'] ?? null ) === (int) $id ) echo ' <span class="vws-connect-site-label">' . esc_html__( 'Updater account', 'videowhisper-video-conference' ) . '</span>';
                echo '</td><td>'; self::form( 'import' );
                echo '<input type="hidden" name="account_id" value="' . absint( $id ) . '"><p class="vws-connect-actions"><button class="button">' . esc_html__( 'Use this account', 'videowhisper-video-conference' ) . '</button>';
                if ( empty( self::$adapter['legacy_callbacks'] ) ) echo '<button class="button button-primary" name="configure_callback" value="1">' . esc_html__( 'Use account and configure callback', 'videowhisper-video-conference' ) . '</button>';
                echo '</p></form></td></tr>';
            }
            echo '</tbody></table>'; self::form( 'accounts' ); echo '<p><button class="button">' . esc_html__( 'Refresh account list', 'videowhisper-video-conference' ) . '</button></p></form>';
            if ( self::quota_summary( $state ) ) {
                $proposed = self::proposed_name();
                if ( $proposed ) echo '<p><strong>' . esc_html__( 'Proposed account name', 'videowhisper-video-conference' ) . '</strong> <code>' . esc_html( $proposed ) . '</code></p>';
                if ( isset( $state['created_name'] ) ) {
                    /* translators: %s: account name returned after an account creation request. */
                    echo '<p>' . esc_html( sprintf( __( 'Account returned by the provider: %s', 'videowhisper-video-conference' ), $state['created_name'] ) ) . '</p>';
                }
                self::form( 'create' );
                echo '<p><label><input type="checkbox" name="allow_legacy_name" value="1"> ' . esc_html__( 'Allow the provider’s default name if it cannot use the proposed name.', 'videowhisper-video-conference' ) . '</label></p>';
                echo '<p><label><input type="checkbox" name="create_approved" value="1" required> ' . esc_html__( 'Create a testing account for this website under the provider’s current account terms and quota. This may send an account email. Existing domain accounts are not replaced.', 'videowhisper-video-conference' ) . '</label></p><button class="button">' . esc_html__( 'Create testing account', 'videowhisper-video-conference' ) . '</button></form>';
            } else {
                echo '<p>' . esc_html__( 'The provider is not offering another testing account for this contact right now.', 'videowhisper-video-conference' ) . '</p>';
            }
            echo '</div>';
            }
        } else {
            $selected = 'new' === self::connect_query( 'contact' ) ? 'new' : 'existing';
            self::contact_navigation( admin_url( self::$adapter['page'] ), $selected ); echo '<div class="vws-connect-card">';
            if ( 'existing' === $selected ) {
                echo '<h3>' . esc_html__( 'Existing VideoWhisper contact', 'videowhisper-video-conference' ) . '</h3>'; self::form( 'login' ); self::contact_inputs( self::$adapter['slug'] ); self::consent();
                echo '<button class="button button-primary">' . esc_html__( 'Email a login code', 'videowhisper-video-conference' ) . '</button></form>';
                echo '<h3>' . esc_html__( 'Already have a code?', 'videowhisper-video-conference' ) . '</h3>';
                self::form( 'code_login' ); self::contact_inputs( self::$adapter['slug'],  false, true ); self::consent();
                echo '<button class="button">' . esc_html__( 'Connect with this code', 'videowhisper-video-conference' ) . '</button></form>';
            } else {
                echo '<h3>' . esc_html__( 'New contact', 'videowhisper-video-conference' ) . '</h3>'; $form = self::saved_form();
                if ( ! $form ) {
                    self::form( 'load' ); self::consent(); echo '<button class="button button-primary">' . esc_html__( 'Load registration form', 'videowhisper-video-conference' ) . '</button></form>';
                } else {
                    echo '<h4>' . esc_html( $form['name'] ) . '</h4><p>' . esc_html( $form['instructions'] ) . '</p>'; self::form( 'register' ); self::contact_inputs( self::$adapter['slug'],  true );
                    echo '<table class="form-table" role="presentation"><tbody>';
                    foreach ( $form['fields'] as $name => $field ) {
                        $id = self::$adapter['slug'] . '-field-' . substr( hash( 'sha256', $name ), 0, 12 );
                        if ( 'Website' === $name ) { echo '<tr><th scope="row">' . esc_html__( 'Website', 'videowhisper-video-conference' ) . '</th><td><code>' . esc_html( home_url( '/' ) ) . '</code></td></tr>'; continue; }
                        if ( 'multiselect' === $field['type'] ) {
                            echo '<tr><th scope="row" id="' . esc_attr( $id ) . '">' . esc_html( $name ) . '</th><td><fieldset class="vws-connect-choices" aria-labelledby="' . esc_attr( $id ) . '">';
                            foreach ( $field['options'] as $option ) {
                                echo '<label><input type="checkbox" name="fields[' . esc_attr( $name ) . '][]" value="' . esc_attr( $option ) . '"> ' . esc_html( $option ) . '</label>';
                            }
                            if ( $field['required'] ) echo '<p class="description">' . esc_html__( 'Select at least one option.', 'videowhisper-video-conference' ) . '</p>';
                            if ( $field['instructions'] ) echo '<p class="description">' . esc_html( $field['instructions'] ) . '</p>';
                            echo '</fieldset></td></tr>';
                            continue;
                        }
                        echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $name ) . '</label></th><td>';
                        if ( 'select' === $field['type'] ) {
                            echo '<select id="' . esc_attr( $id ) . '" name="fields[' . esc_attr( $name ) . ']"' . ( $field['required'] ? ' required' : '' ) . ( $field['instructions'] ? ' aria-describedby="' . esc_attr( $id . '-help' ) . '"' : '' ) . '>';
                            echo '<option value="">' . esc_html__( 'Select an option', 'videowhisper-video-conference' ) . '</option>';
                            foreach ( $field['options'] as $option ) echo '<option value="' . esc_attr( $option ) . '">' . esc_html( $option ) . '</option>';
                            echo '</select>';
                        } elseif ( 'textarea' === $field['type'] ) echo '<textarea id="' . esc_attr( $id ) . '" name="fields[' . esc_attr( $name ) . ']" maxlength="2000"' . ( $field['instructions'] ? ' aria-describedby="' . esc_attr( $id . '-help' ) . '"' : '' ) . '></textarea>';
                        else echo '<input id="' . esc_attr( $id ) . '" name="fields[' . esc_attr( $name ) . ']" type="' . ( 'toggle' === $field['type'] ? 'checkbox' : 'text' ) . '" ' . ( 'toggle' === $field['type'] ? 'value="1"' : '' ) . ' maxlength="2000"' . ( $field['instructions'] ? ' aria-describedby="' . esc_attr( $id . '-help' ) . '"' : '' ) . '>';
                        if ( $field['instructions'] ) echo '<p class="description" id="' . esc_attr( $id . '-help' ) . '">' . esc_html( $field['instructions'] ) . '</p>';
                        echo '</td></tr>';
                    }
                    echo '</tbody></table>'; self::consent();
                    echo '<p>' . esc_html( $form['terms'] ?? '' ) . '</p><p><label><input type="checkbox" name="terms" value="1" required> ' . esc_html__( 'I accept the displayed registration terms and request a streaming account for this website where offered.', 'videowhisper-video-conference' ) . '</label></p><button class="button button-primary">' . esc_html__( 'Register with VideoWhisper', 'videowhisper-video-conference' ) . '</button>';
                    if ( ! empty( $form['termsUrl'] ) ) echo '<p><a href="' . esc_url( $form['termsUrl'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Registration terms', 'videowhisper-video-conference' ) . '</a></p>';
                    echo '</form>';
                }
            }
            echo '</div>';
        }
        if ( $state ) {
            self::form( 'disconnect' );
            echo '<p><button class="button">' . esc_html__( 'Disconnect CRM session', 'videowhisper-video-conference' ) . '</button></p><p>' . esc_html__( 'Disconnecting removes this administrator’s local CRM session only. Imported manual settings, meetings and provider accounts are retained; remote session retention and revocation follow provider policy.', 'videowhisper-video-conference' ) . '</p></form>';
        }
        self::policy_links( self::$adapter['slug'] ); echo '</section>';
    }
}
