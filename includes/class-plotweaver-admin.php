<?php
/**
 * The PlotWeaver box on the post edit screen.
 *
 * @package PlotWeaver
 */

defined( 'ABSPATH' ) || exit;

/**
 * Per-post settings, status and the Make audio button.
 */
class PlotWeaver_Admin {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_plotweaver_make', array( __CLASS__, 'make' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
	}

	/**
	 * Add the box to public post types.
	 */
	public static function add_box() {
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( 'attachment' === $type ) {
				continue;
			}
			add_meta_box( 'plotweaver', __( 'PlotWeaver audio', 'plotweaver' ), array( __CLASS__, 'render' ), $type, 'side' );
		}
	}

	/**
	 * The box.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function render( $post ) {
		wp_nonce_field( 'plotweaver_save', 'plotweaver_nonce' );
		$state     = PlotWeaver_Audio::state( $post->ID );
		$mode      = get_post_meta( $post->ID, PlotWeaver_Audio::META_MODE, true );
		$lang      = get_post_meta( $post->ID, PlotWeaver_Audio::META_LANG, true );
		$languages = PlotWeaver_API::languages();
		$default   = PlotWeaver_Settings::get( 'language' );
		$on_type   = in_array( $post->post_type, (array) PlotWeaver_Settings::get( 'post_types' ), true );
		?>
		<p>
			<label for="plotweaver-mode"><?php esc_html_e( 'Audio for this post', 'plotweaver' ); ?></label><br />
			<select id="plotweaver-mode" name="plotweaver_mode" style="width:100%;max-width:100%;box-sizing:border-box">
				<option value="" <?php selected( $mode, '' ); ?>>
					<?php echo esc_html( $on_type ? __( 'On (site setting)', 'plotweaver' ) : __( 'Off (site setting)', 'plotweaver' ) ); ?>
				</option>
				<option value="on" <?php selected( $mode, 'on' ); ?>><?php esc_html_e( 'On', 'plotweaver' ); ?></option>
				<option value="off" <?php selected( $mode, 'off' ); ?>><?php esc_html_e( 'Off', 'plotweaver' ); ?></option>
			</select>
		</p>
		<p>
			<label for="plotweaver-language"><?php esc_html_e( 'Language of this post', 'plotweaver' ); ?></label><br />
			<select id="plotweaver-language" name="plotweaver_language" style="width:100%;max-width:100%;box-sizing:border-box">
				<option value="" <?php selected( $lang, '' ); ?>>
					<?php
					/* translators: %s: the site's default language */
					echo esc_html( sprintf( __( 'Site setting (%s)', 'plotweaver' ), isset( $languages[ $default ] ) ? $languages[ $default ] : $default ) );
					?>
				</option>
				<?php foreach ( $languages as $code => $label ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $lang, $code ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p><strong><?php esc_html_e( 'Status:', 'plotweaver' ); ?></strong> <?php echo esc_html( self::status_text( $state ) ); ?></p>
		<?php if ( $state['error'] ) : ?>
			<p style="color:#b32d2e"><?php echo esc_html( $state['error'] ); ?></p>
		<?php endif; ?>
		<?php
		$playlist = PlotWeaver_Audio::playlist( $post->ID );
		if ( $playlist ) :
			?>
			<audio controls preload="none" src="<?php echo esc_url( $playlist['parts'][0]['src'] ); ?>" style="width:100%;max-width:100%;box-sizing:border-box"></audio>
			<?php if ( count( $playlist['parts'] ) > 1 ) : ?>
				<p class="description">
					<?php
					/* translators: %d: number of parts */
					echo esc_html( sprintf( _n( 'First part of %d. The player on the post plays them all.', 'First part of %d. The player on the post plays them all.', count( $playlist['parts'] ), 'plotweaver' ), count( $playlist['parts'] ) ) );
					?>
				</p>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( 'publish' === $post->post_status ) : ?>
			<p>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=plotweaver_make&post=' . $post->ID ), 'plotweaver_make_' . $post->ID ) ); ?>">
					<?php echo esc_html( 'ready' === $state['status'] ? __( 'Make audio again', 'plotweaver' ) : __( 'Make audio now', 'plotweaver' ) ); ?>
				</a>
			</p>
			<p class="description"><?php esc_html_e( 'Only the parts that changed are voiced again.', 'plotweaver' ); ?></p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Audio is made once the post is published.', 'plotweaver' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * A short description of the audio's state.
	 *
	 * @param array $state State from PlotWeaver_Audio::state().
	 * @return string
	 */
	public static function status_text( $state ) {
		switch ( $state['status'] ) {
			case 'ready':
				$secs = (int) round( $state['seconds'] );
				/* translators: %s: length of the audio, like 4:05 */
				return sprintf( __( 'Ready, %s long', 'plotweaver' ), sprintf( '%d:%02d', intdiv( $secs, 60 ), $secs % 60 ) );
			case 'queued':
				return __( 'Waiting to start', 'plotweaver' );
			case 'working':
				/* translators: 1: parts done, 2: all parts */
				return sprintf( __( 'Voicing part %1$d of %2$d', 'plotweaver' ), min( (int) $state['done'] + 1, max( 1, (int) $state['total'] ) ), max( 1, (int) $state['total'] ) );
			case 'failed':
				return __( 'Stopped', 'plotweaver' );
			default:
				return __( 'No audio yet', 'plotweaver' );
		}
	}

	/**
	 * Save the box.
	 *
	 * @param int $post_id Post id.
	 */
	public static function save( $post_id ) {
		if ( ! isset( $_POST['plotweaver_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['plotweaver_nonce'] ) ), 'plotweaver_save' ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$mode = isset( $_POST['plotweaver_mode'] ) ? sanitize_key( wp_unslash( $_POST['plotweaver_mode'] ) ) : '';
		$lang = isset( $_POST['plotweaver_language'] ) ? sanitize_key( wp_unslash( $_POST['plotweaver_language'] ) ) : '';
		if ( in_array( $mode, array( 'on', 'off' ), true ) ) {
			update_post_meta( $post_id, PlotWeaver_Audio::META_MODE, $mode );
		} else {
			delete_post_meta( $post_id, PlotWeaver_Audio::META_MODE );
		}
		if ( '' !== $lang ) {
			update_post_meta( $post_id, PlotWeaver_Audio::META_LANG, $lang );
		} else {
			delete_post_meta( $post_id, PlotWeaver_Audio::META_LANG );
		}
	}

	/**
	 * The Make audio button.
	 */
	public static function make() {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'plotweaver_make_' . $post_id );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You cannot change this post.', 'plotweaver' ) );
		}
		$notice = 'queued';
		if ( '' === PlotWeaver_Settings::api_key() ) {
			$notice = 'nokey';
		} elseif ( ! PlotWeaver_Audio::wanted( get_post( $post_id ) ) ) {
			$notice = 'off';
		} else {
			PlotWeaver_Audio::queue( $post_id, true );
			spawn_cron();
		}
		wp_safe_redirect( add_query_arg( 'plotweaver', $notice, get_edit_post_link( $post_id, 'url' ) ) );
		exit;
	}

	/**
	 * The notice after pressing Make audio.
	 */
	public static function notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which message to show.
		$notice = isset( $_GET['plotweaver'] ) ? sanitize_key( wp_unslash( $_GET['plotweaver'] ) ) : '';
		$text   = array(
			'queued' => __( 'PlotWeaver is voicing this post. Reload in a minute to see the progress.', 'plotweaver' ),
			'nokey'  => __( 'Add your PlotWeaver API key in Settings > PlotWeaver first.', 'plotweaver' ),
			'off'    => __( 'Audio is off for this post. Turn it on in the PlotWeaver audio box.', 'plotweaver' ),
		);
		if ( isset( $text[ $notice ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', 'queued' === $notice ? 'success' : 'warning', esc_html( $text[ $notice ] ) );
		}
	}
}
