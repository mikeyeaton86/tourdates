<?php
/**
 * Running order: support acts and stage times on show pages.
 *
 * Artists list who is on and when, then choose when fans can see the list, and separately
 * when fans can see the times.
 *
 * @package LaminateTourDates
 */

defined( 'ABSPATH' ) || exit;

/**
 * Running order fields, timing rules and output.
 */
class LAMTD_Running {

	/**
	 * When something can appear: key => label.
	 *
	 * @return array
	 */
	public static function when() {
		return array(
			'now'   => __( 'As soon as I add it', 'laminate-tour-dates' ),
			'week'  => __( 'From a week before the show', 'laminate-tour-dates' ),
			'eve'   => __( 'From the day before the show', 'laminate-tour-dates' ),
			'day'   => __( 'From the day of the show', 'laminate-tour-dates' ),
			'after' => __( 'Only after the show', 'laminate-tour-dates' ),
			'off'   => __( 'Never', 'laminate-tour-dates' ),
		);
	}

	/**
	 * What happens on past show pages: key => label.
	 *
	 * @return array
	 */
	public static function past() {
		return array(
			'keep' => __( 'Keep it on the page', 'laminate-tour-dates' ),
			'hide' => __( 'Take it off the page', 'laminate-tour-dates' ),
		);
	}

