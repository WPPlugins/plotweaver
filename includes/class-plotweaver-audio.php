<?php
/**
 * Making, storing and cleaning up the audio of a post.
 *
 * @package PlotWeaver
 */

defined( 'ABSPATH' ) || exit;

/**
 * Audio for posts. Each part of a post is a WAV file named by a hash of its words, language and voice,
 * so editing one paragraph only remakes that part. Work runs in WP-Cron, a few parts per run.
 */
class PlotWeaver_Audio {

	const META            = '_plotweaver_audio';
	const META_MODE       = '_plotweaver_mode';
	const META_LANG       = '_plotweaver_language';
	const META_VOICE      = '_plotweaver_voice';
	const HOOK            = 'plotweaver_generate';
	const SECONDS_PER_RUN = 25;
	const MAX_ATTEMPTS    = 3;

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'wp_after_insert_post', array( __CLASS__, 'on_save' ), 20, 2 );
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'delete_files' ) );
	}

	/**
	 * Stop scheduled work when the plugin is turned off.
	 */
	public static function deactivate() {
		wp_unschedule_hook( self::HOOK );
	}

	/**
	 * Whether a post should have audio.
	 *
	 * @param WP_Post $post The post.
	 * @return bool
	 */
	public static function wanted( $post ) {
		if ( ! $post || 'publish' !== $post->post_status || post_password_required( $post ) ) {
			return false;
		}
		$mode = get_post_meta( $post->ID, self::META_MODE, true );
		if ( 'off' === $mode ) {
			return false;
		}
		return 'on' === $mode || in_array( $post->post_type, (array) PlotWeaver_Settings::get( 'post_types' ), true );
	}

	/**
	 * The language and voice for a post.
	 *
	 * @param int $post_id Post id.
	 * @return array [language, voice]
	 */
	public static function voice_for( $post_id ) {
		$lang  = get_post_meta( $post_id, self::META_LANG, true );
		$voice = get_post_meta( $post_id, self::META_VOICE, true );
		$lang  = $lang ? $lang : PlotWeaver_Settings::get( 'language' );
		// A voice chosen in settings belongs to the settings language; another language uses its own default.
		if ( ! $voice && PlotWeaver_Settings::get( 'language' ) === $lang ) {
			$voice = PlotWeaver_Settings::get( 'voice' );
		}
		return array( (string) $lang, (string) $voice );
	}

	/**
	 * The parts a post's audio is made of.
	 *
	 * @param WP_Post $post The post.
	 * @return array List of ['hash' => ..., 'text' => ...].
	 */
	public static function plan( $post ) {
		list( $lang, $voice ) = self::voice_for( $post->ID );
		$text                 = PlotWeaver_Text::from_post( $post, (bool) PlotWeaver_Settings::get( 'include_title' ) );
		$parts                = array();
		foreach ( PlotWeaver_Text::split( $text ) as $chunk ) {
			$parts[] = array(
				'hash' => md5( $lang . '|' . $voice . '|' . $chunk ),
				'text' => $chunk,
			);
		}
		return $parts;
	}

	/**
	 * Queue audio after a post is saved, when settings ask for it.
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post    The post.
	 */
	public static function on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! PlotWeaver_Settings::get( 'auto' ) || ! self::wanted( $post ) || '' === PlotWeaver_Settings::api_key() ) {
			return;
		}
		self::queue( $post_id );
	}

	/**
	 * Queue a post's audio, unless it is already up to date.
	 *
	 * @param int  $post_id Post id.
	 * @param bool $force   Start again even if nothing changed (after a failure).
	 * @return bool Whether work was queued.
	 */
	public static function queue( $post_id, $force = false ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return false;
		}
		$plan  = self::plan( $post );
		$state = self::state( $post_id );
		$key   = md5( implode( ',', wp_list_pluck( $plan, 'hash' ) ) );
		if ( ! $plan ) {
			return false;
		}
		if ( ! $force && $key === $state['key'] && in_array( $state['status'], array( 'ready', 'queued', 'working' ), true ) ) {
			return false;
		}
		$state = array_merge(
			$state,
			array(
				'status'   => 'queued',
				'key'      => $key,
				'total'    => count( $plan ),
				'error'    => '',
				'attempts' => 0,
				'updated'  => time(),
			)
		);
		update_post_meta( $post_id, self::META, $state );
		if ( ! wp_next_scheduled( self::HOOK, array( (int) $post_id ) ) ) {
			wp_schedule_single_event( time(), self::HOOK, array( (int) $post_id ) );
		}
		return true;
	}

	/**
	 * The saved state of a post's audio.
	 *
	 * @param int $post_id Post id.
	 * @return array
	 */
	public static function state( $post_id ) {
		$state = get_post_meta( $post_id, self::META, true );
		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'status'   => '',
				'key'      => '',
				'parts'    => array(),
				'total'    => 0,
				'done'     => 0,
				'seconds'  => 0,
				'error'    => '',
				'attempts' => 0,
				'updated'  => 0,
			)
		);
	}

	/**
	 * Folder of a post's audio files.
	 *
	 * @param int $post_id Post id.
	 * @return array ['dir' => path, 'url' => address, 'rel' => path inside uploads].
	 */
	public static function folder( $post_id ) {
		$uploads = wp_upload_dir( null, false );
		$rel     = 'plotweaver/' . (int) $post_id;
		return array(
			'dir' => trailingslashit( $uploads['basedir'] ) . $rel,
			'url' => trailingslashit( $uploads['baseurl'] ) . $rel,
			'rel' => $rel,
		);
	}

	/**
	 * The filesystem, set up for direct writes in the uploads folder.
	 *
	 * @return WP_Filesystem_Base|null
	 */
	private static function fs() {
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		return $wp_filesystem ? $wp_filesystem : null;
	}

	/**
	 * Make the missing parts of a post's audio, for up to SECONDS_PER_RUN seconds, then schedule the rest.
	 *
	 * @param int $post_id Post id.
	 */
	public static function run( $post_id ) {
		$post_id = (int) $post_id;
		$lock    = 'plotweaver_lock_' . $post_id;
		if ( get_transient( $lock ) ) {
			return;
		}
		set_transient( $lock, 1, 5 * MINUTE_IN_SECONDS );
		// This run covers any run still waiting for the post; it schedules a new one if work is left.
		wp_clear_scheduled_hook( self::HOOK, array( $post_id ) );
		try {
			self::work( $post_id );
		} finally {
			delete_transient( $lock );
		}
	}

	/**
	 * The body of run().
	 *
	 * @param int $post_id Post id.
	 */
	private static function work( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || ! self::wanted( $post ) ) {
			return;
		}
		$fs = self::fs();
		if ( ! $fs ) {
			self::fail( $post_id, __( 'WordPress could not write to the uploads folder.', 'plotweaver' ) );
			return;
		}
		list( $lang, $voice ) = self::voice_for( $post_id );
		$plan                 = self::plan( $post );
		$folder               = self::folder( $post_id );
		wp_mkdir_p( $folder['dir'] );

		$state           = self::state( $post_id );
		$state['status'] = 'working';
		$state['total']  = count( $plan );
		$state['key']    = md5( implode( ',', wp_list_pluck( $plan, 'hash' ) ) );
		$started         = time();
		$missing         = 0;
		foreach ( $plan as $part ) {
			$file = $folder['dir'] . '/' . $part['hash'] . '.wav';
			if ( $fs->exists( $file ) ) {
				continue;
			}
			if ( time() - $started >= self::SECONDS_PER_RUN ) {
				++$missing;
				continue;
			}
			$made = PlotWeaver_API::speech( $part['text'], $lang, $voice );
			if ( is_wp_error( $made ) ) {
				self::retry_or_fail( $post_id, $state, $made );
				return;
			}
			if ( '' !== $made['voice'] ) {
				$state['voice_used'] = sanitize_key( $made['voice'] );
			}
			if ( ! $fs->put_contents( $file, $made['audio'], FS_CHMOD_FILE ) ) {
				self::fail( $post_id, __( 'WordPress could not save the audio in the uploads folder.', 'plotweaver' ) );
				return;
			}
			$state['attempts'] = 0;
		}

		$parts   = array();
		$seconds = 0.0;
		foreach ( $plan as $part ) {
			$file = $folder['dir'] . '/' . $part['hash'] . '.wav';
			if ( ! $fs->exists( $file ) ) {
				continue;
			}
			$length   = self::wav_seconds( $file );
			$seconds += $length;
			$parts[]  = array(
				'hash'    => $part['hash'],
				'seconds' => round( $length, 2 ),
			);
		}
		$state['done']    = count( $parts );
		$state['updated'] = time();
		$state['error']   = '';

		if ( $missing > 0 ) {
			update_post_meta( $post_id, self::META, $state );
			wp_schedule_single_event( time() + 5, self::HOOK, array( $post_id ) );
			return;
		}
		$state['status']   = 'ready';
		$state['parts']    = $parts;
		$state['language'] = $lang;
		$state['voice']    = '' !== $voice ? $voice : ( isset( $state['voice_used'] ) ? $state['voice_used'] : '' );
		$state['seconds']  = round( $seconds, 2 );
		update_post_meta( $post_id, self::META, $state );
		self::prune( $post_id, wp_list_pluck( $parts, 'hash' ) );
	}

	/**
	 * Try again later, or give up after MAX_ATTEMPTS or an error that a retry cannot fix.
	 *
	 * @param int      $post_id Post id.
	 * @param array    $state   Current state.
	 * @param WP_Error $error   What went wrong.
	 */
	private static function retry_or_fail( $post_id, $state, $error ) {
		$data              = $error->get_error_data();
		$status            = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
		$final             = in_array( $status, array( 400, 401, 402, 403, 404, 413, 422 ), true );
		$state['attempts'] = (int) $state['attempts'] + 1;
		if ( $final || $state['attempts'] >= self::MAX_ATTEMPTS ) {
			self::fail( $post_id, $error->get_error_message() );
			return;
		}
		$state['error']   = $error->get_error_message();
		$state['updated'] = time();
		update_post_meta( $post_id, self::META, $state );
		wp_schedule_single_event( time() + 60 * $state['attempts'], self::HOOK, array( $post_id ) );
	}

	/**
	 * Record a failure. The audio made so far stays, so a later try only makes what is missing.
	 *
	 * @param int    $post_id Post id.
	 * @param string $message What went wrong.
	 */
	private static function fail( $post_id, $message ) {
		$state            = self::state( $post_id );
		$state['status']  = 'failed';
		$state['error']   = $message;
		$state['updated'] = time();
		update_post_meta( $post_id, self::META, $state );
	}

	/**
	 * Delete a post's audio files that are no longer used.
	 *
	 * @param int   $post_id Post id.
	 * @param array $keep    Hashes to keep.
	 */
	private static function prune( $post_id, $keep ) {
		$fs     = self::fs();
		$folder = self::folder( $post_id );
		if ( ! $fs || ! $fs->is_dir( $folder['dir'] ) ) {
			return;
		}
		foreach ( (array) $fs->dirlist( $folder['dir'] ) as $name => $info ) {
			if ( preg_match( '/^([a-f0-9]{32})\.wav$/', $name, $m ) && ! in_array( $m[1], $keep, true ) ) {
				$fs->delete( $folder['dir'] . '/' . $name );
			}
		}
	}

	/**
	 * Delete all audio of a post.
	 *
	 * @param int $post_id Post id.
	 */
	public static function delete_files( $post_id ) {
		$folder = self::folder( $post_id );
		$fs     = self::fs();
		if ( $fs && $fs->is_dir( $folder['dir'] ) ) {
			$fs->delete( $folder['dir'], true );
		}
		wp_clear_scheduled_hook( self::HOOK, array( (int) $post_id ) );
	}

	/**
	 * Length of a WAV file in seconds, from its header.
	 *
	 * @param string $file Path.
	 * @return float
	 */
	public static function wav_seconds( $file ) {
		$fs   = self::fs();
		$data = $fs ? (string) $fs->get_contents( $file ) : '';
		if ( strlen( $data ) < 44 || 'RIFF' !== substr( $data, 0, 4 ) || 'WAVE' !== substr( $data, 8, 4 ) ) {
			return 0.0;
		}
		$rate   = 0;
		$offset = 12;
		$len    = strlen( $data );
		while ( $offset + 8 <= $len ) {
			$id   = substr( $data, $offset, 4 );
			$size = unpack( 'V', substr( $data, $offset + 4, 4 ) )[1];
			if ( 'fmt ' === $id ) {
				$rate = unpack( 'V', substr( $data, $offset + 16, 4 ) )[1];
			} elseif ( 'data' === $id ) {
				return $rate ? min( $size, $len - $offset - 8 ) / $rate : 0.0;
			}
			$offset += 8 + $size + ( $size % 2 );
		}
		return 0.0;
	}

	/**
	 * Addresses and lengths of a post's finished audio.
	 *
	 * @param int $post_id Post id.
	 * @return array|null ['parts' => [['src' => ..., 'seconds' => ...]], 'seconds' => total], or null.
	 */
	public static function playlist( $post_id ) {
		$state = self::state( $post_id );
		if ( 'ready' !== $state['status'] && ! ( $state['parts'] && in_array( $state['status'], array( 'queued', 'working', 'failed' ), true ) ) ) {
			return null;
		}
		if ( ! $state['parts'] ) {
			return null;
		}
		$folder = self::folder( $post_id );
		$parts  = array();
		foreach ( $state['parts'] as $part ) {
			$parts[] = array(
				'src'     => $folder['url'] . '/' . $part['hash'] . '.wav',
				'seconds' => (float) $part['seconds'],
			);
		}
		return array(
			'parts'    => $parts,
			'seconds'  => (float) $state['seconds'],
			'language' => isset( $state['language'] ) ? (string) $state['language'] : '',
			'voice'    => isset( $state['voice'] ) ? (string) $state['voice'] : '',
		);
	}
}
