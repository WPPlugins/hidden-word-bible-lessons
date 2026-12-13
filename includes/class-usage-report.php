<?php
/**
 * First-party usage reporting (signups, plans, memorization, area usage).
 *
 * @package Hidden_Word_Bible_Lessons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class HWBL_Usage_Report
 */
class HWBL_Usage_Report {

	const META_SIGNUP_SOURCE = '_hwbl_signup_source';
	const CACHE_KEY          = 'hwbl_usage_report_v1';
	const CACHE_TTL          = 300;

	/**
	 * Allowed signup source slugs.
	 *
	 * @return string[]
	 */
	public static function allowed_sources() {
		return array( 'google', 'apple', 'companion', 'web', 'admin' );
	}

	/**
	 * Hook default admin source on new users.
	 */
	public static function init() {
		add_action( 'user_register', array( __CLASS__, 'on_user_register' ), 5 );
	}

	/**
	 * Stamp admin when no other path has written a source yet.
	 *
	 * Google / Apple / companion / web overwrite this immediately after insert.
	 *
	 * @param int $user_id New user ID.
	 */
	public static function on_user_register( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id < 1 ) {
			return;
		}
		$existing = get_user_meta( $user_id, self::META_SIGNUP_SOURCE, true );
		if ( is_string( $existing ) && '' !== $existing ) {
			return;
		}
		self::stamp_source( $user_id, 'admin' );
	}

	/**
	 * Persist signup channel on a new account.
	 *
	 * @param int    $user_id User ID.
	 * @param string $source  One of allowed_sources().
	 * @return bool
	 */
	public static function stamp_source( $user_id, $source ) {
		$user_id = (int) $user_id;
		$source  = sanitize_key( (string) $source );
		if ( $user_id < 1 || ! in_array( $source, self::allowed_sources(), true ) ) {
			return false;
		}
		update_user_meta( $user_id, self::META_SIGNUP_SOURCE, $source );
		return true;
	}

	/**
	 * Infer signup source from stamped meta plus historical signals.
	 *
	 * @param string $stamped      Stored _hwbl_signup_source.
	 * @param bool   $has_google   Whether _hwbl_google_sub is set.
	 * @param bool   $has_apple    Whether _hwbl_apple_sub is set.
	 * @param string $email_status _hwbl_email_verified value (empty / 0 / 1).
	 * @return string
	 */
	public static function infer_source( $stamped, $has_google, $has_apple, $email_status ) {
		$stamped = sanitize_key( (string) $stamped );
		if ( in_array( $stamped, self::allowed_sources(), true ) ) {
			return $stamped;
		}
		if ( $has_google ) {
			return 'google';
		}
		if ( $has_apple ) {
			return 'apple';
		}
		$status = (string) $email_status;
		if ( '0' === $status || '1' === $status ) {
			return 'web';
		}
		return 'admin';
	}

	/**
	 * Bucket registration dates into D/W/M/Y totals and series.
	 *
	 * @param string[] $datetimes MySQL or ISO datetimes.
	 * @param string   $today     Y-m-d (UTC). Default today UTC.
	 * @return array<string, mixed>
	 */
	public static function summarize_signups( $datetimes, $today = '' ) {
		$today = $today ? substr( (string) $today, 0, 10 ) : gmdate( 'Y-m-d' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $today ) ) {
			$today = gmdate( 'Y-m-d' );
		}
		$today_ts = strtotime( $today . ' 00:00:00 UTC' );
		$year_str = substr( $today, 0, 4 );

		$by_day   = array();
		$by_month = array();
		$today_n  = 0;
		$week_n   = 0;
		$month_n  = 0;
		$year_n   = 0;
		$all_n    = 0;

		foreach ( (array) $datetimes as $dt ) {
			$day = substr( (string) $dt, 0, 10 );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
				continue;
			}
			++$all_n;
			if ( ! isset( $by_day[ $day ] ) ) {
				$by_day[ $day ] = 0;
			}
			++$by_day[ $day ];
			$month = substr( $day, 0, 7 );
			if ( ! isset( $by_month[ $month ] ) ) {
				$by_month[ $month ] = 0;
			}
			++$by_month[ $month ];

			$day_ts = strtotime( $day . ' 00:00:00 UTC' );
			if ( $day === $today ) {
				++$today_n;
			}
			if ( $day_ts >= $today_ts - ( 6 * DAY_IN_SECONDS ) ) {
				++$week_n;
			}
			if ( $day_ts >= $today_ts - ( 29 * DAY_IN_SECONDS ) ) {
				++$month_n;
			}
			if ( substr( $day, 0, 4 ) === $year_str ) {
				++$year_n;
			}
		}

		$last_30 = array();
		for ( $i = 29; $i >= 0; $i-- ) {
			$d             = gmdate( 'Y-m-d', $today_ts - ( $i * DAY_IN_SECONDS ) );
			$last_30[ $d ] = isset( $by_day[ $d ] ) ? (int) $by_day[ $d ] : 0;
		}

		$last_12 = array();
		$y       = (int) substr( $today, 0, 4 );
		$m       = (int) substr( $today, 5, 2 );
		for ( $i = 11; $i >= 0; $i-- ) {
			$mm = $m - $i;
			$yy = $y;
			while ( $mm < 1 ) {
				$mm += 12;
				--$yy;
			}
			$key             = sprintf( '%04d-%02d', $yy, $mm );
			$last_12[ $key ] = isset( $by_month[ $key ] ) ? (int) $by_month[ $key ] : 0;
		}

		return array(
			'today'    => $today_n,
			'week'     => $week_n,
			'month'    => $month_n,
			'year'     => $year_n,
			'all'      => $all_n,
			'by_day'   => $last_30,
			'by_month' => $last_12,
		);
	}

	/**
	 * Normalize a stored plan-progress payload.
	 *
	 * @param mixed $raw User-meta value.
	 * @return array{current_day:int,started_at:string,last_advanced_at:string,completed_days:array<int,int>,started:bool}
	 */
	public static function normalize_plan_progress( $raw ) {
		$raw = self::unserialize_meta( $raw );
		$completed = array();
		if ( ! empty( $raw['completed_days'] ) && is_array( $raw['completed_days'] ) ) {
			foreach ( $raw['completed_days'] as $d ) {
				$completed[] = (int) $d;
			}
		}
		$started = isset( $raw['started_at'] ) ? (string) $raw['started_at'] : '';
		$last    = isset( $raw['last_advanced_at'] ) ? (string) $raw['last_advanced_at'] : '';
		if ( '' === $last && '' !== $started ) {
			$last = $started;
		}
		$current = isset( $raw['current_day'] ) ? (int) $raw['current_day'] : 0;
		return array(
			'current_day'      => $current,
			'started_at'       => $started,
			'last_advanced_at' => $last,
			'completed_days'   => array_values( array_unique( $completed ) ),
			'started'          => ( $current > 0 && '' !== $started ),
		);
	}

	/**
	 * Whether a plan row is finished.
	 *
	 * @param array<string, mixed> $progress Normalized progress.
	 * @param int                  $length   Plan length.
	 * @return bool
	 */
	public static function plan_is_complete( $progress, $length ) {
		$length = (int) $length;
		if ( $length < 1 || ! is_array( $progress ) ) {
			return false;
		}
		$done = isset( $progress['completed_days'] ) && is_array( $progress['completed_days'] )
			? count( $progress['completed_days'] )
			: 0;
		return $done >= $length;
	}

	/**
	 * Cached dashboard payload.
	 *
	 * @param bool $force Bypass transient.
	 * @return array<string, mixed>
	 */
	public static function get_summary( $force = false ) {
		if ( ! $force ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$summary = self::build_summary();
		set_transient( self::CACHE_KEY, $summary, self::CACHE_TTL );
		return $summary;
	}

	/**
	 * Query and assemble the dashboard payload.
	 *
	 * @return array<string, mixed>
	 */
	public static function build_summary() {
		global $wpdb;

		$users = $wpdb->get_results( "SELECT ID, user_registered FROM {$wpdb->users}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$users = is_array( $users ) ? $users : array();

		$dates     = array();
		$user_ids  = array();
		$reg_by_id = array();
		foreach ( $users as $row ) {
			$id               = (int) $row->ID;
			$user_ids[]       = $id;
			$dates[]          = (string) $row->user_registered;
			$reg_by_id[ $id ] = (string) $row->user_registered;
		}

		$signups = self::summarize_signups( $dates );
		$flags   = self::load_user_flags( $user_ids );

		$sources = array(
			'google'    => 0,
			'apple'     => 0,
			'companion' => 0,
			'web'       => 0,
			'admin'     => 0,
		);
		foreach ( $user_ids as $uid ) {
			$f      = isset( $flags[ $uid ] ) ? $flags[ $uid ] : self::empty_flags();
			$source = self::infer_source( $f['source'], $f['google'], $f['apple'], $f['email'] );
			if ( ! isset( $sources[ $source ] ) ) {
				$sources[ $source ] = 0;
			}
			++$sources[ $source ];
		}

		$plan_stats = self::collect_plan_stats();
		$srs_stats  = self::collect_srs_stats();
		$journals   = self::collect_table_users( class_exists( 'HWBL_Journal_Store' ) ? HWBL_Journal_Store::table_name() : $wpdb->prefix . 'hwbl_journal' );
		$plan_j     = self::collect_table_users( class_exists( 'HWBL_Plan_Journal' ) ? HWBL_Plan_Journal::table_name() : $wpdb->prefix . 'hwbl_plan_journal' );
		$notes      = self::collect_table_users( class_exists( 'HWBL_Bible_Notes' ) ? HWBL_Bible_Notes::table_name() : $wpdb->prefix . 'hwbl_bible_notes' );

		$companion = self::collect_companion_stats( $flags );
		$votd      = self::collect_votd_stats();
		$gospel    = self::count_posts( class_exists( 'HWBL_Gospel_Response' ) ? HWBL_Gospel_Response::POST_TYPE : 'hwbl_gospel_resp' );

		$active_ids = array();
		foreach ( array( $plan_stats['user_ids'], $srs_stats['user_ids'], $journals['user_ids'], $plan_j['user_ids'], $notes['user_ids'] ) as $set ) {
			foreach ( $set as $uid ) {
				$active_ids[ (int) $uid ] = true;
			}
		}

		$never_used = 0;
		foreach ( $user_ids as $uid ) {
			if ( ! isset( $active_ids[ $uid ] ) ) {
				++$never_used;
			}
		}

		$cutoff_30   = gmdate( 'Y-m-d H:i:s', time() - ( 30 * DAY_IN_SECONDS ) );
		$signed_30   = 0;
		$retained_30 = 0;
		foreach ( $reg_by_id as $uid => $registered ) {
			if ( $registered < $cutoff_30 ) {
				continue;
			}
			++$signed_30;
			if ( isset( $active_ids[ $uid ] ) ) {
				++$retained_30;
			}
		}

		$unverified = 0;
		foreach ( $flags as $f ) {
			if ( '0' === (string) $f['email'] ) {
				++$unverified;
			}
		}

		$areas = array(
			array(
				'key'          => 'plans',
				'label'        => __( 'Reading plans', 'hidden-word-bible-lessons' ),
				'users'        => count( $plan_stats['user_ids'] ),
				'last_activity'=> $plan_stats['last_activity'],
			),
			array(
				'key'          => 'memorization',
				'label'        => __( 'Memorization', 'hidden-word-bible-lessons' ),
				'users'        => count( $srs_stats['user_ids'] ),
				'last_activity'=> $srs_stats['last_activity'],
			),
			array(
				'key'          => 'lesson_journal',
				'label'        => __( 'Lesson journals', 'hidden-word-bible-lessons' ),
				'users'        => $journals['users'],
				'last_activity'=> $journals['last_activity'],
			),
			array(
				'key'          => 'plan_journal',
				'label'        => __( 'Plan journals', 'hidden-word-bible-lessons' ),
				'users'        => $plan_j['users'],
				'last_activity'=> $plan_j['last_activity'],
			),
			array(
				'key'          => 'bible_notes',
				'label'        => __( 'Bible notes', 'hidden-word-bible-lessons' ),
				'users'        => $notes['users'],
				'last_activity'=> $notes['last_activity'],
			),
			array(
				'key'          => 'companion',
				'label'        => __( 'Companion app', 'hidden-word-bible-lessons' ),
				'users'        => $companion['users'],
				'last_activity'=> $companion['last_activity'],
			),
			array(
				'key'          => 'votd_digest',
				'label'        => __( 'Verse of the Day digest', 'hidden-word-bible-lessons' ),
				'users'        => $votd['confirmed'],
				'last_activity'=> '',
			),
			array(
				'key'          => 'gospel',
				'label'        => __( 'Gospel response', 'hidden-word-bible-lessons' ),
				'users'        => $gospel,
				'last_activity'=> '',
			),
		);

		return array(
			'generated_at' => gmdate( 'c' ),
			'signups'      => $signups,
			'sources'      => $sources,
			'plans'        => $plan_stats,
			'memorization' => $srs_stats,
			'journals'     => array(
				'lesson_users' => $journals['users'],
				'lesson_rows'  => $journals['rows'],
				'plan_users'   => $plan_j['users'],
				'plan_rows'    => $plan_j['rows'],
				'note_users'   => $notes['users'],
				'note_rows'    => $notes['rows'],
			),
			'areas'        => $areas,
			'other'        => array(
				'total_users'     => count( $user_ids ),
				'never_used'      => $never_used,
				'signed_last_30'  => $signed_30,
				'retained_last_30'=> $retained_30,
				'unverified'      => $unverified,
				'companion_ios'   => $companion['ios'],
				'companion_android' => $companion['android'],
				'votd_pending'    => $votd['pending'],
				'votd_confirmed'  => $votd['confirmed'],
				'gospel'          => $gospel,
			),
		);
	}

	/**
	 * Print admin CSS once.
	 */
	public static function render_admin_styles() {
		self::render_styles();
	}

	/**
	 * Render dashboard sections (used by Lessons → Analytics).
	 *
	 * @param array<string, mixed> $summary Summary payload.
	 */
	public static function render_admin_sections( $summary ) {
		if ( ! is_array( $summary ) ) {
			return;
		}
		$signups = isset( $summary['signups'] ) && is_array( $summary['signups'] ) ? $summary['signups'] : array();
		$sources = isset( $summary['sources'] ) && is_array( $summary['sources'] ) ? $summary['sources'] : array();
		$plans   = isset( $summary['plans'] ) && is_array( $summary['plans'] ) ? $summary['plans'] : array();
		$srs     = isset( $summary['memorization'] ) && is_array( $summary['memorization'] ) ? $summary['memorization'] : array();
		$journals = isset( $summary['journals'] ) && is_array( $summary['journals'] ) ? $summary['journals'] : array();
		$areas   = isset( $summary['areas'] ) && is_array( $summary['areas'] ) ? $summary['areas'] : array();
		$other   = isset( $summary['other'] ) && is_array( $summary['other'] ) ? $summary['other'] : array();

		self::render_styles();
		?>
		<p class="hwbl-export-row">
			<a class="button" href="<?php echo esc_url( self::view_url( 'members' ) ); ?>"><?php esc_html_e( 'See who signed up', 'hidden-word-bible-lessons' ); ?></a>
			<a class="button" href="<?php echo esc_url( self::view_url( 'plans' ) ); ?>"><?php esc_html_e( 'See who is on each plan', 'hidden-word-bible-lessons' ); ?></a>
		</p>
		<h2><?php esc_html_e( 'Signups', 'hidden-word-bible-lessons' ); ?></h2>
		<div class="hwbl-stats">
			<?php
			self::stat_card( (int) ( $signups['today'] ?? 0 ), __( 'Today', 'hidden-word-bible-lessons' ), self::view_url( 'members', array( 'window' => 'today' ) ) );
			self::stat_card( (int) ( $signups['week'] ?? 0 ), __( 'Last 7 days', 'hidden-word-bible-lessons' ), self::view_url( 'members', array( 'window' => 'week' ) ) );
			self::stat_card( (int) ( $signups['month'] ?? 0 ), __( 'Last 30 days', 'hidden-word-bible-lessons' ), self::view_url( 'members', array( 'window' => 'month' ) ) );
			self::stat_card( (int) ( $signups['year'] ?? 0 ), __( 'This year', 'hidden-word-bible-lessons' ), self::view_url( 'members', array( 'window' => 'year' ) ) );
			self::stat_card( (int) ( $signups['all'] ?? 0 ), __( 'All time', 'hidden-word-bible-lessons' ), self::view_url( 'members' ) );
			self::stat_card( (int) ( $other['never_used'] ?? 0 ), __( 'Never used a feature', 'hidden-word-bible-lessons' ), self::view_url( 'members', array( 'area' => 'never' ) ) );
			?>
		</div>

		<h3><?php esc_html_e( 'Signup source', 'hidden-word-bible-lessons' ); ?></h3>
		<table class="widefat striped" style="max-width: 420px; margin-bottom: 1.5em;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Source', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Users', 'hidden-word-bible-lessons' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( self::allowed_sources() as $key ) :
					?>
					<tr>
						<td><a href="<?php echo esc_url( self::view_url( 'members', array( 'source' => $key ) ) ); ?>"><?php echo esc_html( self::source_label( $key ) ); ?></a></td>
						<td><?php echo esc_html( (string) (int) ( $sources[ $key ] ?? 0 ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<h3><?php esc_html_e( 'Last 30 days', 'hidden-word-bible-lessons' ); ?></h3>
		<?php self::render_bar_table( isset( $signups['by_day'] ) ? $signups['by_day'] : array() ); ?>

		<h3><?php esc_html_e( 'Last 12 months', 'hidden-word-bible-lessons' ); ?></h3>
		<?php self::render_bar_table( isset( $signups['by_month'] ) ? $signups['by_month'] : array() ); ?>

		<h2><?php esc_html_e( 'Reading plans', 'hidden-word-bible-lessons' ); ?></h2>
		<div class="hwbl-stats">
			<?php
			self::stat_card( (int) ( $plans['started_users'] ?? 0 ), __( 'Users who started a plan', 'hidden-word-bible-lessons' ), self::view_url( 'members', array( 'area' => 'plans' ) ) );
			self::stat_card( (int) ( $plans['active_7'] ?? 0 ), __( 'Active last 7 days', 'hidden-word-bible-lessons' ), self::view_url( 'members', array( 'area' => 'plans' ) ) );
			self::stat_card( (int) ( $plans['active_30'] ?? 0 ), __( 'Active last 30 days', 'hidden-word-bible-lessons' ), self::view_url( 'members', array( 'area' => 'plans' ) ) );
			self::stat_card( (int) ( $plans['completed_users'] ?? 0 ), __( 'Users who finished a plan', 'hidden-word-bible-lessons' ), self::view_url( 'plans', array( 'status' => 'complete' ) ) );
			?>
		</div>

		<h3><?php esc_html_e( 'Top plans', 'hidden-word-bible-lessons' ); ?></h3>
		<table class="widefat striped" style="margin-bottom: 1.5em;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Plan', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Topic', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Starts', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Completions', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Completion rate', 'hidden-word-bible-lessons' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				$top = isset( $plans['top'] ) && is_array( $plans['top'] ) ? $plans['top'] : array();
				if ( ! $top ) :
					?>
					<tr><td colspan="5"><?php esc_html_e( 'No reading-plan progress yet.', 'hidden-word-bible-lessons' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $top as $row ) : ?>
						<tr>
							<td>
								<?php if ( ! empty( $row['plan_id'] ) ) : ?>
									<a href="<?php echo esc_url( self::view_url( 'plan', array( 'plan' => (int) $row['plan_id'] ) ) ); ?>"><?php echo esc_html( (string) ( $row['title'] ?? '' ) ); ?></a>
								<?php else : ?>
									<?php echo esc_html( (string) ( $row['title'] ?? '' ) ); ?>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( ! empty( $row['topic'] ) ) : ?>
									<a href="<?php echo esc_url( self::view_url( 'plans', array( 'topic' => (string) $row['topic'] ) ) ); ?>"><?php echo esc_html( (string) ( $row['topic_label'] ?? '' ) ); ?></a>
								<?php else : ?>
									<?php echo esc_html( (string) ( $row['topic_label'] ?? '' ) ); ?>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( (string) (int) ( $row['starts'] ?? 0 ) ); ?></td>
							<td><?php echo esc_html( (string) (int) ( $row['completions'] ?? 0 ) ); ?></td>
							<td><?php echo esc_html( (string) ( $row['rate'] ?? '0%' ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>

		<h3><?php esc_html_e( 'By topic', 'hidden-word-bible-lessons' ); ?></h3>
		<table class="widefat striped" style="max-width: 520px; margin-bottom: 1.5em;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Topic', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Starts', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Completions', 'hidden-word-bible-lessons' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				$topics = isset( $plans['topics'] ) && is_array( $plans['topics'] ) ? $plans['topics'] : array();
				if ( ! $topics ) :
					?>
					<tr><td colspan="3"><?php esc_html_e( 'No topic data yet.', 'hidden-word-bible-lessons' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $topics as $row ) : ?>
						<tr>
							<td>
								<?php
								$topic_slug = isset( $row['slug'] ) ? (string) $row['slug'] : '';
								if ( $topic_slug ) :
									?>
									<a href="<?php echo esc_url( self::view_url( 'plans', array( 'topic' => $topic_slug ) ) ); ?>"><?php echo esc_html( (string) ( $row['label'] ?? '' ) ); ?></a>
								<?php else : ?>
									<?php echo esc_html( (string) ( $row['label'] ?? '' ) ); ?>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( (string) (int) ( $row['starts'] ?? 0 ) ); ?></td>
							<td><?php echo esc_html( (string) (int) ( $row['completions'] ?? 0 ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Memorization and Bible studies', 'hidden-word-bible-lessons' ); ?></h2>
		<div class="hwbl-stats">
			<?php
			self::stat_card( (int) ( $srs['users'] ?? 0 ), __( 'Users with SRS cards', 'hidden-word-bible-lessons' ) );
			self::stat_card( (int) ( $srs['reviewed_7'] ?? 0 ), __( 'Reviewed last 7 days', 'hidden-word-bible-lessons' ) );
			self::stat_card( (int) ( $srs['reviewed_30'] ?? 0 ), __( 'Reviewed last 30 days', 'hidden-word-bible-lessons' ) );
			self::stat_card( (string) ( $srs['avg_streak'] ?? '0' ), __( 'Average streak', 'hidden-word-bible-lessons' ) );
			self::stat_card( (int) ( $journals['lesson_users'] ?? 0 ), __( 'Lesson journal users', 'hidden-word-bible-lessons' ) );
			self::stat_card( (int) ( $journals['plan_users'] ?? 0 ), __( 'Plan journal users', 'hidden-word-bible-lessons' ) );
			self::stat_card( (int) ( $journals['note_users'] ?? 0 ), __( 'Bible note users', 'hidden-word-bible-lessons' ) );
			?>
		</div>

		<h2><?php esc_html_e( 'Area usage (members)', 'hidden-word-bible-lessons' ); ?></h2>
		<table class="widefat striped" style="margin-bottom: 1.5em;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Area', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Unique users', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Last activity', 'hidden-word-bible-lessons' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $areas as $area ) : ?>
					<tr>
						<td>
							<?php
							$area_key = isset( $area['key'] ) ? (string) $area['key'] : '';
							if ( in_array( $area_key, array( 'plans', 'memorization', 'companion' ), true ) ) :
								?>
								<a href="<?php echo esc_url( self::view_url( 'members', array( 'area' => $area_key ) ) ); ?>"><?php echo esc_html( (string) ( $area['label'] ?? '' ) ); ?></a>
							<?php else : ?>
								<?php echo esc_html( (string) ( $area['label'] ?? '' ) ); ?>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( (string) (int) ( $area['users'] ?? 0 ) ); ?></td>
						<td><?php echo esc_html( self::format_activity( $area['last_activity'] ?? '' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Other', 'hidden-word-bible-lessons' ); ?></h2>
		<div class="hwbl-stats">
			<?php
			self::stat_card( (int) ( $other['retained_last_30'] ?? 0 ), __( 'New (30d) who also used a feature', 'hidden-word-bible-lessons' ) );
			self::stat_card( (int) ( $other['unverified'] ?? 0 ), __( 'Unverified email accounts', 'hidden-word-bible-lessons' ) );
			self::stat_card( (int) ( $other['companion_ios'] ?? 0 ), __( 'Companion iOS', 'hidden-word-bible-lessons' ) );
			self::stat_card( (int) ( $other['companion_android'] ?? 0 ), __( 'Companion Android', 'hidden-word-bible-lessons' ) );
			self::stat_card( (int) ( $other['votd_confirmed'] ?? 0 ), __( 'VOTD emails confirmed', 'hidden-word-bible-lessons' ) );
			self::stat_card( (int) ( $other['gospel'] ?? 0 ), __( 'Gospel responses', 'hidden-word-bible-lessons' ) );
			?>
		</div>
		<?php
	}

	/**
	 * Empty flag row.
	 *
	 * @return array{source:string,google:bool,apple:bool,email:string,push:mixed,app_pass:mixed}
	 */
	private static function empty_flags() {
		return array(
			'source'   => '',
			'google'   => false,
			'apple'    => false,
			'email'    => '',
			'push'     => array(),
			'app_pass' => array(),
		);
	}

	/**
	 * Load source / companion flags for users.
	 *
	 * @param int[] $user_ids User IDs.
	 * @return array<int, array<string, mixed>>
	 */
	private static function load_user_flags( $user_ids ) {
		global $wpdb;
		$flags = array();
		foreach ( $user_ids as $uid ) {
			$flags[ (int) $uid ] = self::empty_flags();
		}
		if ( ! $user_ids ) {
			return $flags;
		}

		$keys = array(
			self::META_SIGNUP_SOURCE,
			'_hwbl_google_sub',
			'_hwbl_apple_sub',
			'_hwbl_email_verified',
			'_hwbl_expo_push_tokens',
			'_application_passwords',
		);
		$in   = implode( ',', array_map( 'absint', $user_ids ) );
		$ph   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$sql  = "SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE user_id IN ({$in}) AND meta_key IN ({$ph})";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $keys ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$rows = is_array( $rows ) ? $rows : array();

		foreach ( $rows as $row ) {
			$uid = (int) $row->user_id;
			if ( ! isset( $flags[ $uid ] ) ) {
				$flags[ $uid ] = self::empty_flags();
			}
			switch ( (string) $row->meta_key ) {
				case self::META_SIGNUP_SOURCE:
					$flags[ $uid ]['source'] = (string) $row->meta_value;
					break;
				case '_hwbl_google_sub':
					$flags[ $uid ]['google'] = ( '' !== (string) $row->meta_value );
					break;
				case '_hwbl_apple_sub':
					$flags[ $uid ]['apple'] = ( '' !== (string) $row->meta_value );
					break;
				case '_hwbl_email_verified':
					$flags[ $uid ]['email'] = (string) $row->meta_value;
					break;
				case '_hwbl_expo_push_tokens':
					$flags[ $uid ]['push'] = self::unserialize_meta( $row->meta_value );
					break;
				case '_application_passwords':
					$flags[ $uid ]['app_pass'] = self::unserialize_meta( $row->meta_value );
					break;
			}
		}

		return $flags;
	}

	/**
	 * Reading-plan aggregates from usermeta.
	 *
	 * @return array<string, mixed>
	 */
	private static function collect_plan_stats() {
		global $wpdb;

		$like = $wpdb->esc_like( '_hwbl_plan_progress_' ) . '%';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = is_array( $rows ) ? $rows : array();

		$empty = array(
			'started_users'    => 0,
			'active_7'         => 0,
			'active_30'        => 0,
			'completed_users'  => 0,
			'user_ids'         => array(),
			'last_activity'    => '',
			'top'              => array(),
			'topics'           => array(),
		);
		if ( ! $rows ) {
			return $empty;
		}

		$plan_ids = array();
		$parsed   = array();
		foreach ( $rows as $row ) {
			$plan_id = (int) str_replace( '_hwbl_plan_progress_', '', (string) $row->meta_key );
			if ( $plan_id < 1 ) {
				continue;
			}
			$progress = self::normalize_plan_progress( $row->meta_value );
			if ( ! $progress['started'] ) {
				continue;
			}
			$plan_ids[ $plan_id ] = true;
			$parsed[]             = array(
				'user_id'  => (int) $row->user_id,
				'plan_id'  => $plan_id,
				'progress' => $progress,
			);
		}

		$meta = self::load_plan_meta( array_keys( $plan_ids ) );
		$cut7 = time() - ( 7 * DAY_IN_SECONDS );
		$cut30 = time() - ( 30 * DAY_IN_SECONDS );

		$started_users   = array();
		$active7         = array();
		$active30        = array();
		$completed_users = array();
		$by_plan         = array();
		$by_topic        = array();
		$last            = '';

		foreach ( $parsed as $row ) {
			$uid      = $row['user_id'];
			$plan_id  = $row['plan_id'];
			$progress = $row['progress'];
			$info     = isset( $meta[ $plan_id ] ) ? $meta[ $plan_id ] : array(
				'title'  => '#' . $plan_id,
				'topic'  => '',
				'length' => 0,
			);
			$started_users[ $uid ] = true;
			$ts = self::to_ts( $progress['last_advanced_at'] );
			if ( $ts >= $cut7 ) {
				$active7[ $uid ] = true;
			}
			if ( $ts >= $cut30 ) {
				$active30[ $uid ] = true;
			}
			if ( $progress['last_advanced_at'] && ( '' === $last || $progress['last_advanced_at'] > $last ) ) {
				$last = $progress['last_advanced_at'];
			}

			if ( ! isset( $by_plan[ $plan_id ] ) ) {
				$by_plan[ $plan_id ] = array(
					'plan_id'     => $plan_id,
					'title'       => $info['title'],
					'topic'       => $info['topic'],
					'topic_label' => self::topic_label( $info['topic'] ),
					'starts'      => 0,
					'completions' => 0,
				);
			}
			++$by_plan[ $plan_id ]['starts'];
			$topic = $info['topic'] ? $info['topic'] : 'untagged';
			if ( ! isset( $by_topic[ $topic ] ) ) {
				$by_topic[ $topic ] = array(
					'slug'        => $topic,
					'label'       => self::topic_label( $topic ),
					'starts'      => 0,
					'completions' => 0,
				);
			}
			++$by_topic[ $topic ]['starts'];

			if ( self::plan_is_complete( $progress, (int) $info['length'] ) ) {
				$completed_users[ $uid ] = true;
				++$by_plan[ $plan_id ]['completions'];
				++$by_topic[ $topic ]['completions'];
			}
		}

		foreach ( $by_plan as $plan_id => $row ) {
			$starts = (int) $row['starts'];
			$rate   = $starts > 0 ? (int) round( ( 100 * (int) $row['completions'] ) / $starts ) : 0;
			$by_plan[ $plan_id ]['rate'] = $rate . '%';
		}
		uasort(
			$by_plan,
			static function ( $a, $b ) {
				return (int) $b['starts'] - (int) $a['starts'];
			}
		);
		uasort(
			$by_topic,
			static function ( $a, $b ) {
				return (int) $b['starts'] - (int) $a['starts'];
			}
		);

		return array(
			'started_users'   => count( $started_users ),
			'active_7'        => count( $active7 ),
			'active_30'       => count( $active30 ),
			'completed_users' => count( $completed_users ),
			'user_ids'        => array_keys( $started_users ),
			'last_activity'   => $last,
			'top'             => array_slice( array_values( $by_plan ), 0, 25 ),
			'topics'          => array_values( $by_topic ),
		);
	}

	/**
	 * Plan title / topic / length for a set of IDs.
	 *
	 * @param int[] $plan_ids Plan IDs.
	 * @return array<int, array{title:string,topic:string,length:int}>
	 */
	private static function load_plan_meta( $plan_ids ) {
		global $wpdb;
		$out = array();
		$ids = array_values( array_filter( array_map( 'absint', (array) $plan_ids ) ) );
		if ( ! $ids ) {
			return $out;
		}
		$in    = implode( ',', $ids );
		$posts = $wpdb->get_results( "SELECT ID, post_title FROM {$wpdb->posts} WHERE ID IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$posts = is_array( $posts ) ? $posts : array();
		foreach ( $posts as $post ) {
			$title = (string) $post->post_title;
			if ( class_exists( 'HWBL_CPT_Plan' ) ) {
				$title = HWBL_CPT_Plan::plain_title( (int) $post->ID );
			}
			$out[ (int) $post->ID ] = array(
				'title'  => $title,
				'topic'  => '',
				'length' => 0,
			);
		}

		$meta = $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ({$in}) AND meta_key IN ('_hwbl_plan_topic','_hwbl_plan_length')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$meta = is_array( $meta ) ? $meta : array();
		foreach ( $meta as $row ) {
			$id = (int) $row->post_id;
			if ( ! isset( $out[ $id ] ) ) {
				$out[ $id ] = array(
					'title'  => '#' . $id,
					'topic'  => '',
					'length' => 0,
				);
			}
			if ( '_hwbl_plan_topic' === $row->meta_key ) {
				$out[ $id ]['topic'] = sanitize_title( (string) $row->meta_value );
			}
			if ( '_hwbl_plan_length' === $row->meta_key ) {
				$out[ $id ]['length'] = (int) $row->meta_value;
			}
		}

		return $out;
	}

	/**
	 * SRS / streak aggregates.
	 *
	 * @return array<string, mixed>
	 */
	private static function collect_srs_stats() {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = 'hwbl_srs_progress'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = is_array( $rows ) ? $rows : array();

		$cut7  = gmdate( 'Y-m-d', time() - ( 7 * DAY_IN_SECONDS ) );
		$cut30 = gmdate( 'Y-m-d', time() - ( 30 * DAY_IN_SECONDS ) );
		$users = array();
		$rev7  = array();
		$rev30 = array();
		$last  = '';

		foreach ( $rows as $row ) {
			$cards = self::unserialize_meta( $row->meta_value );
			if ( ! $cards ) {
				continue;
			}
			$uid         = (int) $row->user_id;
			$users[ $uid ] = true;
			foreach ( $cards as $card ) {
				if ( ! is_array( $card ) ) {
					continue;
				}
				$review = isset( $card['last_review'] ) ? substr( (string) $card['last_review'], 0, 10 ) : '';
				if ( ! $review ) {
					continue;
				}
				if ( $review > $last ) {
					$last = $review;
				}
				if ( $review >= $cut7 ) {
					$rev7[ $uid ] = true;
				}
				if ( $review >= $cut30 ) {
					$rev30[ $uid ] = true;
				}
			}
		}

		$streaks = $wpdb->get_col( "SELECT meta_value FROM {$wpdb->usermeta} WHERE meta_key = 'hwbl_streak'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$streaks = is_array( $streaks ) ? $streaks : array();
		$sum     = 0;
		$count   = 0;
		foreach ( $streaks as $raw ) {
			$data = self::unserialize_meta( $raw );
			if ( isset( $data['current'] ) ) {
				$sum += (int) $data['current'];
				++$count;
			}
		}

		return array(
			'users'         => count( $users ),
			'reviewed_7'    => count( $rev7 ),
			'reviewed_30'   => count( $rev30 ),
			'avg_streak'    => $count ? (string) round( $sum / $count, 1 ) : '0',
			'user_ids'      => array_keys( $users ),
			'last_activity' => $last,
		);
	}

	/**
	 * Distinct users + last updated_at for a custom table.
	 *
	 * @param string $table Table name.
	 * @return array{users:int,rows:int,last_activity:string,user_ids:int[]}
	 */
	private static function collect_table_users( $table ) {
		global $wpdb;
		$empty = array(
			'users'         => 0,
			'rows'          => 0,
			'last_activity' => '',
			'user_ids'      => array(),
		);
		if ( ! self::table_exists( $table ) ) {
			return $empty;
		}

		$stats = $wpdb->get_row( "SELECT COUNT(DISTINCT user_id) AS users, COUNT(*) AS rows, MAX(updated_at) AS last_activity FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids   = $wpdb->get_col( "SELECT DISTINCT user_id FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids   = is_array( $ids ) ? array_map( 'intval', $ids ) : array();

		return array(
			'users'         => $stats ? (int) $stats->users : 0,
			'rows'          => $stats ? (int) $stats->rows : 0,
			'last_activity' => $stats && $stats->last_activity ? (string) $stats->last_activity : '',
			'user_ids'      => $ids,
		);
	}

	/**
	 * Companion-connected users from push tokens or app passwords.
	 *
	 * @param array<int, array<string, mixed>> $flags Flag map.
	 * @return array{users:int,ios:int,android:int,last_activity:string,user_ids:int[]}
	 */
	private static function collect_companion_stats( $flags ) {
		$users = array();
		$ios   = 0;
		$and   = 0;
		$last  = 0;
		$name  = class_exists( 'HWBL_App_Connect' ) ? HWBL_App_Connect::APP_PASSWORD_NAME : 'Hidden Word Companion';

		foreach ( $flags as $uid => $f ) {
			$has   = false;
			$plats = array();
			$push  = isset( $f['push'] ) && is_array( $f['push'] ) ? $f['push'] : array();
			foreach ( $push as $token ) {
				if ( ! is_array( $token ) ) {
					continue;
				}
				$has = true;
				if ( ! empty( $token['platform'] ) ) {
					$plats[ (string) $token['platform'] ] = true;
				}
				if ( ! empty( $token['updated'] ) ) {
					$updated = (int) $token['updated'];
					if ( $updated > $last ) {
						$last = $updated;
					}
				}
			}
			$passes = isset( $f['app_pass'] ) && is_array( $f['app_pass'] ) ? $f['app_pass'] : array();
			foreach ( $passes as $pass ) {
				if ( is_array( $pass ) && isset( $pass['name'] ) && 0 === strcasecmp( (string) $pass['name'], $name ) ) {
					$has = true;
					break;
				}
			}
			if ( ! $has ) {
				continue;
			}
			$users[ (int) $uid ] = true;
			if ( isset( $plats['ios'] ) ) {
				++$ios;
			}
			if ( isset( $plats['android'] ) ) {
				++$and;
			}
		}

		return array(
			'users'         => count( $users ),
			'ios'           => $ios,
			'android'       => $and,
			'last_activity' => $last ? gmdate( 'c', $last ) : '',
			'user_ids'      => array_keys( $users ),
		);
	}

	/**
	 * VOTD digest subscriber counts.
	 *
	 * @return array{pending:int,confirmed:int}
	 */
	private static function collect_votd_stats() {
		$subs = get_option( 'thw_votd_digest_subscribers', array() );
		if ( ! is_array( $subs ) ) {
			return array(
				'pending'   => 0,
				'confirmed' => 0,
			);
		}
		$pending   = 0;
		$confirmed = 0;
		foreach ( $subs as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$status = isset( $row['status'] ) ? (string) $row['status'] : '';
			if ( 'confirmed' === $status ) {
				++$confirmed;
			} elseif ( 'pending' === $status ) {
				++$pending;
			}
		}
		return array(
			'pending'   => $pending,
			'confirmed' => $confirmed,
		);
	}

	/**
	 * Count posts of a type (any status except trash).
	 *
	 * @param string $post_type Post type.
	 * @return int
	 */
	private static function count_posts( $post_type ) {
		global $wpdb;
		$post_type = sanitize_key( $post_type );
		if ( '' === $post_type ) {
			return 0;
		}
		$n = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status != 'trash'", $post_type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $n;
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table name.
	 * @return bool
	 */
	private static function table_exists( $table ) {
		global $wpdb;
		$table = (string) $table;
		if ( '' === $table || ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
			return false;
		}
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $found === $table;
	}

	/**
	 * Unserialize meta if needed.
	 *
	 * @param mixed $value Raw value.
	 * @return array<string, mixed>
	 */
	private static function unserialize_meta( $value ) {
		if ( is_array( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) && function_exists( 'maybe_unserialize' ) ) {
			$value = maybe_unserialize( $value );
		}
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Unix timestamp from a date string.
	 *
	 * @param string $value Date.
	 * @return int
	 */
	private static function to_ts( $value ) {
		$value = (string) $value;
		if ( '' === $value ) {
			return 0;
		}
		$ts = strtotime( $value );
		return $ts ? (int) $ts : 0;
	}

	/**
	 * Human topic label.
	 *
	 * @param string $slug Topic slug.
	 * @return string
	 */
	public static function topic_label( $slug ) {
		$slug = sanitize_title( (string) $slug );
		if ( '' === $slug || 'untagged' === $slug ) {
			return __( 'Untagged', 'hidden-word-bible-lessons' );
		}
		return ucwords( str_replace( '-', ' ', $slug ) );
	}

	/**
	 * Format last-activity for the table.
	 *
	 * @param string $value Date string.
	 * @return string
	 */
	public static function format_activity( $value ) {
		$value = (string) $value;
		if ( '' === $value ) {
			return '—';
		}
		$ts = self::to_ts( $value );
		if ( ! $ts ) {
			return $value;
		}
		if ( function_exists( 'wp_date' ) ) {
			return wp_date( 'Y-m-d H:i', $ts );
		}
		return gmdate( 'Y-m-d H:i', $ts );
	}

	/**
	 * Human label for a signup source slug.
	 *
	 * @param string $source Source slug.
	 * @return string
	 */
	public static function source_label( $source ) {
		$source = sanitize_key( (string) $source );
		$labels = array(
			'google'    => __( 'Google', 'hidden-word-bible-lessons' ),
			'apple'     => __( 'Apple', 'hidden-word-bible-lessons' ),
			'companion' => __( 'Companion app', 'hidden-word-bible-lessons' ),
			'web'       => __( 'Email / web form', 'hidden-word-bible-lessons' ),
			'admin'     => __( 'Admin / other', 'hidden-word-bible-lessons' ),
		);
		return isset( $labels[ $source ] ) ? $labels[ $source ] : $source;
	}

	/**
	 * Progress label for a plan enrollment.
	 *
	 * @param array<string, mixed> $progress Normalized progress.
	 * @param int                  $length   Plan length.
	 * @return string
	 */
	public static function plan_progress_label( $progress, $length ) {
		$length = (int) $length;
		$done   = isset( $progress['completed_days'] ) && is_array( $progress['completed_days'] )
			? count( $progress['completed_days'] )
			: 0;
		if ( $length > 0 && self::plan_is_complete( $progress, $length ) ) {
			return __( 'Complete', 'hidden-word-bible-lessons' );
		}
		$current = isset( $progress['current_day'] ) ? (int) $progress['current_day'] : 0;
		if ( $length > 0 ) {
			return sprintf(
				/* translators: 1: current day, 2: plan length, 3: days completed */
				__( 'Day %1$d of %2$d (%3$d done)', 'hidden-word-bible-lessons' ),
				$current,
				$length,
				$done
			);
		}
		return sprintf(
			/* translators: %d: days completed */
			__( '%d days done', 'hidden-word-bible-lessons' ),
			$done
		);
	}

	/**
	 * Admin URL for a drill-through view.
	 *
	 * @param string               $view View slug.
	 * @param array<string, mixed> $args Extra query args.
	 * @return string
	 */
	public static function view_url( $view = '', $args = array() ) {
		$params = array(
			'post_type' => 'hwbl_lesson',
			'page'      => 'thw-analytics',
		);
		$view   = sanitize_key( (string) $view );
		if ( '' !== $view ) {
			$params['hwbl_view'] = $view;
		}
		foreach ( (array) $args as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key || '' === (string) $value ) {
				continue;
			}
			$params[ $key ] = $value;
		}
		return admin_url( 'edit.php?' . http_build_query( $params ) );
	}

	/**
	 * One KPI card.
	 *
	 * @param int|string $value Value.
	 * @param string     $label Label.
	 * @param string     $url   Optional drill-through URL.
	 */
	private static function stat_card( $value, $label, $url = '' ) {
		$inner = '<strong>' . esc_html( (string) $value ) . '</strong><span>' . esc_html( $label ) . '</span>';
		if ( $url ) {
			echo '<a class="hwbl-stat hwbl-stat-link" href="' . esc_url( $url ) . '">' . $inner . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
			return;
		}
		?>
		<div class="hwbl-stat">
			<strong><?php echo esc_html( (string) $value ); ?></strong>
			<span><?php echo esc_html( $label ); ?></span>
		</div>
		<?php
	}

	/**
	 * Simple bar table for a date => count map.
	 *
	 * @param array<string, int> $series Series.
	 */
	private static function render_bar_table( $series ) {
		$series = is_array( $series ) ? $series : array();
		$max    = 0;
		foreach ( $series as $n ) {
			if ( (int) $n > $max ) {
				$max = (int) $n;
			}
		}
		?>
		<table class="widefat striped" style="max-width: 640px; margin-bottom: 1.5em;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Period', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Signups', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Trend', 'hidden-word-bible-lessons' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $series ) : ?>
					<tr><td colspan="3"><?php esc_html_e( 'No signups in this window.', 'hidden-word-bible-lessons' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $series as $label => $count ) : ?>
						<?php
						$pct = $max > 0 ? (int) round( ( 100 * (int) $count ) / $max ) : 0;
						?>
						<tr>
							<td><?php echo esc_html( (string) $label ); ?></td>
							<td><?php echo esc_html( (string) (int) $count ); ?></td>
							<td><div class="hwbl-bar"><span style="width: <?php echo esc_attr( (string) $pct ); ?>%;"></span></div></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Admin styles for the dashboard.
	 */
	private static function render_styles() {
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;
		?>
		<style>
			.hwbl-stats { display: flex; flex-wrap: wrap; gap: 12px; margin: 0.75em 0 1.5em; }
			.hwbl-stat { background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; padding: 12px 16px; min-width: 120px; text-decoration: none; color: inherit; box-sizing: border-box; }
			.hwbl-stat-link:hover { border-color: #2271b1; box-shadow: 0 0 0 1px #2271b1; }
			.hwbl-stat strong { display: block; font-size: 24px; line-height: 1.2; color: #1d2327; }
			.hwbl-stat span { color: #50575e; }
			.hwbl-bar { height: 8px; background: #dcdcde; border-radius: 4px; overflow: hidden; min-width: 80px; }
			.hwbl-bar > span { display: block; height: 100%; background: #2271b1; }
			.hwbl-export-row { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 1.5em; }
		</style>
		<?php
	}
}
