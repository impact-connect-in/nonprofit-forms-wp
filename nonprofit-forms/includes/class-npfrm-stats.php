<?php
/**
 * Private analytics: daily view and submission counts per form.
 *
 * Only totals are stored. No cookies, no IP, no visitor identity, no external service.
 *
 * @package Nonprofit_Forms
 */

defined( 'ABSPATH' ) || exit;

// Custom stats table: direct queries are intended and counts must never be cached.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * Aggregate counters.
 */
class NPFRM_Stats {

	/**
	 * Table name.
	 *
	 * @return string
	 */
	private static function table() {
		global $wpdb;
		return esc_sql( $wpdb->prefix . 'npfrm_entries_stats' );
	}

	/**
	 * Add one to a counter for today (site time).
	 *
	 * @param int    $form_id Form ID.
	 * @param string $column  views or submissions.
	 * @return void
	 */
	public static function bump( $form_id, $column ) {
		global $wpdb;
		if ( ! in_array( $column, array( 'views', 'submissions' ), true ) ) {
			return;
		}
		$table = esc_sql( self::table() );
		$day   = current_time( 'Y-m-d' );
		if ( 'views' === $column ) {
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (form_id, day, views) VALUES (%d, %s, 1) ON DUPLICATE KEY UPDATE views = views + 1", $form_id, $day ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (form_id, day, submissions) VALUES (%d, %s, 1) ON DUPLICATE KEY UPDATE submissions = submissions + 1", $form_id, $day ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}

	/**
	 * Totals per form for the last N days.
	 *
	 * @param int $days Days.
	 * @return array Rows: form_id, views, submissions.
	 */
	public static function totals( $days = 30 ) {
		global $wpdb;
		$table = esc_sql( self::table() );
		$since = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -' . (int) $days . ' days' ) );
		return $wpdb->get_results( $wpdb->prepare( "SELECT form_id, SUM(views) AS views, SUM(submissions) AS submissions FROM {$table} WHERE day >= %s GROUP BY form_id", $since ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Daily counts for one form.
	 *
	 * @param int $form_id Form ID.
	 * @param int $days    Days.
	 * @return array Keyed by date.
	 */
	public static function daily( $form_id, $days = 30 ) {
		global $wpdb;
		$table = esc_sql( self::table() );
		$since = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -' . (int) $days . ' days' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT day, views, submissions FROM {$table} WHERE form_id = %d AND day >= %s ORDER BY day ASC", $form_id, $since ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		foreach ( $rows as $row ) {
			$out[ $row->day ] = $row;
		}
		return $out;
	}

	/**
	 * Remove one form's counters.
	 *
	 * @param int $form_id Form ID.
	 * @return void
	 */
	public static function delete_for_form( $form_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'form_id' => (int) $form_id ), array( '%d' ) );
	}
}
