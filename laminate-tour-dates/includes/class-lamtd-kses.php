<?php
/**
 * Output sanitizing for HTML that comes from filters (add-ons) or is echoed in one piece.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wraps wp_kses() with the tags and attributes Laminate's markup uses: the post allowlist plus
 * form controls, inline SVG icons, data-* and ARIA attributes. Scripts, event handlers,
 * iframes and style tags are never allowed.
 */
class LAMTD_Kses {

	/**
	 * Cached allowlist.
	 *
	 * @var array|null
	 */
	private static $allowed = null;

	/**
	 * Sanitize HTML for output.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function clean( $html ) {
		return wp_kses( (string) $html, self::allowed() );
	}

	/**
	 * Echo sanitized HTML.
	 *
	 * @param string $html HTML.
	 */
	public static function out( $html ) {
		echo wp_kses( (string) $html, self::allowed() );
	}

	/**
	 * The allowlist.
	 *
	 * @return array
	 */
	public static function allowed() {
		if ( null !== self::$allowed ) {
			return self::$allowed;
		}
		$global = array(
			'class'                => true,
			'id'                   => true,
			'style'                => true,
			'title'                => true,
			'hidden'               => true,
			'role'                 => true,
			'tabindex'             => true,
			'lang'                 => true,
			'dir'                  => true,
			'data-*'               => true,
			'aria-label'           => true,
			'aria-labelledby'      => true,
			'aria-describedby'     => true,
			'aria-hidden'          => true,
			'aria-expanded'        => true,
			'aria-pressed'         => true,
			'aria-controls'        => true,
			'aria-current'         => true,
			'aria-live'            => true,
			'aria-modal'           => true,
			'aria-selected'        => true,
			'aria-checked'         => true,
			'aria-haspopup'        => true,
			'aria-disabled'        => true,
			'aria-busy'            => true,
			'aria-atomic'          => true,
			'aria-valuenow'        => true,
			'aria-valuemin'        => true,
			'aria-valuemax'        => true,
			'aria-orientation'     => true,
			'aria-roledescription' => true,
		);
		$extra  = array(
			'a'              => array( 'href', 'target', 'rel', 'download', 'hreflang' ),
			'img'            => array( 'src', 'srcset', 'sizes', 'alt', 'width', 'height', 'loading', 'decoding' ),
			'form'           => array( 'action', 'method', 'enctype', 'novalidate', 'autocomplete', 'accept-charset' ),
			'input'          => array( 'type', 'name', 'value', 'placeholder', 'checked', 'disabled', 'readonly', 'required', 'min', 'max', 'step', 'maxlength', 'minlength', 'pattern', 'autocomplete', 'inputmode', 'accept', 'multiple', 'form', 'list', 'size', 'spellcheck', 'autocorrect', 'autocapitalize', 'enterkeyhint' ),
			'button'         => array( 'type', 'name', 'value', 'disabled', 'form' ),
			'select'         => array( 'name', 'disabled', 'required', 'multiple', 'form', 'size', 'autocomplete' ),
			'option'         => array( 'value', 'selected', 'disabled', 'label' ),
			'optgroup'       => array( 'label', 'disabled' ),
			'textarea'       => array( 'name', 'rows', 'cols', 'placeholder', 'disabled', 'readonly', 'required', 'maxlength', 'form', 'spellcheck', 'autocomplete' ),
			'label'          => array( 'for' ),
			'fieldset'       => array( 'disabled', 'form', 'name' ),
			'legend'         => array(),
			'output'         => array( 'for', 'name', 'form' ),
			'progress'       => array( 'value', 'max' ),
			'meter'          => array( 'value', 'min', 'max', 'low', 'high', 'optimum' ),
			'details'        => array( 'open' ),
			'summary'        => array(),
			'dialog'         => array( 'open' ),
			'time'           => array( 'datetime' ),
			'video'          => array( 'src', 'poster', 'controls', 'autoplay', 'muted', 'loop', 'playsinline', 'preload', 'width', 'height' ),
			'audio'          => array( 'src', 'controls', 'autoplay', 'muted', 'loop', 'preload' ),
			'source'         => array( 'src', 'srcset', 'type', 'media', 'sizes' ),
			'track'          => array( 'src', 'kind', 'srclang', 'label', 'default' ),
			'canvas'         => array( 'width', 'height' ),
			'noscript'       => array(),
			'svg'            => array( 'xmlns', 'viewbox', 'width', 'height', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'focusable', 'preserveaspectratio' ),
			'g'              => array( 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'transform', 'opacity' ),
			'path'           => array( 'd', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'fill-rule', 'clip-rule', 'transform', 'opacity' ),
			'circle'         => array( 'cx', 'cy', 'r', 'fill', 'stroke', 'stroke-width', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-linecap', 'opacity', 'transform' ),
			'ellipse'        => array( 'cx', 'cy', 'rx', 'ry', 'fill', 'stroke', 'stroke-width', 'opacity' ),
			'rect'           => array( 'x', 'y', 'width', 'height', 'rx', 'ry', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'opacity', 'transform' ),
			'line'           => array( 'x1', 'y1', 'x2', 'y2', 'stroke', 'stroke-width', 'stroke-linecap' ),
			'polyline'       => array( 'points', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin' ),
			'polygon'        => array( 'points', 'fill', 'stroke', 'stroke-width' ),
			'defs'           => array(),
			'lineargradient' => array( 'x1', 'y1', 'x2', 'y2', 'gradientunits', 'gradienttransform' ),
			'radialgradient' => array( 'cx', 'cy', 'r', 'fx', 'fy', 'gradientunits' ),
			'stop'           => array( 'offset', 'stop-color', 'stop-opacity' ),
		);
		$out    = wp_kses_allowed_html( 'post' );
		foreach ( $extra as $tag => $attrs ) {
			$out[ $tag ] = isset( $out[ $tag ] ) ? $out[ $tag ] : array();
			foreach ( $attrs as $a ) {
				$out[ $tag ][ $a ] = true;
			}
		}
		foreach ( $out as $tag => $attrs ) {
			$out[ $tag ] = array_merge( is_array( $attrs ) ? $attrs : array(), $global );
		}
		unset( $out['script'], $out['style'], $out['iframe'] );
		self::$allowed = $out;
		return $out;
	}
}
