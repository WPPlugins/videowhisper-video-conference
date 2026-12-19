<?php
/** Domain proof is available only for credentials imported from Consult. */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-vws-crm-client-v1.php';

function vwconf_service_fingerprint( array $settings ): string {
	foreach ( array( 'socket', 'account', 'token' ) as $key ) {
		if ( ! isset( $settings[ $key ] ) || ! is_string( $settings[ $key ] ) || '' === $settings[ $key ] ) {
			return '';
		}
	}
	return hash( 'sha256', wp_json_encode( array( home_url( '/' ), $settings['socket'], $settings['account'], $settings['token'] ) ) );
}

/** Preserve imported-account ownership and consent from earlier releases. */
function vwconf_service_binding() {
	$binding = get_option( 'vwconf_service_import' );
	if ( false === $binding ) {
		// Legacy option name retained only for migration of existing installations.
		$previous = get_option( 'vwconf_trial_import' );
		if ( is_array( $previous ) && ! empty( $previous['owner'] ) && is_string( $previous['fingerprint'] ?? null )
			&& hash_equals( $previous['fingerprint'], vwconf_service_fingerprint( vwconf_settings() ) ) ) {
			add_option( 'vwconf_service_import', $previous, '', false );
			$binding = get_option( 'vwconf_service_import' );
			if ( false !== $binding ) {
				delete_option( 'vwconf_trial_import' );
			}
		}
	}
	return $binding;
}

function vwconf_forget_service(): void {
	delete_option( 'vwconf_trial_import' ); // Clear the migration source on disconnect or credential replacement.
	delete_option( 'vwconf_service_import' );
	delete_option( 'vws_crm_client_videowhisper_video_conference' );
}

function vwconf_bind_service( array $mapped ): void {
	$fingerprint = vwconf_service_fingerprint( $mapped );
	if ( ! $fingerprint || ! hash_equals( $fingerprint, vwconf_service_fingerprint( vwconf_settings() ) ) ) {
		return;
	}
	$binding = array( 'fingerprint' => $fingerprint, 'owner' => get_current_user_id() );
	if ( vwconf_service_binding() !== $binding ) {
		vwconf_forget_service();
		update_option( 'vwconf_service_import', $binding, false );
	}
}

function vwconf_service_token(): string {
	$binding = vwconf_service_binding();
	$current = vwconf_settings();
	if ( ! is_array( $binding ) || empty( $binding['owner'] ) || empty( $binding['fingerprint'] )
		|| ! is_string( $binding['fingerprint'] ) || ! hash_equals( $binding['fingerprint'], vwconf_service_fingerprint( $current ) ) ) {
		return '';
	}
	return $current['token'];
}

add_action(
	'update_option_vwconf_settings',
	static function ( $previous, $next ) {
		if ( vwconf_service_fingerprint( (array) $previous ) !== vwconf_service_fingerprint( (array) $next ) ) {
			vwconf_forget_service();
		}
	},
	10, 2
);
add_action( 'delete_option_vwconf_settings', 'vwconf_forget_service' );
add_action(
	'deleted_option',
	static function ( $key ) {
		if ( ! str_starts_with( $key, 'vwconf_crm_connection_' ) ) {
			return;
		}
		$binding = vwconf_service_binding();
		if ( ! empty( $binding['owner'] ) && 'vwconf_crm_connection_' . get_current_blog_id() . '_' . $binding['owner'] === $key ) {
			vwconf_forget_service();
		}
	}
);

function vwconf_service_link(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( vwconf_service_token() ) {
		echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'edit.php?post_type=vwconf_meeting&page=vws-crm-videowhisper-video-conference' ) ) . '">' . esc_html__( 'Check streaming service status and verify domain', 'videowhisper-video-conference' ) . '</a></p>';
	} elseif ( ! empty( vwconf_settings()['account'] ) ) {
		echo '<p>' . esc_html__( 'To check a VideoWhisper streaming account and verify its domain, import or sync the account on this screen first. Self-hosted meetings do not require verification.', 'videowhisper-video-conference' ) . '</p>';
	}
}

