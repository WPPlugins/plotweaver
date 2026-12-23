<?php
/**
 * Plugin settings: Settings > PlotWeaver.
 *
 * @package PlotWeaver
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores and renders the plugin settings.
 */
class PlotWeaver_Settings {

	const OPTION = 'plotweaver_settings';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PLOTWEAVER_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'api_key'       => '',
			'language'      => 'en',
			'voice'         => '',
			'post_types'    => array( 'post' ),
			'auto'          => 1,
			'position'      => 'before',
			'label'         => __( 'Listen to this article', 'plotweaver' ),
			'include_title' => 1,
			'credit'        => 0,
		);
	}

	/**
	 * One setting, or all of them.
	 *
	 * @param string|null $key Setting name.
	 * @return mixed
	 */
	public static function get( $key = null ) {
		$saved    = get_option( self::OPTION, array() );
		$settings = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		return null === $key ? $settings : ( isset( $settings[ $key ] ) ? $settings[ $key ] : null );
	}

	/**
	 * The API key: the PLOTWEAVER_API_KEY constant in wp-config.php wins over the saved one.
	 *
	 * @return string
	 */
	public static function api_key() {
		if ( defined( 'PLOTWEAVER_API_KEY' ) && PLOTWEAVER_API_KEY ) {
			return (string) PLOTWEAVER_API_KEY;
		}
		return (string) self::get( 'api_key' );
	}

	/**
	 * Add the settings page.
	 */
	public static function menu() {
		add_options_page(
			__( 'PlotWeaver', 'plotweaver' ),
			__( 'PlotWeaver', 'plotweaver' ),
			'manage_options',
			'plotweaver',
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * A Settings link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'options-general.php?page=plotweaver' ) ), esc_html__( 'Settings', 'plotweaver' ) )
		);
		return $links;
	}

	/**
	 * Register the option.
	 */
	public static function register() {
		register_setting(
			'plotweaver',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Clean submitted settings.
	 *
	 * @param mixed $input Submitted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$old   = self::get();
		$out   = self::defaults();

		// An empty key field keeps the saved key, so it never has to be shown again.
		$key            = isset( $input['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $input['api_key'] ) ) ) : '';
		$out['api_key'] = '' !== $key ? $key : $old['api_key'];
		if ( ! empty( $input['forget_key'] ) ) {
			$out['api_key'] = '';
		}

		$language        = isset( $input['language'] ) ? sanitize_key( $input['language'] ) : '';
		$out['language'] = '' !== $language ? $language : 'en';
		$out['voice']    = isset( $input['voice'] ) ? sanitize_text_field( wp_unslash( $input['voice'] ) ) : '';

		$types             = isset( $input['post_types'] ) && is_array( $input['post_types'] ) ? array_map( 'sanitize_key', $input['post_types'] ) : array();
		$out['post_types'] = array_values( array_intersect( $types, get_post_types( array( 'public' => true ) ) ) );

		$out['auto']          = empty( $input['auto'] ) ? 0 : 1;
		$out['include_title'] = empty( $input['include_title'] ) ? 0 : 1;
		$out['credit']        = empty( $input['credit'] ) ? 0 : 1;
		$out['position']      = isset( $input['position'] ) && in_array( $input['position'], array( 'before', 'after', 'manual' ), true ) ? $input['position'] : 'before';
		$out['label']         = isset( $input['label'] ) ? sanitize_text_field( wp_unslash( $input['label'] ) ) : $out['label'];

		if ( $out['api_key'] !== $old['api_key'] || $out['language'] !== $old['language'] ) {
			delete_transient( 'plotweaver_voices_' . $out['language'] );
		}
		return $out;
	}

	/**
	 * The settings page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s          = self::get();
		$name       = self::OPTION;
		$from_const = defined( 'PLOTWEAVER_API_KEY' ) && PLOTWEAVER_API_KEY;
		$has_key    = '' !== self::api_key();
		$languages  = PlotWeaver_API::languages();
		$voices     = $has_key ? PlotWeaver_API::voices( $s['language'] ) : array();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'PlotWeaver', 'plotweaver' ); ?></h1>
			<p><?php esc_html_e( 'Readers can listen to your posts, voiced by PlotWeaver. Audio is made once per post, saved in your media folder, and made again only for the parts of a post you change.', 'plotweaver' ); ?></p>
			<?php if ( is_wp_error( $voices ) ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $voices->get_error_message() ); ?></p></div>
				<?php $voices = array(); ?>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'plotweaver' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="plotweaver-key"><?php esc_html_e( 'API key', 'plotweaver' ); ?></label></th>
						<td>
							<?php if ( $from_const ) : ?>
								<p><?php esc_html_e( 'Set by PLOTWEAVER_API_KEY in wp-config.php.', 'plotweaver' ); ?></p>
							<?php else : ?>
								<input type="password" id="plotweaver-key" class="regular-text" name="<?php echo esc_attr( $name ); ?>[api_key]" value="" autocomplete="off" placeholder="<?php echo $has_key ? esc_attr__( 'Saved. Paste a new key to replace it.', 'plotweaver' ) : 'pw_prod_...'; ?>" />
								<?php if ( $has_key ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[forget_key]" value="1" /> <?php esc_html_e( 'Remove the saved key', 'plotweaver' ); ?></label>
								<?php endif; ?>
								<p class="description">
									<?php
									printf(
										/* translators: %s: link to the PlotWeaver app */
										esc_html__( 'Create a key in the %s under API Keys. You can also set it as PLOTWEAVER_API_KEY in wp-config.php.', 'plotweaver' ),
										'<a href="https://app.plotweaver.app" target="_blank" rel="noopener">' . esc_html__( 'PlotWeaver app', 'plotweaver' ) . '</a>'
									);
									?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="plotweaver-language"><?php esc_html_e( 'Language of your posts', 'plotweaver' ); ?></label></th>
						<td>
							<select id="plotweaver-language" name="<?php echo esc_attr( $name ); ?>[language]">
								<?php foreach ( $languages as $code => $label ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $s['language'], $code ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Posts are read in the language they are written in. A single post can use another language from its PlotWeaver box.', 'plotweaver' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="plotweaver-voice"><?php esc_html_e( 'Voice', 'plotweaver' ); ?></label></th>
						<td>
							<select id="plotweaver-voice" name="<?php echo esc_attr( $name ); ?>[voice]">
								<option value=""><?php esc_html_e( 'Default voice for the language', 'plotweaver' ); ?></option>
								<?php foreach ( $voices as $voice ) : ?>
									<option value="<?php echo esc_attr( $voice['id'] ); ?>" <?php selected( $s['voice'], $voice['id'] ); ?>><?php echo esc_html( $voice['label'] ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'After changing the language, save to see its voices. Your cloned voices are listed too.', 'plotweaver' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Post types', 'plotweaver' ); ?></th>
						<td>
							<?php foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) : ?>
								<?php
								if ( 'attachment' === $type->name ) {
									continue;
								}
								?>
								<label style="margin-right:1em"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) $s['post_types'], true ) ); ?> /> <?php echo esc_html( $type->labels->name ); ?></label>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Make audio', 'plotweaver' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[auto]" value="1" <?php checked( $s['auto'] ); ?> /> <?php esc_html_e( 'Automatically when a post is published or updated', 'plotweaver' ); ?></label>
							<p class="description"><?php esc_html_e( 'Otherwise use the Make audio button in each post. Audio is billed to your PlotWeaver account by the character.', 'plotweaver' ); ?></p>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[include_title]" value="1" <?php checked( $s['include_title'] ); ?> /> <?php esc_html_e( 'Read the title first', 'plotweaver' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="plotweaver-position"><?php esc_html_e( 'Player', 'plotweaver' ); ?></label></th>
						<td>
							<select id="plotweaver-position" name="<?php echo esc_attr( $name ); ?>[position]">
								<option value="before" <?php selected( $s['position'], 'before' ); ?>><?php esc_html_e( 'Above the post', 'plotweaver' ); ?></option>
								<option value="after" <?php selected( $s['position'], 'after' ); ?>><?php esc_html_e( 'Below the post', 'plotweaver' ); ?></option>
								<option value="manual" <?php selected( $s['position'], 'manual' ); ?>><?php esc_html_e( 'Only where I add the [plotweaver_player] shortcode', 'plotweaver' ); ?></option>
							</select>
							<p><label for="plotweaver-label"><?php esc_html_e( 'Label', 'plotweaver' ); ?></label> <input type="text" id="plotweaver-label" class="regular-text" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $s['label'] ); ?>" /></p>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[credit]" value="1" <?php checked( $s['credit'] ); ?> /> <?php esc_html_e( 'Show "Voiced by PlotWeaver" with a link under the player', 'plotweaver' ); ?></label>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
