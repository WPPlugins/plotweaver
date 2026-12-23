<?php
/**
 * The "Listen to this article" player.
 *
 * @package PlotWeaver
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the player in posts and through the [plotweaver_player] shortcode.
 */
class PlotWeaver_Player {

	/**
	 * Whether the player was already printed for a post on this page.
	 *
	 * @var array
	 */
	private static $printed = array();

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 20 );
		add_shortcode( 'plotweaver_player', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	/**
	 * Register the player's script and style; they load only on pages that show a player.
	 */
	public static function register_assets() {
		wp_register_style( 'plotweaver-player', PLOTWEAVER_URL . 'assets/player.css', array(), PLOTWEAVER_VERSION );
		wp_register_script( 'plotweaver-orb', PLOTWEAVER_URL . 'assets/orb.js', array(), PLOTWEAVER_VERSION, true );
		wp_register_script( 'plotweaver-player', PLOTWEAVER_URL . 'assets/player.js', array( 'plotweaver-orb' ), PLOTWEAVER_VERSION, true );
	}

	/**
	 * Add the player above or below a single post.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function filter_content( $content ) {
		$position = PlotWeaver_Settings::get( 'position' );
		if ( 'manual' === $position || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$player = self::render( get_the_ID() );
		if ( '' === $player ) {
			return $content;
		}
		return 'after' === $position ? $content . $player : $player . $content;
	}

	/**
	 * The [plotweaver_player] shortcode.
	 *
	 * @param array $atts Optional 'id' of another post.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'plotweaver_player' );
		$id   = $atts['id'] ? absint( $atts['id'] ) : get_the_ID();
		return $id ? self::render( $id ) : '';
	}

	/**
	 * The player for a post, or '' when it has no audio yet.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function render( $post_id ) {
		if ( isset( self::$printed[ $post_id ] ) ) {
			return '';
		}
		$post = get_post( $post_id );
		if ( ! $post || ! PlotWeaver_Audio::wanted( $post ) ) {
			return '';
		}
		$playlist = PlotWeaver_Audio::playlist( $post_id );
		if ( ! $playlist ) {
			return '';
		}
		self::$printed[ $post_id ] = true;
		if ( ! wp_script_is( 'plotweaver-player', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'plotweaver-player' );
		wp_enqueue_script( 'plotweaver-player' );

		$label     = PlotWeaver_Settings::get( 'label' );
		$languages = PlotWeaver_API::languages();
		$lang      = $playlist['language'] ? $playlist['language'] : PlotWeaver_Settings::get( 'language' );
		$cc        = self::country( $lang );
		$minutes   = max( 1, (int) round( $playlist['seconds'] / 60 ) );
		$meta      = array( isset( $languages[ $lang ] ) ? $languages[ $lang ] : strtoupper( $lang ) );
		$voice     = self::voice_name( $playlist['voice'], $lang );
		if ( '' !== $voice ) {
			/* translators: %s: voice name */
			$meta[] = sprintf( __( 'read by %s', 'plotweaver' ), $voice );
		}
		/* translators: %d: minutes */
		$meta[] = sprintf( _n( '%d min', '%d min', $minutes, 'plotweaver' ), $minutes );
		$assets = PLOTWEAVER_URL . 'assets/';
		$single = 1 === count( $playlist['parts'] );
		$data   = array(
			'parts'   => $playlist['parts'],
			'seconds' => $playlist['seconds'],
		);
		ob_start();
		?>
		<div class="plotweaver-player" data-plotweaver="<?php echo esc_attr( wp_json_encode( $data ) ); ?>" data-voice="<?php echo esc_attr( $playlist['voice'] ? $playlist['voice'] : 'storm:' . $lang ); ?>" data-assets="<?php echo esc_url( $assets ); ?>">
			<button type="button" class="plotweaver-toggle" aria-label="<?php esc_attr_e( 'Play', 'plotweaver' ); ?>" data-play="<?php esc_attr_e( 'Play', 'plotweaver' ); ?>" data-pause="<?php esc_attr_e( 'Pause', 'plotweaver' ); ?>">
				<span class="plotweaver-orb" aria-hidden="true"><img alt="" /><canvas></canvas><span class="plotweaver-orb-noise"></span></span>
				<span class="plotweaver-icon" aria-hidden="true">
					<svg class="plotweaver-play" viewBox="0 0 24 24" focusable="false"><path d="M20.4086 9.35258C22.5305 10.5065 22.5305 13.4935 20.4086 14.6474L7.59662 21.6145C5.53435 22.736 3 21.2763 3 18.9671L3 5.0329C3 2.72368 5.53435 1.26402 7.59661 2.38548L20.4086 9.35258Z"/></svg>
					<svg class="plotweaver-pause" viewBox="0 0 24 24" focusable="false"><path d="M2 6C2 4.11438 2 3.17157 2.58579 2.58579C3.17157 2 4.11438 2 6 2C7.88562 2 8.82843 2 9.41421 2.58579C10 3.17157 10 4.11438 10 6V18C10 19.8856 10 20.8284 9.41421 21.4142C8.82843 22 7.88562 22 6 22C4.11438 22 3.17157 22 2.58579 21.4142C2 20.8284 2 19.8856 2 18V6Z"/><path d="M14 6C14 4.11438 14 3.17157 14.5858 2.58579C15.1716 2 16.1144 2 18 2C19.8856 2 20.8284 2 21.4142 2.58579C22 3.17157 22 4.11438 22 6V18C22 19.8856 22 20.8284 21.4142 21.4142C20.8284 22 19.8856 22 18 22C16.1144 22 15.1716 22 14.5858 21.4142C14 20.8284 14 19.8856 14 18V6Z"/></svg>
				</span>
			</button>
			<div class="plotweaver-main">
				<div class="plotweaver-head">
					<span class="plotweaver-name"><?php echo esc_html( $label ); ?></span>
					<?php if ( $cc ) : ?>
						<img class="plotweaver-flag" src="<?php echo esc_url( $assets . 'flags/' . $cc . '.svg' ); ?>" alt="" width="22" height="16" />
					<?php endif; ?>
					<span class="plotweaver-wave" aria-hidden="true"><i style="height:40%"></i><i style="height:75%;animation-delay:.11s"></i><i style="height:100%;animation-delay:.22s"></i><i style="height:60%;animation-delay:.33s"></i><i style="height:85%;animation-delay:.44s"></i><i style="height:45%;animation-delay:.55s"></i></span>
				</div>
				<p class="plotweaver-meta"><?php echo esc_html( implode( ' · ', $meta ) ); ?></p>
				<div class="plotweaver-bar">
					<div class="plotweaver-seek" role="slider" tabindex="0" aria-label="<?php esc_attr_e( 'Seek', 'plotweaver' ); ?>" aria-valuemin="0" aria-valuemax="<?php echo esc_attr( (string) round( $playlist['seconds'] ) ); ?>" aria-valuenow="0">
						<span class="plotweaver-track"></span><span class="plotweaver-fill"></span><span class="plotweaver-knob"></span>
					</div>
					<span class="plotweaver-time">0:00 / <?php echo esc_html( sprintf( '%d:%02d', intdiv( (int) $playlist['seconds'], 60 ), (int) $playlist['seconds'] % 60 ) ); ?></span>
				</div>
			</div>
			<?php if ( $single ) : ?>
				<a class="plotweaver-download" href="<?php echo esc_url( $playlist['parts'][0]['src'] ); ?>" download="<?php echo esc_attr( sanitize_title( get_the_title( $post ) ) . '.wav' ); ?>" aria-label="<?php esc_attr_e( 'Download audio', 'plotweaver' ); ?>" title="<?php esc_attr_e( 'Download', 'plotweaver' ); ?>">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 15C3 17.8284 3 19.2426 3.87868 20.1213C4.75736 21 6.17157 21 9 21H15C17.8284 21 19.2426 21 20.1213 20.1213C21 19.2426 21 17.8284 21 15"/><path d="M12 3V16M8 11.625L12 16L16 11.625"/></svg>
				</a>
			<?php endif; ?>
		</div>
		<?php if ( PlotWeaver_Settings::get( 'credit' ) ) : ?>
			<p class="plotweaver-credit"><?php esc_html_e( 'Voiced by', 'plotweaver' ); ?> <a href="https://www.plotweaver.app" target="_blank" rel="noopener">PlotWeaver</a></p>
		<?php endif; ?>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The country whose flag goes with a language, as in the PlotWeaver app.
	 *
	 * @param string $lang Language code.
	 * @return string Two-letter country code, or ''.
	 */
	public static function country( $lang ) {
		$map = array(
			'ng' => 'en yo ha ig pcm efi fuv',
			'ug' => 'ach lg myx nyn xog',
			'gh' => 'ada ak bim bwu dga dag mzw ee fat gaa gjn xsm xon kus lef nzi sfw sil tw vag',
			'za' => 'af xh nd nso st ts tn ve zu',
			'et' => 'am om sid wal',
			'eg' => 'ar',
			'ml' => 'bm',
			'ci' => 'bci',
			'cm' => 'bas ewo',
			'zm' => 'bem loz toi',
			'mw' => 'ny',
			'bf' => 'dyu',
			'bj' => 'fon',
			'cv' => 'kea',
			'dz' => 'kab',
			'ke' => 'kln kam ki mer luo dav',
			'rw' => 'rw',
			'tg' => 'kpo bud',
			'cd' => 'ln',
			'mg' => 'mg',
			'ma' => 'zgh rif',
			'zw' => 'sn',
			'sn' => 'fuc srr wo',
			'gn' => 'fuf sus',
			'cf' => 'sg',
			'so' => 'so',
			'tz' => 'sw',
			'sz' => 'ss',
			'er' => 'tig ti',
			'tn' => 'aeb',
			'ao' => 'umb',
			'td' => 'zag',
		);
		foreach ( $map as $cc => $langs ) {
			if ( in_array( $lang, explode( ' ', $langs ), true ) ) {
				return file_exists( PLOTWEAVER_DIR . 'assets/flags/' . $cc . '.svg' ) ? $cc : '';
			}
		}
		return '';
	}

	/**
	 * A voice's display name, from the cached voice list.
	 *
	 * @param string $voice Voice id.
	 * @param string $lang  Language code.
	 * @return string
	 */
	private static function voice_name( $voice, $lang ) {
		if ( '' === $voice ) {
			return '';
		}
		$voices = get_transient( 'plotweaver_voices_' . sanitize_key( $lang ) );
		foreach ( is_array( $voices ) ? $voices : array() as $v ) {
			if ( $v['id'] === $voice ) {
				return preg_replace( '/\s*\(.*\)$/', '', $v['label'] );
			}
		}
		return 0 === strpos( $voice, 'cv_' ) ? '' : ucfirst( $voice );
	}
}