	/**
	 * Clean the rows from the show screen. Rows without a name are dropped. When every row
	 * has a time they are put in time order, with anything before 6am counted as late that night.
	 *
	 * @param mixed $rows Raw rows.
	 * @return array List of [ time, name, kind (act|info), note, url ].
	 */
	public static function sanitize( $rows ) {
		$out   = array();
		$timed = true;
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			$name = is_array( $r ) && isset( $r['name'] ) && is_scalar( $r['name'] ) ? sanitize_text_field( (string) $r['name'] ) : '';
			if ( '' === $name ) {
				continue;
			}
			$get   = static function ( $k ) use ( $r ) {
				return isset( $r[ $k ] ) && is_scalar( $r[ $k ] ) ? (string) $r[ $k ] : '';
			};
			$time  = LAMTD_Post_Types::sanitize( $get( 'time' ), 'time' );
			$timed = $timed && '' !== $time;
			$out[] = array(
				'time' => $time,
				'name' => $name,
				'kind' => 'info' === $get( 'kind' ) ? 'info' : 'act',
				'note' => sanitize_text_field( $get( 'note' ) ),
				'url'  => esc_url_raw( trim( $get( 'url' ) ) ),
			);
		}
		if ( $timed ) {
			$keys = array();
			foreach ( $out as $i => $r ) {
				$keys[] = sprintf( '%d%s%04d', self::late( $r['time'] ) ? 1 : 0, $r['time'], $i );
			}
			array_multisort( $keys, SORT_STRING, $out );
		}
		return $out;
	}

	/**
	 * Is this time after midnight, at the end of the night?
	 *
	 * @param string $time H:i.
	 * @return bool
	 */
	private static function late( $time ) {
		return '' !== $time && $time < '06:00';
	}

	/**
	 * A show's rows.
	 *
	 * @param array $s Show.
	 * @return array
	 */
	public static function rows( $s ) {
		return is_array( $s['running'] ) ? $s['running'] : array();
	}

	/**
	 * Timestamp of a row on a given day.
	 *
	 * @param string $day  Y-m-d.
	 * @param string $time H:i.
	 * @return int
	 */
	public static function ts( $day, $time ) {
		if ( self::late( $time ) ) {
			$day = self::shift( $day, 1 );
		}
		return LAMTD_Show::ts( $day, $time );
	}

	/**
	 * Move a date by some days.
	 *
	 * @param string $date Y-m-d.
	 * @param int    $days Days.
	 * @return string
	 */
	private static function shift( $date, $days ) {
		$d = date_create_immutable( $date . ' 12:00', new DateTimeZone( 'UTC' ) );
		return $d ? $d->modify( ( $days < 0 ? '' : '+' ) . (int) $days . ' days' )->format( 'Y-m-d' ) : $date;
	}

	/**
	 * What fans can see right now.
	 *
	 * @param array $s Show.
	 * @return array show, times (bool), when, times_when (the choices in force), over (bool).
	 */
	public static function state( $s ) {
		$set   = LAMTD_Settings::get();
		$when  = $s['run_show'] ? $s['run_show'] : $set['running_show'];
		$times = $s['run_times'] ? $s['run_times'] : $set['running_times'];
		$past  = $s['run_past'] ? $s['run_past'] : $set['running_past'];
		$days  = 'festival' === $s['type'] && $s['play_days'] ? $s['play_days'] : array( $s['date'], $s['end_date'] ? $s['end_date'] : $s['date'] );
		$first = $days[0];
		$last  = $days[ count( $days ) - 1 ];
		$now   = current_datetime();
		$today = $now->format( 'Y-m-d' );
		// The night carries on past midnight: the show isn't over until 4am.
		$night = $now->modify( '-4 hours' )->format( 'Y-m-d' );
		/**
		 * Work out the running order as if it were another day (used for previews).
		 *
		 * @param string $date Y-m-d, or '' for today.
		 * @param array  $s    Show.
		 */
		$as = (string) apply_filters( 'lamtd_running_today', '', $s );
		if ( $as ) {
			$today = $as;
			$night = $as;
		}
		$over = $last && $night > $last;
		$due  = static function ( $w ) use ( $first, $today, $over ) {
			switch ( $w ) {
				case 'now':
					return true;
				case 'week':
					return $first && $today >= self::shift( $first, -7 );
				case 'eve':
					return $first && $today >= self::shift( $first, -1 );
				case 'day':
					return $first && $today >= $first;
				case 'after':
					return $over;
			}
			return false;
		};
		$show = self::rows( $s ) && 'cancelled' !== $s['status'] && $due( $when ) && ( ! $over || 'after' === $when || 'hide' !== $past );
		return array(
			'show'       => (bool) $show,
			'times'      => $show && $due( $times ),
			'when'       => $when,
			'times_when' => $times,
			'over'       => (bool) $over,
		);
	}

	/**
	 * The acts fans can see now, for event data.
	 *
	 * @param array $s Show.
	 * @return array Rows.
	 */
	public static function acts( $s ) {
		$st = self::state( $s );
		return $st['show'] ? array_values(
			array_filter(
				self::rows( $s ),
				static function ( $r ) {
					return 'act' === $r['kind'];
				}
			)
		) : array();
	}

	/**
	 * The section on a show page.
	 *
	 * @param array $s Show.
	 * @return string
	 */
	public static function html( $s ) {
		$st   = self::state( $s );
		$html = '';
		if ( $st['show'] ) {
			$day   = 'festival' === $s['type'] && $s['play_date'] ? $s['play_date'] : $s['date'];
			$rows  = self::rows( $s );
			$has   = (bool) array_filter( wp_list_pluck( $rows, 'time' ) );
			$timed = $st['times'] && $has;
			$items = '';
			foreach ( $rows as $r ) {
				// Doors and curfew mean nothing without their times.
				if ( 'info' === $r['kind'] && ! $timed ) {
					continue;
				}
				$name   = $r['url'] ? '<a href="' . esc_url( $r['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $r['name'] ) . '</a>' : esc_html( $r['name'] );
				$items .= '<li class="is-' . esc_attr( $r['kind'] ) . '">';
				if ( $timed ) {
					$items .= '<span class="lamtd-run__time">' . ( $r['time'] ? '<time datetime="' . esc_attr( $r['time'] ) . '">' . esc_html( wp_date( get_option( 'time_format' ), self::ts( $day, $r['time'] ) ) ) . '</time>' : esc_html__( 'TBA', 'laminate-tour-dates' ) ) . '</span>';
				}
				$items .= '<span class="lamtd-run__who"><span class="lamtd-run__name">' . $name . '</span>' . ( '' !== $r['note'] ? ' <em class="lamtd-run__note">' . esc_html( $r['note'] ) . '</em>' : '' ) . '</span></li>';
			}
			if ( $items ) {
				$title = trim( (string) LAMTD_Settings::value( 'running_title' ) );
				if ( '' === $title ) {
					$title = $timed ? __( 'Running order', 'laminate-tour-dates' ) : __( 'Line-up', 'laminate-tour-dates' );
				}
				$soon = array(
					'week' => __( 'Stage times will be here a week before the show.', 'laminate-tour-dates' ),
					'eve'  => __( 'Stage times will be here the day before the show.', 'laminate-tour-dates' ),
					'day'  => __( 'Stage times will be here on the day of the show.', 'laminate-tour-dates' ),
				);
				$html = '<section class="lamtd-run' . ( $timed ? ' is-timed' : '' ) . '"><div class="lamtd-gallery__head"><h2>' . esc_html( $title ) . '</h2></div><ol class="lamtd-run__list">' . $items . '</ol>';
				if ( $has && ! $st['times'] && isset( $soon[ $st['times_when'] ] ) ) {
					$html .= '<p class="lamtd-run__soon">' . esc_html( $soon[ $st['times_when'] ] ) . '</p>';
				}
				$html .= '</section>';
			}
		}
		/**
		 * Filters the running order section of a show page.
		 *
		 * @param string $html HTML, or '' when fans can't see it now.
		 * @param array  $s    Show.
		 */
		return (string) apply_filters( 'lamtd_running_html', $html, $s );
	}

	/**
	 * One row of the editor.
	 *
	 * @param string $i Row index.
	 * @param array  $r Row.
	 */
	private static function row_fields( $i, $r ) {
		$n = 'lamtd[running][' . $i . ']';
		?>
		<li class="lamtd-runrow">
			<span class="lamtd-sections__grip" aria-hidden="true"></span>
			<input type="time" name="<?php echo esc_attr( $n ); ?>[time]" value="<?php echo esc_attr( $r['time'] ); ?>" aria-label="<?php esc_attr_e( 'Time', 'laminate-tour-dates' ); ?>">
			<input type="text" class="lamtd-runrow__name" name="<?php echo esc_attr( $n ); ?>[name]" value="<?php echo esc_attr( $r['name'] ); ?>" placeholder="<?php esc_attr_e( 'Act, or Doors, Curfew…', 'laminate-tour-dates' ); ?>" aria-label="<?php esc_attr_e( 'Who or what', 'laminate-tour-dates' ); ?>">
			<select name="<?php echo esc_attr( $n ); ?>[kind]" aria-label="<?php esc_attr_e( 'Kind', 'laminate-tour-dates' ); ?>">
				<option value="act" <?php selected( $r['kind'], 'act' ); ?>><?php esc_html_e( 'Act', 'laminate-tour-dates' ); ?></option>
				<option value="info" <?php selected( $r['kind'], 'info' ); ?>><?php esc_html_e( 'Doors, curfew…', 'laminate-tour-dates' ); ?></option>
			</select>
			<input type="text" class="lamtd-runrow__note" name="<?php echo esc_attr( $n ); ?>[note]" value="<?php echo esc_attr( $r['note'] ); ?>" list="lamtd-run-notes" placeholder="<?php esc_attr_e( 'Label', 'laminate-tour-dates' ); ?>" aria-label="<?php esc_attr_e( 'Label', 'laminate-tour-dates' ); ?>">
			<input type="url" class="lamtd-runrow__url" name="<?php echo esc_attr( $n ); ?>[url]" value="<?php echo esc_attr( $r['url'] ); ?>" placeholder="https://" aria-label="<?php esc_attr_e( 'Link to the act', 'laminate-tour-dates' ); ?>">
			<button type="button" class="button-link lamtd-runrow__x" data-lamtd-run-x aria-label="<?php esc_attr_e( 'Remove this line', 'laminate-tour-dates' ); ?>">&times;</button>
		</li>
		<?php
	}

	/**
	 * Running order box on the show screen.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function box( $post ) {
		$s     = LAMTD_Show::get( $post );
		$set   = LAMTD_Settings::get();
		$blank = array(
			'time' => '',
			'name' => '',
			'kind' => 'act',
			'note' => '',
			'url'  => '',
		);
		$rows  = self::rows( $s );
		$picks = array(
			'run_show'  => array( __( 'Show the running order', 'laminate-tour-dates' ), self::when(), $set['running_show'] ),
			'run_times' => array( __( 'Show the times', 'laminate-tour-dates' ), self::when(), $set['running_times'] ),
			'run_past'  => array( __( 'After the show', 'laminate-tour-dates' ), self::past(), $set['running_past'] ),
		);
		?>
		<p class="lamtd-hint"><?php esc_html_e( 'Support acts, stage times, doors and curfew, for this show\'s page. Leave a time empty if you don\'t know it yet. Lines with times are put in order when you save.', 'laminate-tour-dates' ); ?></p>
		<ul class="lamtd-runrows" data-lamtd-run>
			<?php
			foreach ( array_values( $rows ? $rows : array( $blank ) ) as $i => $r ) {
				self::row_fields( (string) $i, wp_parse_args( $r, $blank ) );
			}
			?>
		</ul>
		<template data-lamtd-run-tpl><?php self::row_fields( '__i__', $blank ); ?></template>
		<datalist id="lamtd-run-notes">
			<?php foreach ( array( __( 'Support', 'laminate-tour-dates' ), __( 'Special guest', 'laminate-tour-dates' ), __( 'Headliner', 'laminate-tour-dates' ), __( 'DJ set', 'laminate-tour-dates' ) ) as $n ) : ?>
				<option value="<?php echo esc_attr( $n ); ?>"></option>
			<?php endforeach; ?>
		</datalist>
		<p>
			<button type="button" class="button" data-lamtd-run-add><?php esc_html_e( 'Add a line', 'laminate-tour-dates' ); ?></button>
			<button type="button" class="button" data-lamtd-run-fill data-artist="<?php echo esc_attr( $set['artist'] ); ?>" data-doors="<?php esc_attr_e( 'Doors', 'laminate-tour-dates' ); ?>" data-support="<?php esc_attr_e( 'Support', 'laminate-tour-dates' ); ?>" data-curfew="<?php esc_attr_e( 'Curfew', 'laminate-tour-dates' ); ?>"><?php esc_html_e( 'Start with a typical night', 'laminate-tour-dates' ); ?></button>
		</p>
		<div class="lamtd-grid">
			<?php foreach ( $picks as $key => $p ) : ?>
				<label><span><?php echo esc_html( $p[0] ); ?></span>
					<select name="lamtd[<?php echo esc_attr( $key ); ?>]">
						<option value="">
							<?php
							/* translators: %s: the choice made in Settings */
							echo esc_html( sprintf( __( 'My usual setting (%s)', 'laminate-tour-dates' ), $p[1][ $p[2] ] ) );
							?>
						</option>
						<?php foreach ( $p[1] as $val => $label ) : ?>
							<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $s[ $key ], $val ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select></label>
			<?php endforeach; ?>
		</div>
		<?php
		if ( $rows ) {
			$st = self::state( $s );
			if ( ! in_array( 'running', LAMTD_Settings::section_order( (bool) $s['past'] ), true ) ) {
				$msg = __( 'Running orders are switched off for every show in Look > Layout.', 'laminate-tour-dates' );
			} elseif ( ! $st['show'] ) {
				$msg = __( 'Right now fans can\'t see this running order.', 'laminate-tour-dates' );
			} elseif ( ! $st['times'] ) {
				$msg = __( 'Right now fans can see who is playing, without the times.', 'laminate-tour-dates' );
			} else {
				$msg = __( 'Right now fans can see the running order and the times.', 'laminate-tour-dates' );
			}
			echo '<p class="description">' . esc_html( $msg ) . '</p>';
		}
	}

	/**
	 * Rows in the settings table, under Show pages.
	 *
	 * @param string $name Field name prefix.
	 * @param array  $s    Settings.
	 */
	public static function settings_rows( $name, $s ) {
		$picks = array(
			'running_show'  => array( __( 'Show running orders', 'laminate-tour-dates' ), self::when(), __( 'Support acts and who is on when. Each show can choose differently.', 'laminate-tour-dates' ) ),
			'running_times' => array( __( 'Show stage times', 'laminate-tour-dates' ), self::when(), __( 'Times often change, so you can list the acts early and hold the times back. Doors and curfew appear with the times.', 'laminate-tour-dates' ) ),
			'running_past'  => array( __( 'Running orders after the show', 'laminate-tour-dates' ), self::past(), '' ),
		);
		?>
		<tr><th><label for="lamtd-running-title"><?php esc_html_e( 'Heading above the running order', 'laminate-tour-dates' ); ?></label></th><td>
			<input id="lamtd-running-title" class="regular-text" maxlength="60" name="<?php echo esc_attr( $name ); ?>[running_title]" value="<?php echo esc_attr( $s['running_title'] ); ?>" placeholder="<?php esc_attr_e( 'Running order', 'laminate-tour-dates' ); ?>">
			<p class="description"><?php esc_html_e( 'Leave empty for "Running order", or "Line-up" while the times are hidden.', 'laminate-tour-dates' ); ?></p>
		</td></tr>
		<?php foreach ( $picks as $key => $p ) : ?>
			<tr><th><label for="lamtd-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $p[0] ); ?></label></th><td>
				<select id="lamtd-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $name ); ?>[<?php echo esc_attr( $key ); ?>]">
					<?php foreach ( $p[1] as $val => $label ) : ?>
						<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $s[ $key ], $val ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php if ( $p[2] ) : ?>
					<p class="description"><?php echo esc_html( $p[2] ); ?></p>
				<?php endif; ?>
			</td></tr>
			<?php
		endforeach;
	}

	/**
	 * Sanitize the settings.
	 *
	 * @param array $in  Raw input.
	 * @param array $out Clean settings so far.
	 * @return array
	 */
	public static function sanitize_settings( $in, $out ) {
		$out['running_title'] = isset( $in['running_title'] ) ? mb_substr( sanitize_text_field( $in['running_title'] ), 0, 60 ) : '';
		foreach ( array(
			'running_show'  => self::when(),
			'running_times' => self::when(),
			'running_past'  => self::past(),
		) as $key => $choices ) {
			if ( isset( $in[ $key ] ) && is_string( $in[ $key ] ) && isset( $choices[ $in[ $key ] ] ) ) {
				$out[ $key ] = $in[ $key ];
			}
		}
		return $out;
	}
}
