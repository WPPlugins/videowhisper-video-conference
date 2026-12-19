<?php
/** Consent-first private CRM connection client, shared contract v1. @package VideoWhisper */
defined( 'ABSPATH' ) || exit;
if ( ! class_exists( 'VWS_CRM_Client_V1' ) ) {
	class VWS_CRM_Client_V1 {
		private static array $adapters = array();
		public static function register( array $adapter ) {
			$slug                    = $adapter['slug'];
			self::$adapters[ $slug ] = $adapter;
			if ( 1 !== count( self::$adapters ) ) {
				return; }
			add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
			add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
			add_action( 'admin_post_vws_crm_client', array( __CLASS__, 'post' ) );
			add_action( 'vws_crm_client_refresh_v1', array( __CLASS__, 'refresh' ) );
			add_action(
				'admin_init',
				static function () {
					if ( current_user_can( 'manage_options' ) && array_filter( self::$adapters, static fn( $a ) => ! empty( self::data( $a['slug'] )['consent'] ) ) && ! wp_next_scheduled( 'vws_crm_client_refresh_v1' ) ) {
						wp_schedule_single_event( time() + 30, 'vws_crm_client_refresh_v1' );
					} }
			);
			add_action(
				'rest_api_init',
				static function () {
					register_rest_route(
						'videowhisper-connection/v1',
						'/proof',
						array(
							'methods'             => 'POST',
							'permission_callback' => '__return_true',
							'callback'            => array( __CLASS__, 'proof' ),
						)
					);
				}
			);
		}
		private static function key( string $slug ) {
			return 'vws_crm_client_' . str_replace( '-', '_', $slug ); }
		private static function data( string $slug ) {
			$v = get_option( self::key( $slug ), array() );
			if ( is_array( $v ) && isset( $v['status'] ) && ! self::valid_status( $v['status'] ) ) {
				unset( $v['status'] ); }
			return is_array( $v ) ? $v : array(); }
		/** Provider responses and stored options are untrusted at the rendering boundary. */
		private static function valid_status( $v ) {
			if ( ! is_array( $v ) || ! is_string( $v['state'] ?? null ) || ! in_array( $v['state'], array( 'legacy', 'plan_changed', 'active', 'warning', 'paused', 'verification_required', 'plan_ended', 'trial_ended', 'unavailable' ), true ) ) {
				return false; }
			foreach ( array( 'due_at', 'remaining_seconds' ) as $key ) {
				if ( isset( $v[ $key ] ) && ( ! is_int( $v[ $key ] ) || $v[ $key ] < 0 || $v[ $key ] > 253402300799 ) ) {
					return false; }
			}
			foreach ( array( 'account_url', 'upgrade_url', 'renew_url', 'support_url' ) as $key ) {
				if ( isset( $v[ $key ] ) && ( ! is_string( $v[ $key ] ) || strlen( $v[ $key ] ) > 2048 ) ) {
					return false; }
			}
			return true;
		}
		/** Map the historical provider wire value for presentation without rewriting shared cached responses. */
		private static function service_state( array $status ): string {
			$state = $status['state'] ?? 'unavailable';
			return 'trial_ended' === $state ? 'plan_ended' : $state;
		}
		private static function credentials( array $a ) {
			if ( isset( $a['credentials'] ) ) {
				return call_user_func( $a['credentials'] ); }
			return self::data( $a['slug'] );
		}
		public static function menu() {
			foreach ( self::$adapters as $a ) {
				add_submenu_page(
					$a['parent'] ?? 'options-general.php',
					$a['labels']['title'],
					$a['labels']['menu'],
					'manage_options',
					'vws-crm-' . $a['slug'],
					static function () use ( $a ) {
							self::render( $a );
					}
				); }
		}
		private static function form( array $a, string $operation ) {
			return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="vws_crm_client"><input type="hidden" name="plugin" value="' . esc_attr( $a['slug'] ) . '"><input type="hidden" name="operation" value="' . esc_attr( $operation ) . '">' . wp_nonce_field( 'vws_crm_client_' . $a['slug'], '_wpnonce', true, false ); }
		private static function provider() {
			return 'https://consult.videowhisper.com'; }
		private static function request( string $route, array $body ) {
			$response = wp_safe_remote_post(
				self::provider() . '/wp-json/video-live-support/v1/' . $route,
				array(
					'timeout'             => 15,
					'redirection'         => 0,
					'limit_response_size' => 262144,
					'headers'             => array( 'Content-Type' => 'application/json' ),
					'body'                => wp_json_encode( $body ),
				)
			);
			if ( is_wp_error( $response ) ) {
				throw new RuntimeException( 'network' ); }
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( 200 !== wp_remote_retrieve_response_code( $response ) || ! is_array( $data ) || isset( $data['error'] ) || isset( $data['code'] ) ) {
				throw new RuntimeException( 'provider' ); }
			if ( ( str_ends_with( $route, '/status' ) || str_ends_with( $route, '/verify' ) ) && ! self::valid_status( $data ) ) {
				throw new RuntimeException( 'provider_shape' ); }
			return $data;
		}
		/** Public endpoint returns only a purpose-bound MAC; it grants neither service nor CRM access. */
		public static function proof( WP_REST_Request $request ) {
			$c    = $request->get_json_params();
			$slug = $c['plugin'] ?? null;
			$a    = is_string( $slug ) ? ( self::$adapters[ $slug ] ?? null ) : null;
			if ( ! $a || ! is_array( $c ) || 1 !== ( $c['version'] ?? 0 ) || ! is_string( $c['nonce'] ?? null ) || ! preg_match( '/\A[a-f0-9]{48}\z/', $c['nonce'] ) || ! is_int( $c['expires'] ?? null ) || $c['expires'] < time() || $c['expires'] > time() + 120 || ( $c['provider'] ?? '' ) !== self::provider() || ( $c['site'] ?? '' ) !== trailingslashit( home_url() ) || ! is_int( $c['account_id'] ?? null ) || $c['account_id'] < 0 ) {
				return new WP_Error( 'vws_proof', $a['labels']['proof_error'] ?? '', array( 'status' => 403 ) ); }
			$credentials = self::credentials( $a );
			$saved       = self::data( $slug );
			$token       = $credentials['account_token'] ?? ( $saved['connection_token'] ?? '' );
			if ( ( empty( $credentials['consent'] ) && empty( $saved['consent'] ) ) || ! is_string( $token ) || strlen( $token ) < 16 ) {
				return new WP_Error( 'vws_proof', $a['labels']['proof_error'], array( 'status' => 403 ) ); }
			$proof_key = $saved['proof_key'] ?? '';
			if ( ! is_string( $proof_key ) || ! preg_match( '/\A[a-f0-9]{64}\z/', $proof_key ) || ! hash_equals( $saved['proof_binding'] ?? '', hash( 'sha256', $token ) ) ) {
				return new WP_Error( 'vws_proof', $a['labels']['proof_error'], array( 'status' => 403 ) ); }
			$text = implode( "\n", array( 'vws-site-proof-v1', $c['nonce'], $c['expires'], $c['site'], $c['provider'], $c['plugin'], $c['account_id'] ) );
			$r    = new WP_REST_Response( array( 'proof' => hash_hmac( 'sha256', $text, $proof_key ) ) );
			$r->header( 'Cache-Control', 'private, no-store' );
			return $r;
		}
		private static function status_html( array $a, array $v ) {
			$labels = $a['labels'];
			$key    = self::service_state( $v );
			// Preserve labels from older adapters registered by other installed plugins.
			if ( 'plan_ended' === $key && ! isset( $labels[ $key ] ) ) {
				$key = 'trial_ended'; } 
			$html   = '<p><strong>' . esc_html( $labels[ $key ] ?? $labels['unavailable'] ) . '</strong></p>';
			if ( ! empty( $v['due_at'] ) ) {
				$html .= '<p>' . esc_html( sprintf( $labels['deadline'], wp_date( get_option( 'date_format' ), (int) $v['due_at'] ) ) ) . '</p>'; }
			if ( isset( $v['remaining_seconds'] ) ) {
				$html .= '<p>' . esc_html( call_user_func( $a['days_label'], max( 0, (int) ceil( $v['remaining_seconds'] / DAY_IN_SECONDS ) ) ) ) . '</p>'; }
			foreach ( array(
				'account_url' => 'manage',
				'upgrade_url' => 'upgrade',
				'renew_url'   => 'renew',
				'support_url' => 'support',
			) as $key => $label ) {
				// Links are fixed provider destinations; a response cannot inject an arbitrary URL.
				$url = $v[ $key ] ?? '';
				if ( 'support_url' === $key && is_string( $url ) ) {
					$url = add_query_arg(
						array(
							'Website' => home_url( '/' ),
							'Plugin'  => $a['slug'],
						),
						$url
					); }
				$p = is_string( $url ) ? wp_parse_url( $url ) : array();
				if ( ( $p['scheme'] ?? '' ) === 'https' && in_array( $p['host'] ?? '', array( 'consult.videowhisper.com', 'webrtchost.com' ), true ) && ! isset( $p['user'] ) && ! isset( $p['pass'] ) && ! isset( $p['port'] ) ) {
					$html .= '<a class="button" href="' . esc_url( $url ) . '">' . esc_html( $labels[ $label ] ) . '</a> '; }
			}
			return $html;
		}
		public static function render( array $a ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return; }
			$d             = self::data( $a['slug'] );
			$credentials   = self::credentials( $a );
			$current_token = $credentials['account_token'] ?? ( $d['connection_token'] ?? '' );
			if ( isset( $d['fingerprint'] ) && ! hash_equals( $d['fingerprint'], hash( 'sha256', $current_token ) ) ) {
				unset( $d['status'] ); }
			$labels = $a['labels'];
			echo '<div class="wrap"><h1>' . esc_html( $labels['title'] ) . '</h1><p>' . esc_html( $labels['intro'] ) . '</p>';
			if ( ! empty( $d['revocation_pending'] ) ) {
				echo '<p>' . esc_html( $labels['disconnect_info'] ) . '</p>'; }
			if ( ! empty( $d['error'] ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html( $labels['failure'] ) . '</p></div>'; }
			if ( ! empty( $d['status'] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
				echo self::status_html( $a, $d['status'] );
				echo '<p>' . esc_html( sprintf( $labels['checked'], wp_date( 'Y-m-d H:i', (int) ( $d['checked'] ?? 0 ) ) ) ) . '</p>'; }
			if ( ! empty( $a['generic'] ) && empty( $d['connection_token'] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
				echo self::form( $a, 'register' ) . '<p><label>' . esc_html( $labels['name'] ) . ' <input name="name" required maxlength="100"></label></p><p><label>' . esc_html( $labels['email'] ) . ' <input name="email" type="email" required maxlength="200"></label></p><p><label><input type="checkbox" required name="consent" value="1"> ' . esc_html( $labels['consent'] ) . '</label></p><button class="button">' . esc_html( $labels['register'] ) . '</button></form>';
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
				echo self::form( $a, 'login' ) . '<p><label>' . esc_html( $labels['email'] ) . ' <input name="email" type="email" required></label></p><p><label><input type="checkbox" required name="consent" value="1"> ' . esc_html( $labels['consent'] ) . '</label></p><button class="button">' . esc_html( $labels['login'] ) . '</button></form>';
				if ( ! empty( $d['pending_email'] ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
					echo self::form( $a, 'confirm' ) . '<p><label>' . esc_html( $labels['pin'] ) . ' <input name="pin" required autocomplete="one-time-code" maxlength="128"></label></p><button class="button">' . esc_html( $labels['confirm'] ) . '</button></form>'; }
			} else {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
				echo self::form( $a, 'refresh' ) . '<p><label><input type="checkbox" name="consent" value="1" ' . checked( ! empty( $d['consent'] ) || ! empty( $credentials['consent'] ), true, false ) . '> ' . esc_html( $labels['consent'] ) . '</label></p><button class="button button-primary">' . esc_html( $labels['refresh'] ) . '</button></form>';
				if ( ! empty( $current_token ) && ( ! empty( $d['consent'] ) || ! empty( $credentials['consent'] ) ) && 'active' !== ( $d['status']['state'] ?? '' ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
					echo self::form( $a, 'verify' ) . '<p><button class="button">' . esc_html( $labels['verify'] ) . '</button></p></form>';
				}
				if ( ! empty( $current_token ) && is_callable( $a['after_status'] ?? null ) ) {
					call_user_func( $a['after_status'] );
				}
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
			echo self::form( $a, 'restore' ) . '<p><button class="button">' . esc_html( $labels['restore'] ) . '</button></p></form>';
			if ( ! empty( $a['generic'] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
				echo self::form( $a, 'disconnect' ) . '<p><button class="button">' . esc_html( $labels['disconnect'] ) . '</button></p></form>'; }
			echo '<p>' . esc_html( $labels['benefit'] ) . '</p><p><a href="https://www.videowhisper.com/view.php?p=Privacy+Policy">' . esc_html( $labels['privacy'] ) . '</a> · <a href="https://www.videowhisper.com/view.php?p=Terms+of+Use">' . esc_html( $labels['terms'] ) . '</a></p></div>';
		}
		public static function post() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( '', '', array( 'response' => 403 ) ); }
			$in   = wp_unslash( $_POST );
			$slug = $in['plugin'] ?? '';
			$a    = is_string( $slug ) ? ( self::$adapters[ $slug ] ?? null ) : null;
			if ( ! $a ) {
				wp_die( '', '', array( 'response' => 400 ) ); }
			check_admin_referer( 'vws_crm_client_' . $slug );
			$d  = self::data( $slug );
			$c  = self::credentials( $a );
			$op = $in['operation'] ?? '';
			try {
				if ( in_array( $op, array( 'snooze', 'hide', 'restore' ), true ) ) {
					$key = self::key( $slug ) . '_notice_' . hash( 'sha256', ( $c['account_token'] ?? '' ) . '|' . ( $d['connection_token'] ?? '' ) );
					update_user_meta( get_current_user_id(), $key, 'hide' === $op ? -1 : ( 'snooze' === $op ? time() + DAY_IN_SECONDS : 0 ) );
				} elseif ( 'disconnect' === $op && ! empty( $a['generic'] ) ) {
					$revocation_failed = false;
					try {
						self::request(
							'connection/disconnect',
							array(
								'connection_token' => $d['connection_token'] ?? '',
								'site'             => home_url( '/' ),
								'plugin'           => $slug,
							)
						); } catch ( Throwable $e ) {
						$revocation_failed = true; }
						$d = array( 'revocation_pending' => $revocation_failed ); } elseif ( in_array( $op, array( 'register', 'login' ), true ) && ! empty( $a['generic'] ) ) {
					if ( '1' !== ( $in['consent'] ?? '' ) || ! is_string( $in['email'] ?? null ) || ! is_email( $in['email'] ) ) {
						throw new RuntimeException( 'consent' ); }
					$payload = array(
						'email'           => sanitize_email( $in['email'] ),
						'name'            => is_string( $in['name'] ?? null ) ? sanitize_text_field( $in['name'] ) : '',
						'client_plugin'   => $slug,
						'client_site_url' => home_url( '/' ),
						'connection_only' => 1,
					);
					self::request( 'remote/' . $op, $payload );
					$d['pending_email'] = $payload['email'];
					$d['consent']       = time();
						} elseif ( 'confirm' === $op && ! empty( $a['generic'] ) ) {
							if ( empty( $d['consent'] ) || empty( $d['pending_email'] ) || ! is_string( $in['pin'] ?? null ) || strlen( $in['pin'] ) > 128 ) {
								throw new RuntimeException( 'confirmation' ); }
							$result = self::request(
								'remote/confirm',
								array(
									'email'           => $d['pending_email'],
									'pin'             => $in['pin'],
									'client_plugin'   => $slug,
									'client_site_url' => home_url( '/' ),
									'connection_only' => 1,
								)
							);
							if ( ! is_string( $result['connection_token'] ?? null ) || ! preg_match( '/\Avwc_[a-f0-9]{64}\z/', $result['connection_token'] ) ) {
								throw new RuntimeException( 'scope' ); }
							$d['connection_token'] = $result['connection_token'];
							unset( $d['pending_email'] );
						} elseif ( in_array( $op, array( 'refresh', 'verify' ), true ) ) {
							if ( 'refresh' === $op ) {
								if ( '1' !== ( $in['consent'] ?? '' ) ) {
												throw new RuntimeException( 'consent' );
								} $d['consent'] = time(); }
							if ( empty( $d['consent'] ) && empty( $c['consent'] ) ) {
								throw new RuntimeException( 'consent' ); }
							$body = array(
								'site'   => home_url( '/' ),
								'plugin' => $slug,
							);
							if ( ! empty( $a['generic'] ) ) {
								$body['connection_token'] = $d['connection_token'] ?? '';
								$route                    = 'connection/'; } else {
												$body['account_token'] = $c['account_token'] ?? '';
												$route                 = 'lifecycle/'; }
								if ( 'verify' === $op ) {
									$private_token = $body['account_token'] ?? $body['connection_token'] ?? '';
									if ( empty( $d['proof_key'] ) || ! hash_equals( $d['proof_binding'] ?? '', hash( 'sha256', $private_token ) ) ) {
										$d['proof_key']     = bin2hex( random_bytes( 32 ) );
										$d['proof_binding'] = hash( 'sha256', $private_token ); }
									$body['proof_key'] = $d['proof_key'];
									update_option( self::key( $slug ), $d, false );
								}
								$d['status']      = self::request( $route . ( 'verify' === $op ? 'verify' : 'status' ), $body );
								$d['checked']     = time();
								$d['fingerprint'] = hash( 'sha256', $body['account_token'] ?? $body['connection_token'] ?? '' );
						} else {
							throw new RuntimeException( 'operation' ); }
						unset( $d['error'] );
			} catch ( Throwable $e ) {
				$d['error'] = time(); }
			update_option( self::key( $slug ), $d, false );
			wp_safe_redirect( admin_url( 'admin.php?page=vws-crm-' . $slug ) );
			exit;
		}
		/** Poll only after explicit site consent; no credentials or private responses enter browser configuration. */
		public static function refresh() {
			foreach ( self::$adapters as $a ) {
				$d = self::data( $a['slug'] );
				if ( isset( $d['fingerprint'] ) ) {
					$active = self::credentials( $a );
					$token  = $active['account_token'] ?? ( $d['connection_token'] ?? '' );
					if ( ! hash_equals( $d['fingerprint'], hash( 'sha256', $token ) ) ) {
						unset( $d['status'] ); }
				}
				$c = self::credentials( $a );
				if ( empty( $d['consent'] ) || (int) ( $d['attempted'] ?? 0 ) > time() - HOUR_IN_SECONDS ) {
					continue; }
				$token = ! empty( $a['generic'] ) ? ( $d['connection_token'] ?? '' ) : ( $c['account_token'] ?? '' );
				if ( ! is_string( $token ) || strlen( $token ) < 16 ) {
					continue; }
				$fingerprint = hash( 'sha256', $token );
				if ( isset( $d['fingerprint'] ) && ! hash_equals( $d['fingerprint'], $fingerprint ) ) {
					unset( $d['status'], $d['checked'] ); }
				$d['attempted']   = time();
				$d['fingerprint'] = $fingerprint;
				try {
					$body = array(
						'site'   => home_url( '/' ),
						'plugin' => $a['slug'],
					);
					$body[ ! empty( $a['generic'] ) ? 'connection_token' : 'account_token' ] = $token;
					$d['status']  = self::request( ! empty( $a['generic'] ) ? 'connection/status' : 'lifecycle/status', $body );
					$d['checked'] = time();
					unset( $d['error'] );
				} catch ( Throwable $e ) {
					$d['error'] = time(); }
				update_option( self::key( $a['slug'] ), $d, false );
			}
		}
		public static function notices() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return; }
			foreach ( self::$adapters as $a ) {
				$d = self::data( $a['slug'] );
				if ( isset( $d['fingerprint'] ) ) {
					$active = self::credentials( $a );
					$token  = $active['account_token'] ?? ( $d['connection_token'] ?? '' );
					if ( ! hash_equals( $d['fingerprint'], hash( 'sha256', $token ) ) ) {
						unset( $d['status'] ); }
				}
				$c             = self::credentials( $a );
				$labels        = $a['labels'];
				$v             = $d['status'] ?? array();
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only menu context for a notice. All account changes require a separate nonce-protected POST.
				$request_page  = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only menu context for a notice. All account changes require a separate nonce-protected POST.
				$request_tab   = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
				$parent        = $a['parent'] ?? '';
				$on_connection = $request_page === $parent && 'videowhisper' === $request_tab;
				if ( $on_connection && ! $v ) {
					echo '<div class="notice notice-info"><p><a href="' . esc_url( admin_url( 'admin.php?page=vws-crm-' . $a['slug'] ) ) . '">' . esc_html( $labels['menu'] ) . '</a> · ' . esc_html( $labels['intro'] ) . '</p></div>'; }
				if ( ! $v || ( ! $on_connection && ! in_array( self::service_state( $v ), array( 'warning', 'paused', 'verification_required', 'plan_ended' ), true ) ) ) {
					continue; }
				$key    = self::key( $a['slug'] ) . '_notice_' . hash( 'sha256', ( $c['account_token'] ?? '' ) . '|' . ( $d['connection_token'] ?? '' ) );
				$hidden = (int) get_user_meta( get_current_user_id(), $key, true );
				if ( ! $on_connection && ( -1 === $hidden || $hidden > time() ) ) {
					continue; }
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
				echo '<div class="notice notice-warning"><p><strong>' . esc_html( $a['labels']['title'] ) . '</strong></p>' . self::status_html( $a, $v );
				if ( (int) ( $d['checked'] ?? 0 ) < time() - HOUR_IN_SECONDS ) {
					echo '<p>' . esc_html( $labels['stale'] ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=vws-crm-' . $a['slug'] ) ) . '">' . esc_html( $labels['refresh'] ) . '</a></p>'; }
				foreach ( array(
					'snooze' => 'snooze',
					'hide'   => 'hide',
				) as $op => $label ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
					echo self::form( $a, $op ) . '<p><button class="button">' . esc_html( $labels[ $label ] ) . '</button></p></form>'; }
				echo '</div>';
			}
		}
	}
}
