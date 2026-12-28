<?php
/**
 * Merch photo backgrounds: takes the plain background out of a product photo, so every
 * merch card shows the same colour (the "Merch photo background" colour in Settings).
 *
 * Works on studio-style shots on one plain colour. The original photo is never changed:
 * a transparent copy is saved in uploads/laminate-cutouts.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Background remover for merch photos.
 */
class LAMTD_Cutout {

	const META = '_lamtd_cutout';
	const MAX  = 900;
	const VER  = 2; // Bump to remake every cut-out after an improvement.

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'save_post_' . LAMTD_Merch::TYPE, array( __CLASS__, 'on_save' ), 20 );
		add_action( 'added_post_meta', array( __CLASS__, 'on_thumb' ), 10, 4 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_thumb' ), 10, 4 );
	}

	/**
	 * When a merch item gets a new featured image.
	 *
	 * @param int    $meta_id Meta id.
	 * @param int    $post_id Post.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Attachment id.
	 */
	public static function on_thumb( $meta_id, $post_id, $key, $value ) {
		if ( '_thumbnail_id' === $key && LAMTD_Merch::TYPE === get_post_type( $post_id ) && (int) $value ) {
			self::url( (int) $value, true );
		}
	}

	/**
	 * Whether the server can do it.
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagepng' );
	}

	/**
	 * After a merch item is saved: make the cut-out for its photo.
	 *
	 * @param int $post_id Post.
	 */
	public static function on_save( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$thumb = (int) get_post_thumbnail_id( $post_id );
		if ( $thumb ) {
			self::url( $thumb, true );
		}
	}

	/**
	 * URL of the cut-out for an image, making it if needed. '' when it can't be made, or when
	 * the photo has no plain background (then the photo is shown as it is).
	 *
	 * @param int  $att  Attachment id.
	 * @param bool $make Make it now if missing.
	 * @return string
	 */
	public static function url( $att, $make = false ) {
		$file = get_attached_file( $att );
		if ( ! $file || ! file_exists( $file ) ) {
			return '';
		}
		$key  = md5( $file . filemtime( $file ) . self::VER );
		$have = get_post_meta( $att, self::META, true );
		if ( is_array( $have ) && isset( $have['key'] ) && $have['key'] === $key ) {
			// The file name is what counts: a site that moved to a new address keeps its pictures.
			return $have['url'] ? trailingslashit( wp_get_upload_dir()['baseurl'] ) . 'laminate-cutouts/' . basename( $have['url'] ) : '';
		}
		if ( ! $make ) {
			return '';
		}
		$url = self::make( $file, $att . '-' . substr( $key, 0, 8 ) );
		update_post_meta(
			$att,
			self::META,
			array(
				'key' => $key,
				'url' => $url,
			)
		);
		return $url;
	}

	/**
	 * Load an image file with GD.
	 *
	 * @param string $file Path.
	 * @return resource|\GdImage|false
	 */
	private static function load( $file ) {
		$type = wp_check_filetype( $file );
		switch ( $type['ext'] ) {
			case 'jpg':
			case 'jpeg':
			case 'jpe':
				return function_exists( 'imagecreatefromjpeg' ) ? imagecreatefromjpeg( $file ) : false;
			case 'png':
				return function_exists( 'imagecreatefrompng' ) ? imagecreatefrompng( $file ) : false;
			case 'webp':
				return function_exists( 'imagecreatefromwebp' ) ? imagecreatefromwebp( $file ) : false;
		}
		return false;
	}

	/**
	 * Remove the background colour connected to the photo's edges, with soft edges.
	 *
	 * @param string $file Source path.
	 * @param string $name Output name.
	 * @return string URL, or ''.
	 */
	public static function make( $file, $name ) {
		if ( ! self::available() ) {
			return '';
		}
		$src = self::load( $file );
		if ( ! $src ) {
			return '';
		}
		$w0    = imagesx( $src );
		$h0    = imagesy( $src );
		$scale = min( 1, self::MAX / max( $w0, $h0 ) );
		$w     = max( 1, (int) round( $w0 * $scale ) );
		$h     = max( 1, (int) round( $h0 * $scale ) );
		$im    = imagecreatetruecolor( $w, $h );
		imagecopyresampled( $im, $src, 0, 0, 0, 0, $w, $h, $w0, $h0 );
		imagedestroy( $src );

		// The background is the colour of the corners. If they disagree, it isn't a plain background.
		$corners = array( array( 1, 1 ), array( $w - 2, 1 ), array( 1, $h - 2 ), array( $w - 2, $h - 2 ) );
		$rgb     = array();
		foreach ( $corners as $c ) {
			$v     = imagecolorat( $im, $c[0], $c[1] );
			$rgb[] = array( ( $v >> 16 ) & 255, ( $v >> 8 ) & 255, $v & 255 );
		}
		foreach ( $rgb as $c ) {
			if ( abs( $c[0] - $rgb[0][0] ) + abs( $c[1] - $rgb[0][1] ) + abs( $c[2] - $rgb[0][2] ) > 30 ) {
				imagedestroy( $im );
				return '';
			}
		}
		list( $br, $bg, $bb ) = $rgb[0];
		$hard                 = 60;

		// Flood fill from every edge pixel through background-coloured pixels.
		$alpha = array_fill( 0, $w * $h, -1 );
		$stack = array();
		for ( $x = 0; $x < $w; $x++ ) {
			$stack[] = $x;
			$stack[] = ( $h - 1 ) * $w + $x;
		}
		for ( $y = 0; $y < $h; $y++ ) {
			$stack[] = $y * $w;
			$stack[] = $y * $w + $w - 1;
		}
		$cleared = 0;
		while ( $stack ) {
			$i = array_pop( $stack );
			if ( -1 !== $alpha[ $i ] ) {
				continue;
			}
			$x = $i % $w;
			$y = intdiv( $i, $w );
			$v = imagecolorat( $im, $x, $y );
			$d = sqrt( pow( ( ( $v >> 16 ) & 255 ) - $br, 2 ) + pow( ( ( $v >> 8 ) & 255 ) - $bg, 2 ) + pow( ( $v & 255 ) - $bb, 2 ) );
			if ( $d > $hard ) {
				$alpha[ $i ] = -2; // Part of the product: stop here.
				continue;
			}
			$alpha[ $i ] = 0; // Background.
			++$cleared;
			if ( $x > 0 ) {
				$stack[] = $i - 1;
			}
			if ( $x < $w - 1 ) {
				$stack[] = $i + 1;
			}
			if ( $y > 0 ) {
				$stack[] = $i - $w;
			}
			if ( $y < $h - 1 ) {
				$stack[] = $i + $w;
			}
		}
		// Nothing much to take away: show the photo as it is.
		if ( $cleared < $w * $h * 0.05 ) {
			imagedestroy( $im );
			return '';
		}

		$lbg = 0.299 * $br + 0.587 * $bg + 0.114 * $bb;
		$col = array(); // Colours changed by the edge clean-up, by pixel.
		$fa  = array(); // Alpha changed by the edge clean-up, by pixel.

		// Clean the product's outline: the outer pixels are a blend of product and background
		// (the light "glow"), so give them the product's own colour from just inside, and soften
		// the outermost ring.
		$is_prod = function ( $i ) use ( &$alpha, &$fa ) {
			return $alpha[ $i ] < 0 && ! isset( $fa[ $i ] );
		};
		for ( $pass = 0; $pass < 2; $pass++ ) {
			$edge = array();
			for ( $y = 1; $y < $h - 1; $y++ ) {
				for ( $x = 1; $x < $w - 1; $x++ ) {
					$i = $y * $w + $x;
					if ( $alpha[ $i ] >= 0 || isset( $fa[ $i ] ) || isset( $col[ $i ] ) ) {
						continue;
					}
					if ( ! $is_prod( $i - 1 ) || ! $is_prod( $i + 1 ) || ! $is_prod( $i - $w ) || ! $is_prod( $i + $w ) || isset( $col[ $i - 1 ] ) || isset( $col[ $i + 1 ] ) || isset( $col[ $i - $w ] ) || isset( $col[ $i + $w ] ) ) {
						$edge[] = $i;
					}
				}
			}
			$set = array_flip( $edge );
			foreach ( $edge as $i ) {
				$x = $i % $w;
				$y = intdiv( $i, $w );
				$n = 0;
				$r = 0;
				$g = 0;
				$b = 0;
				for ( $dy = -2; $dy <= 2; $dy++ ) {
					for ( $dx = -2; $dx <= 2; $dx++ ) {
						$xx = $x + $dx;
						$yy = $y + $dy;
						if ( $xx < 0 || $yy < 0 || $xx >= $w || $yy >= $h ) {
							continue;
						}
						$k = $yy * $w + $xx;
						if ( $alpha[ $k ] < 0 && ! isset( $set[ $k ] ) && ! isset( $col[ $k ] ) && ! isset( $fa[ $k ] ) ) {
							$v  = imagecolorat( $im, $xx, $yy );
							$r += ( $v >> 16 ) & 255;
							$g += ( $v >> 8 ) & 255;
							$b += $v & 255;
							++$n;
						}
					}
				}
				if ( $n ) {
					$col[ $i ] = array( (int) ( $r / $n ), (int) ( $g / $n ), (int) ( $b / $n ) );
				}
			}
			if ( 0 === $pass ) {
				foreach ( $edge as $i ) {
					$fa[ $i ] = 0.55;
				}
			}
		}

		$out = imagecreatetruecolor( $w, $h );
		imagealphablending( $out, false );
		imagesavealpha( $out, true );
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$i = $y * $w + $x;
				$v = imagecolorat( $im, $x, $y );
				$r = ( $v >> 16 ) & 255;
				$g = ( $v >> 8 ) & 255;
				$b = $v & 255;
				if ( $alpha[ $i ] >= 0 ) {
					// Background: lighter than the backdrop goes completely; darker is kept as a soft shadow.
					$dark = $lbg - ( 0.299 * $r + 0.587 * $g + 0.114 * $b );
					$a    = $dark <= 6 ? 0 : min( 0.45, ( $dark - 6 ) / max( 1, $lbg ) * 1.6 );
					$r    = 0;
					$g    = 0;
					$b    = 0;
				} else {
					$a = isset( $fa[ $i ] ) ? $fa[ $i ] : 1;
					if ( isset( $col[ $i ] ) ) {
						list( $r, $g, $b ) = $col[ $i ];
					}
				}
				imagesetpixel( $out, $x, $y, imagecolorallocatealpha( $out, $r, $g, $b, (int) round( 127 - $a * 127 ) ) );
			}
		}
		imagedestroy( $im );

		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'laminate-cutouts';
		if ( ! wp_mkdir_p( $dir ) ) {
			imagedestroy( $out );
			return '';
		}
		$name = sanitize_file_name( $name ) . '.png';
		$ok   = imagepng( $out, $dir . '/' . $name, 9 );
		imagedestroy( $out );
		return $ok ? trailingslashit( $up['baseurl'] ) . 'laminate-cutouts/' . $name : '';
	}
}
