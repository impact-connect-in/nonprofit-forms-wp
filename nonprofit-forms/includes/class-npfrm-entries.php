<?php
/**
 * Entry storage.
 *
 * Entries live in one custom table. No IP address, user agent or tracking
 * data is stored.
 *
 * @package Nonprofit_Forms
 */

defined( 'ABSPATH' ) || exit;

// Entries use a custom table; direct queries are intended and entries must never be cached.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * Data access for submitted entries.
 */
class NPFRM_Entries {

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'npfrm_entries';
	}

	/**
	 * Create the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = esc_sql( self::table() );
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL,
			created_at datetime NOT NULL,
			is_read tinyint(1) NOT NULL DEFAULT 0,
			email varchar(190) NOT NULL DEFAULT '',
			status varchar(12) NOT NULL DEFAULT 'new',
			note text NULL,
			meta text NULL,
			data longtext NOT NULL,
			PRIMARY KEY  (id),
			KEY form_id (form_id),
			KEY email (email),
			KEY created_at (created_at)
		) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$table}_stats (
			form_id bigint(20) unsigned NOT NULL,
			day date NOT NULL,
			views int(10) unsigned NOT NULL DEFAULT 0,
			submissions int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (form_id,day)
		) {$charset};"
		);
		update_option( 'npfrm_db_version', NPFRM_VERSION );
	}

	/**
	 * Upgrade the tables when the plugin version changes.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'npfrm_db_version' ) !== NPFRM_VERSION ) {
			self::install();
		}
	}

	/**
	 * Insert an entry.
	 *
	 * @param int    $form_id Form ID.
	 * @param array  $values  Label => value pairs, in field order.
	 * @param string $email  Submitter email if the form has one.
	 * @param array  $meta   Extra record, for example the consent notice shown.
	 * @return int Entry ID, 0 on failure.
	 */
	public static function insert( $form_id, array $values, $email = '', array $meta = array() ) {
		global $wpdb;
		$ok = $wpdb->insert(
			self::table(),
			array(
				'form_id'    => (int) $form_id,
				'created_at' => current_time( 'mysql', true ),
				'email'      => substr( $email, 0, 190 ),
				'meta'       => $meta ? wp_json_encode( $meta ) : '',
				'data'       => wp_json_encode( $values ),
			),
			array( '%d', '%s', '%s', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Decode an entry row's data.
	 *
	 * @param object $row Row.
	 * @return array
	 */
	public static function data( $row ) {
		$d = json_decode( $row->data, true );
		return is_array( $d ) ? $d : array();
	}

	/**
	 * List entries.
	 *
	 * @param int[]  $form_ids Form IDs to include; empty means every form.
	 * @param int    $per_page Page size.
	 * @param int    $page     Page number.
	 * @param string $search   Text to look for in the answers or email.
	 * @param string $status   new, contacted, done or empty for all.
	 * @return array{rows:array,total:int}
	 */
	public static function query( array $form_ids = array(), $per_page = 20, $page = 1, $search = '', $status = '' ) {
		global $wpdb;
		$table    = esc_sql( self::table() );
		$offset   = max( 0, ( $page - 1 ) * $per_page );
		$where    = array( '1=1' );
		$args     = array();
		$form_ids = array_filter( array_map( 'absint', $form_ids ) );
		if ( $form_ids ) {
			$where[] = 'form_id IN (' . implode( ',', array_fill( 0, count( $form_ids ), '%d' ) ) . ')';
			$args    = array_merge( $args, $form_ids );
		}
		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = '(data LIKE %s OR email LIKE %s OR note LIKE %s)';
			array_push( $args, $like, $like, $like );
		}
		if ( in_array( $status, array( 'new', 'contacted', 'done' ), true ) ) {
			$where[] = 'status = %s';
			$args[]  = $status;
		}
		$clause    = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$clause}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows_sql  = "SELECT * FROM {$table} WHERE {$clause} ORDER BY id DESC LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$total     = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $count_sql, $args ) ) : $wpdb->get_var( $count_sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- placeholders are built from fixed fragments.
		$rows      = $wpdb->get_results( $wpdb->prepare( $rows_sql, array_merge( $args, array( $per_page, $offset ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- placeholders are built from fixed fragments.
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Count entries for a form.
	 *
	 * @param int $form_id Form ID.
	 * @return int
	 */
	public static function count_for_form( $form_id ) {
		global $wpdb;
		$table = esc_sql( self::table() );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE form_id = %d", $form_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Save status and note on an entry.
	 *
	 * @param int    $id     Entry ID.
	 * @param string $status new, contacted or done.
	 * @param string $note   Private note.
	 * @return void
	 */
	public static function update_follow_up( $id, $status, $note ) {
		global $wpdb;
		$status = in_array( $status, array( 'new', 'contacted', 'done' ), true ) ? $status : 'new';
		$wpdb->update(
			self::table(),
			array(
				'status' => $status,
				'note'   => $note,
			),
			array( 'id' => (int) $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * All rows for a form (CSV export).
	 *
	 * @param int $form_id Form ID.
	 * @return array
	 */
	public static function all_for_form( $form_id ) {
		global $wpdb;
		$table = esc_sql( self::table() );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE form_id = %d ORDER BY id ASC LIMIT 50000", $form_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Get one entry.
	 *
	 * @param int $id Entry ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = esc_sql( self::table() );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Mark an entry read.
	 *
	 * @param int $id Entry ID.
	 * @return void
	 */
	public static function mark_read( $id ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'is_read' => 1 ), array( 'id' => (int) $id ), array( '%d' ), array( '%d' ) );
	}

	/**
	 * Delete an entry.
	 *
	 * @param int $id Entry ID.
	 * @return void
	 */
	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Delete every entry of a form.
	 *
	 * @param int $form_id Form ID.
	 * @return void
	 */
	public static function delete_for_form( $form_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'form_id' => (int) $form_id ), array( '%d' ) );
	}

	/**
	 * Count unread entries.
	 *
	 * @return int
	 */
	public static function unread_count() {
		global $wpdb;
		$table = esc_sql( self::table() );
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE is_read = 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Entries for one email address (privacy tools).
	 *
	 * @param string $email Email.
	 * @param int    $limit Limit.
	 * @return array
	 */
	public static function by_email( $email, $limit = 100 ) {
		global $wpdb;
		$table = esc_sql( self::table() );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE email = %s ORDER BY id ASC LIMIT %d", $email, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Delete entries by email.
	 *
	 * @param string $email Email.
	 * @return int Rows deleted.
	 */
	public static function delete_by_email( $email ) {
		$email = sanitize_email( (string) $email );
		if ( ! is_email( $email ) ) {
			return 0;
		}
		global $wpdb;
		return (int) $wpdb->delete( self::table(), array( 'email' => $email ), array( '%s' ) );
	}

	/**
	 * Delete entries older than the retention setting. 0 keeps everything.
	 *
	 * @return void
	 */
	public static function purge_expired() {
		global $wpdb;
		$days = (int) get_option( 'npfrm_retention_days', 0 );
		if ( $days < 1 ) {
			return;
		}
		$table  = esc_sql( self::table() );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}
}
