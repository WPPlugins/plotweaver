<?php
/**
 * Calls to the PlotWeaver API.
 *
 * @package PlotWeaver
 */

defined( 'ABSPATH' ) || exit;

/**
 * A small client for the endpoints the plugin uses.
 */
class PlotWeaver_API {

	/**
	 * The API address. Filterable for testing.
	 *
	 * @return string
	 */
	public static function base() {
		return untrailingslashit( apply_filters( 'plotweaver_api_base', 'https://api.plotweaver.app/v1' ) );
	}

	/**
	 * Send a request.
	 *
	 * @param string $method  HTTP method.
	 * @param string $path    Path after /v1.
	 * @param array  $args    Optional 'json', 'query' and 'timeout'.
	 * @return array|WP_Error Array with 'body' and 'headers', or an error.
	 */
	public static function request( $method, $path, $args = array() ) {
		$key = PlotWeaver_Settings::api_key();
		if ( '' === $key ) {
			return new WP_Error( 'plotweaver_no_key', __( 'Add your PlotWeaver API key in Settings > PlotWeaver.', 'plotweaver' ) );
		}
		$url = self::base() . $path;
		if ( ! empty( $args['query'] ) ) {
			$url = add_query_arg( array_map( 'rawurlencode', $args['query'] ), $url );
		}
		$params = array(
			'method'  => $method,
			'timeout' => isset( $args['timeout'] ) ? (int) $args['timeout'] : 30,
			'headers' => array(
				'X-API-Key'           => $key,
				'X-PlotWeaver-Client' => 'plotweaver-wordpress/' . PLOTWEAVER_VERSION,
				'Accept'              => 'application/json, audio/wav',
			),
		);
		if ( isset( $args['json'] ) ) {
			$params['headers']['Content-Type'] = 'application/json';
			$params['body']                    = wp_json_encode( $args['json'] );
		}
		$res = wp_remote_request( $url, $params );
		if ( is_wp_error( $res ) ) {
			/* translators: %s: the network error */
			return new WP_Error( 'plotweaver_network', sprintf( __( 'Could not reach PlotWeaver: %s', 'plotweaver' ), $res->get_error_message() ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = wp_remote_retrieve_body( $res );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'plotweaver_http_' . $code, self::error_message( $code, $body ), array( 'status' => $code ) );
		}
		return array(
			'body'    => $body,
			'headers' => wp_remote_retrieve_headers( $res ),
		);
	}

	/**
	 * A readable message from an error response.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Response body.
	 * @return string
	 */
	public static function error_message( $code, $body ) {
		$data   = json_decode( (string) $body, true );
		$detail = is_array( $data ) && isset( $data['detail'] ) ? $data['detail'] : null;
		if ( is_array( $detail ) && isset( $detail['message'] ) ) {
			$detail = $detail['message'];
		} elseif ( is_array( $detail ) ) {
			$detail = wp_json_encode( $detail );
		}
		if ( 401 === $code ) {
			$detail = __( 'The API key was refused. Check it in Settings > PlotWeaver.', 'plotweaver' );
		}
		/* translators: 1: HTTP status, 2: the API's message */
		return sprintf( __( 'PlotWeaver answered %1$d: %2$s', 'plotweaver' ), $code, $detail ? $detail : __( 'no details', 'plotweaver' ) );
	}

	/**
	 * Generate speech.
	 *
	 * @param string $text     Up to 5,000 characters.
	 * @param string $language Language code.
	 * @param string $voice    Voice id, or '' for the default.
	 * @return array|WP_Error ['audio' => WAV bytes, 'voice' => the voice id used].
	 */
	public static function speech( $text, $language, $voice = '' ) {
		$json = array(
			'text'     => $text,
			'language' => $language,
		);
		if ( '' !== $voice ) {
			$json['voice_id'] = $voice;
		}
		$res = self::request(
			'POST',
			'/speech',
			array(
				'json'    => $json,
				'timeout' => 240,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( 'RIFF' !== substr( $res['body'], 0, 4 ) ) {
			return new WP_Error( 'plotweaver_bad_audio', __( 'PlotWeaver sent something that is not audio.', 'plotweaver' ) );
		}
		$used = isset( $res['headers']['x-voice'] ) ? (string) $res['headers']['x-voice'] : $voice;
		return array(
			'audio' => $res['body'],
			'voice' => $used,
		);
	}

	/**
	 * Voices for a language, cached for 12 hours.
	 *
	 * @param string $language Language code.
	 * @return array|WP_Error List of ['id' => ..., 'label' => ...].
	 */
	public static function voices( $language ) {
		$cache_key = 'plotweaver_voices_' . sanitize_key( $language );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$res = self::request( 'GET', '/voices', array( 'query' => array( 'language' => $language ) ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$list = json_decode( $res['body'], true );
		$out  = array();
		foreach ( is_array( $list ) ? $list : array() as $v ) {
			if ( empty( $v['voice_id'] ) ) {
				continue;
			}
			$label = isset( $v['name'] ) ? $v['name'] : $v['voice_id'];
			if ( isset( $v['type'] ) && 'cloned' === $v['type'] ) {
				/* translators: %s: voice name */
				$label = sprintf( __( '%s (your cloned voice)', 'plotweaver' ), $label );
			} elseif ( ! empty( $v['gender'] ) ) {
				$label .= ' (' . $v['gender'] . ')';
			}
			$out[] = array(
				'id'    => (string) $v['voice_id'],
				'label' => (string) $label,
			);
		}
		set_transient( $cache_key, $out, 12 * HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * Languages that can be spoken, cached for a day. Falls back to the Nigerian languages.
	 *
	 * @return array Code => name.
	 */
	public static function languages() {
		$fallback = array(
			'en'  => 'English (Nigerian)',
			'ha'  => 'Hausa',
			'ig'  => 'Igbo',
			'pcm' => 'Nigerian Pidgin',
			'yo'  => 'Yorùbá',
		);
		$cached   = get_transient( 'plotweaver_languages' );
		if ( is_array( $cached ) && $cached ) {
			return $cached;
		}
		if ( '' === PlotWeaver_Settings::api_key() ) {
			return $fallback;
		}
		$res = self::request( 'GET', '/languages', array( 'query' => array( 'service' => 'tts' ) ) );
		if ( is_wp_error( $res ) ) {
			return $fallback;
		}
		$list = json_decode( $res['body'], true );
		$out  = array();
		foreach ( is_array( $list ) ? $list : array() as $l ) {
			if ( ! empty( $l['code'] ) ) {
				$out[ (string) $l['code'] ] = isset( $l['name'] ) ? (string) $l['name'] : (string) $l['code'];
			}
		}
		if ( ! $out ) {
			return $fallback;
		}
		asort( $out );
		set_transient( 'plotweaver_languages', $out, DAY_IN_SECONDS );
		return $out;
	}
}
