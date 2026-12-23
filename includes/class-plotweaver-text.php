<?php
/**
 * Turning a post into text to read, in parts the API accepts.
 *
 * @package PlotWeaver
 */

defined( 'ABSPATH' ) || exit;

/**
 * Text extraction and splitting.
 */
class PlotWeaver_Text {

	/**
	 * Longest part sent in one request. The API takes 5,000 characters; shorter parts start playing sooner.
	 */
	const MAX_PART = 2500;

	/**
	 * The words of a post, as they should be read.
	 *
	 * @param WP_Post $post          The post.
	 * @param bool    $include_title Read the title first.
	 * @return string
	 */
	public static function from_post( $post, $include_title = true ) {
		$content = (string) $post->post_content;
		$content = str_replace( '[plotweaver_player]', '', $content );
		if ( function_exists( 'excerpt_remove_blocks' ) && has_blocks( $content ) ) {
			$content = do_blocks( $content );
		}
		$content = strip_shortcodes( $content );
		$text    = self::html_to_text( $content );
		if ( $include_title ) {
			$title = trim( self::html_to_text( get_the_title( $post ) ) );
			if ( '' !== $title ) {
				$text = $title . ".\n\n" . $text;
			}
		}
		/**
		 * Filter the text PlotWeaver reads for a post.
		 *
		 * @param string  $text The text.
		 * @param WP_Post $post The post.
		 */
		return trim( (string) apply_filters( 'plotweaver_post_text', $text, $post ) );
	}

	/**
	 * HTML to plain text, keeping paragraph breaks.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function html_to_text( $html ) {
		// Captions, code and embeds are not part of what a listener needs to hear.
		$html = preg_replace( '#<(script|style|figcaption|pre|code|iframe|noscript)\b[^>]*>.*?</\1>#is', ' ', (string) $html );
		$html = preg_replace( '#<br\s*/?>#i', "\n", $html );
		$html = preg_replace( '#</(p|div|h[1-6]|li|blockquote|tr|section|article|figure)>#i', "\n\n", $html );
		$text = wp_strip_all_tags( $html );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( "/[ \t\x{00A0}]+/u", ' ', $text );
		$text = preg_replace( "/ *\n */", "\n", $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );
		return trim( $text );
	}

	/**
	 * Split text into parts of at most MAX_PART characters, at paragraph and sentence ends.
	 *
	 * @param string $text Text.
	 * @param int    $max  Longest part.
	 * @return string[]
	 */
	public static function split( $text, $max = self::MAX_PART ) {
		$parts   = array();
		$current = '';
		foreach ( preg_split( "/\n{2,}/", trim( $text ) ) as $para ) {
			$para = trim( $para );
			if ( '' === $para ) {
				continue;
			}
			$pieces = mb_strlen( $para ) > $max ? self::sentences( $para, $max ) : array( $para );
			foreach ( $pieces as $piece ) {
				$joined = '' === $current ? $piece : $current . "\n\n" . $piece;
				if ( mb_strlen( $joined ) <= $max ) {
					$current = $joined;
				} else {
					$parts[] = $current;
					$current = $piece;
				}
			}
		}
		if ( '' !== $current ) {
			$parts[] = $current;
		}
		return $parts;
	}

	/**
	 * A long paragraph cut at sentence ends (and, for a very long sentence, at spaces).
	 *
	 * @param string $para Paragraph.
	 * @param int    $max  Longest piece.
	 * @return string[]
	 */
	private static function sentences( $para, $max ) {
		$sentences = preg_split( '/(?<=[.!?…])\s+/u', $para );
		$out       = array();
		$current   = '';
		foreach ( $sentences as $s ) {
			while ( mb_strlen( $s ) > $max ) {
				$cut = mb_strrpos( mb_substr( $s, 0, $max ), ' ' );
				$cut = $cut ? $cut : $max;
				if ( '' !== $current ) {
					$out[]   = $current;
					$current = '';
				}
				$out[] = trim( mb_substr( $s, 0, $cut ) );
				$s     = trim( mb_substr( $s, $cut ) );
			}
			$joined = '' === $current ? $s : $current . ' ' . $s;
			if ( mb_strlen( $joined ) <= $max ) {
				$current = $joined;
			} else {
				$out[]   = $current;
				$current = $s;
			}
		}
		if ( '' !== $current ) {
			$out[] = $current;
		}
		return $out;
	}
}