add_action(
	'init',
	static function () {
		if ( ! vwconf_service_token() ) {
			return;
		}
		VWS_CRM_Client_V1::register(
			array(
				'slug'        => 'videowhisper-video-conference',
				'parent'      => 'edit.php?post_type=vwconf_meeting',
				'credentials' => static function () {
					return array( 'account_token' => vwconf_service_token(), 'consent' => false );
				},
				'days_label'  => static function ( $days ) {
					/* translators: %d: days until the account's next service deadline. */
					return sprintf( _n( '%d day remains until the next deadline.', '%d days remain until the next deadline.', $days, 'videowhisper-video-conference' ), $days );
				},
				'labels'      => array(
					'disconnect_info'       => __( 'Disconnected locally. The provider could not confirm revocation; its limited site session will expire automatically. Contact support if you need it revoked sooner.', 'videowhisper-video-conference' ),
					'title'                 => __( 'Streaming service status and site verification', 'videowhisper-video-conference' ),
					'menu'                  => __( 'Streaming service status', 'videowhisper-video-conference' ),
					'intro'                 => __( 'Check the status and properties of the imported streaming account. Confirm the site with VideoWhisper when the configured service requires domain verification. A status refresh alone does not verify the domain.', 'videowhisper-video-conference' ),
					'active'                => __( 'Streaming plan active', 'videowhisper-video-conference' ),
					'warning'               => __( 'Streaming plan deadline approaching', 'videowhisper-video-conference' ),
					'plan_ended'            => __( 'Streaming plan ended; check your provider account', 'videowhisper-video-conference' ),
					// Older installed shared clients render the historical provider wire value directly.
					'trial_ended'           => __( 'Streaming plan ended; check your provider account', 'videowhisper-video-conference' ),
					'paused'                => __( 'Account paused', 'videowhisper-video-conference' ),
					'verification_required' => __( 'Verify this website domain', 'videowhisper-video-conference' ),
					'plan_changed'          => __( 'Streaming plan changed; review the current account details', 'videowhisper-video-conference' ),
					'legacy'                => __( 'Existing streaming account; check the current plan details', 'videowhisper-video-conference' ),
					'unavailable'           => __( 'Status needs review', 'videowhisper-video-conference' ),
					/* translators: %s: a localized date or time. */
					'deadline'              => __( 'Next deadline: %s', 'videowhisper-video-conference' ),
					/* translators: %d: remaining service plan days. */
					'remaining'             => __( 'Days remaining until the next deadline: %d', 'videowhisper-video-conference' ),
					/* translators: %s: a localized date or time. */
					'checked'               => __( 'Status checked: %s', 'videowhisper-video-conference' ),
					'manage'                => __( 'My Accounts', 'videowhisper-video-conference' ),
					'upgrade'               => __( 'Service plans', 'videowhisper-video-conference' ),
					'renew'                 => __( 'Renew / account details', 'videowhisper-video-conference' ),
					'support'               => __( 'Contact support', 'videowhisper-video-conference' ),
					'name'                  => __( 'Name', 'videowhisper-video-conference' ),
					'email'                 => __( 'Contact email', 'videowhisper-video-conference' ),
					'pin'                   => __( 'Confirmation or login code', 'videowhisper-video-conference' ),
					'register'              => __( 'Register with VideoWhisper', 'videowhisper-video-conference' ),
					'login'                 => __( 'Email me a login code', 'videowhisper-video-conference' ),
					'confirm'               => __( 'Confirm connection', 'videowhisper-video-conference' ),
					'consent'               => __( 'I agree to send this site URL, plugin identity and imported account credential to consult.videowhisper.com for status checks and domain verification. Status can refresh in the background.', 'videowhisper-video-conference' ),
					'refresh'               => __( 'Save consent and refresh status', 'videowhisper-video-conference' ),
					'verify'                => __( 'Verify domain', 'videowhisper-video-conference' ),
					'restore'               => __( 'Show notices again', 'videowhisper-video-conference' ),
					'disconnect'            => __( 'Disconnect this plugin', 'videowhisper-video-conference' ),
					'failure'               => __( 'The connection action could not be completed. Check the connection details, code or provider configuration, then retry. Existing credentials were retained.', 'videowhisper-video-conference' ),
					'benefit'               => __( 'Choose Verify domain to let VideoWhisper check a signed response from the public WordPress REST API. If it fails, check HTTPS and access to the REST API, then retry. Disconnect the importing CRM session to stop status checks.', 'videowhisper-video-conference' ),
					'privacy'               => __( 'Privacy policy', 'videowhisper-video-conference' ),
					'terms'                 => __( 'Terms', 'videowhisper-video-conference' ),
					'stale'                 => __( 'This status may be out of date. Refresh it before relying on the displayed deadline.', 'videowhisper-video-conference' ),
					'snooze'                => __( 'Hide for 24 hours', 'videowhisper-video-conference' ),
					'hide'                  => __( 'Hide notices for this account', 'videowhisper-video-conference' ),
					'proof_error'           => __( 'Connection proof rejected.', 'videowhisper-video-conference' ),
				),
			)
		);
	}
);
