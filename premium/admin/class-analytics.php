<?php
/**
 * Admin analytics dashboard.
 *
 * @package The_Hidden_Word_Premium
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Legacy thw_/THW_ identifiers retained for shortcode/option backward compatibility.
/**
 * Class THW_Premium_Analytics
 */
class THW_Premium_Analytics {

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_thw_export_analytics_csv', array( __CLASS__, 'export_csv' ) );
	}

	/**
	 * Add analytics submenu.
	 */
	public static function add_menu() {
		add_submenu_page(
			'edit.php?post_type=hwbl_lesson',
			__( 'Analytics', 'hidden-word-bible-lessons' ),
			__( 'Analytics', 'hidden-word-bible-lessons' ),
			'manage_options',
			'thw-analytics',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Aggregate lesson completion counts.
	 *
	 * @return array<int, int> lesson_id => count
	 */
	public static function get_lesson_completion_counts() {
		$counts = array();
		$users  = get_users( array( 'fields' => 'ID' ) );

		foreach ( $users as $user_id ) {
			$progress = THW_Premium_Progress::get_user_progress( (int) $user_id );
			foreach ( array_keys( $progress ) as $lesson_id ) {
				$lesson_id = (int) $lesson_id;
				if ( ! isset( $counts[ $lesson_id ] ) ) {
					$counts[ $lesson_id ] = 0;
				}
				++$counts[ $lesson_id ];
			}
		}

		arsort( $counts );
		return $counts;
	}

	/**
	 * Count users with memorization activity in the last N days.
	 *
	 * @param int $days Days to look back.
	 * @return int
	 */
	public static function get_active_users_count( $days = 30 ) {
		$cutoff = strtotime( '-' . absint( $days ) . ' days' );
		$active = 0;

		foreach ( get_users( array( 'fields' => 'ID' ) ) as $user_id ) {
			$last = THW_Premium_Progress::get_last_activity_date( (int) $user_id );
			if ( $last && strtotime( $last ) >= $cutoff ) {
				++$active;
			}
		}

		return $active;
	}

	/**
	 * Cohort completion summary for analytics.
	 *
	 * @return array<int, array{title: string, members: int, completions: int}>
	 */
	public static function get_cohort_summaries() {
		$query = new WP_Query(
			array(
				'post_type'      => 'thw_cohort',
				'posts_per_page' => -1,
				'post_status'    => 'publish',
			)
		);

		$summaries = array();
		foreach ( $query->posts as $post ) {
			$members = THW_Premium_Cohort::get_member_user_ids( $post->ID );
			$track   = THW_Premium_Cohort::get_cohort_track( $post->ID );
			$done    = 0;

			foreach ( $members as $user_id ) {
				foreach ( $track as $lesson_id ) {
					if ( THW_Premium_Progress::is_memorized( $user_id, (int) $lesson_id ) ) {
						++$done;
					}
				}
			}

			$summaries[ $post->ID ] = array(
				'title'       => $post->post_title,
				'members'     => count( $members ),
				'completions' => $done,
			);
		}

		return $summaries;
	}

	/**
	 * Nonced export URL.
	 *
	 * @param string $report Report slug.
	 * @return string
	 */
	public static function export_url( $report = 'all' ) {
		$report = sanitize_key( (string) $report );
		return wp_nonce_url(
			admin_url( 'admin-post.php?action=thw_export_analytics_csv&report=' . rawurlencode( $report ) ),
			'thw_export_analytics_csv'
		);
	}

	/**
	 * Render analytics page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$view = isset( $_GET['hwbl_view'] ) ? sanitize_key( wp_unslash( $_GET['hwbl_view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $view && class_exists( 'HWBL_Usage_Report_Detail' ) ) {
			HWBL_Usage_Report_Detail::render( $view );
			return;
		}

		$usage = class_exists( 'HWBL_Usage_Report' ) ? HWBL_Usage_Report::get_summary() : array();
		$total = isset( $usage['other']['total_users'] ) ? (int) $usage['other']['total_users'] : 0;
		if ( $total < 1 ) {
			$total = count( get_users( array( 'fields' => 'ID' ) ) );
		}
		$active = isset( $usage['memorization']['reviewed_30'] ) ? (int) $usage['memorization']['reviewed_30'] : self::get_active_users_count( 30 );

		$cache_key = 'hwbl_analytics_lessons_' . wp_date( 'Y-m-d-H' );
		$lessons   = get_transient( $cache_key );
		if ( ! is_array( $lessons ) ) {
			$lessons = array(
				'counts'  => self::get_lesson_completion_counts(),
				'cohorts' => self::get_cohort_summaries(),
			);
			set_transient( $cache_key, $lessons, 5 * MINUTE_IN_SECONDS );
		}

		$counts  = isset( $lessons['counts'] ) ? $lessons['counts'] : array();
		$cohorts = isset( $lessons['cohorts'] ) ? $lessons['cohorts'] : array();
		?>
		<div class="wrap">
			<?php
			if ( class_exists( 'HWBL_Usage_Report' ) ) {
				HWBL_Usage_Report::render_admin_styles();
			}
			?>
			<h1><?php esc_html_e( 'Usage Analytics', 'hidden-word-bible-lessons' ); ?></h1>
			<p><?php
			echo esc_html(
				sprintf(
					/* translators: 1: total users, 2: memorization-active users in last 30 days */
					__( '%1$d members. %2$d reviewed memorization in the last 30 days.', 'hidden-word-bible-lessons' ),
					$total,
					$active
				)
			);
			?></p>
			<p class="hwbl-export-row">
				<a class="button button-primary" href="<?php echo esc_url( self::export_url( 'all' ) ); ?>"><?php esc_html_e( 'Export all CSV', 'hidden-word-bible-lessons' ); ?></a>
				<a class="button" href="<?php echo esc_url( self::export_url( 'signups' ) ); ?>"><?php esc_html_e( 'Signups', 'hidden-word-bible-lessons' ); ?></a>
				<a class="button" href="<?php echo esc_url( self::export_url( 'plans' ) ); ?>"><?php esc_html_e( 'Plans', 'hidden-word-bible-lessons' ); ?></a>
				<a class="button" href="<?php echo esc_url( self::export_url( 'areas' ) ); ?>"><?php esc_html_e( 'Areas', 'hidden-word-bible-lessons' ); ?></a>
				<a class="button" href="<?php echo esc_url( self::export_url( 'lessons' ) ); ?>"><?php esc_html_e( 'Lesson completions', 'hidden-word-bible-lessons' ); ?></a>
				<a class="button" href="<?php echo esc_url( self::export_url( 'members' ) ); ?>"><?php esc_html_e( 'Members', 'hidden-word-bible-lessons' ); ?></a>
				<a class="button" href="<?php echo esc_url( self::export_url( 'enrollments' ) ); ?>"><?php esc_html_e( 'Plan enrollments', 'hidden-word-bible-lessons' ); ?></a>
			</p>

			<?php
			if ( class_exists( 'HWBL_Usage_Report' ) ) {
				HWBL_Usage_Report::render_admin_sections( $usage );
			}
			?>

			<?php if ( ! empty( $cohorts ) ) : ?>
				<h2><?php esc_html_e( 'Cohort comparison', 'hidden-word-bible-lessons' ); ?></h2>
				<table class="widefat striped" style="margin-bottom: 2em;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Cohort', 'hidden-word-bible-lessons' ); ?></th>
							<th><?php esc_html_e( 'Members', 'hidden-word-bible-lessons' ); ?></th>
							<th><?php esc_html_e( 'Track completions', 'hidden-word-bible-lessons' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $cohorts as $cohort ) : ?>
							<tr>
								<td><?php echo esc_html( $cohort['title'] ); ?></td>
								<td><?php echo esc_html( (string) $cohort['members'] ); ?></td>
								<td><?php echo esc_html( (string) $cohort['completions'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Lesson completions', 'hidden-word-bible-lessons' ); ?></h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Lesson', 'hidden-word-bible-lessons' ); ?></th>
						<th><?php esc_html_e( 'Completions', 'hidden-word-bible-lessons' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $counts ) ) : ?>
						<tr><td colspan="2"><?php esc_html_e( 'No memorization data yet.', 'hidden-word-bible-lessons' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $counts as $lesson_id => $count ) : ?>
							<tr>
								<td><?php echo esc_html( get_the_title( $lesson_id ) ); ?></td>
								<td><?php echo esc_html( (string) $count ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Export analytics CSV.
	 */
	public static function export_csv() {
		check_admin_referer( 'thw_export_analytics_csv' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'hidden-word-bible-lessons' ) );
		}

		$report = isset( $_GET['report'] ) ? sanitize_key( wp_unslash( $_GET['report'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $report, array( 'all', 'signups', 'plans', 'areas', 'lessons', 'members', 'enrollments' ), true ) ) {
			$report = 'all';
		}

		$usage   = class_exists( 'HWBL_Usage_Report' ) ? HWBL_Usage_Report::get_summary() : array();
		$counts  = self::get_lesson_completion_counts();
		$filename = 'thw-analytics-' . $report . '.csv';

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		if ( 'all' === $report || 'signups' === $report ) {
			echo esc_html( self::to_csv_line( array( 'section', 'period', 'signups' ) ) );
			$by_day = isset( $usage['signups']['by_day'] ) && is_array( $usage['signups']['by_day'] ) ? $usage['signups']['by_day'] : array();
			foreach ( $by_day as $day => $n ) {
				echo esc_html( self::to_csv_line( array( 'signups_day', (string) $day, (string) (int) $n ) ) );
			}
			$by_month = isset( $usage['signups']['by_month'] ) && is_array( $usage['signups']['by_month'] ) ? $usage['signups']['by_month'] : array();
			foreach ( $by_month as $month => $n ) {
				echo esc_html( self::to_csv_line( array( 'signups_month', (string) $month, (string) (int) $n ) ) );
			}
			$sources = isset( $usage['sources'] ) && is_array( $usage['sources'] ) ? $usage['sources'] : array();
			foreach ( $sources as $source => $n ) {
				echo esc_html( self::to_csv_line( array( 'signup_source', (string) $source, (string) (int) $n ) ) );
			}
		}

		if ( 'all' === $report || 'plans' === $report ) {
			echo esc_html( self::to_csv_line( array( 'section', 'title', 'topic', 'starts', 'completions', 'rate' ) ) );
			$top = isset( $usage['plans']['top'] ) && is_array( $usage['plans']['top'] ) ? $usage['plans']['top'] : array();
			foreach ( $top as $row ) {
				echo esc_html(
					self::to_csv_line(
						array(
							'plan',
							(string) ( $row['title'] ?? '' ),
							(string) ( $row['topic'] ?? '' ),
							(string) (int) ( $row['starts'] ?? 0 ),
							(string) (int) ( $row['completions'] ?? 0 ),
							(string) ( $row['rate'] ?? '' ),
						)
					)
				);
			}
		}

		if ( 'all' === $report || 'areas' === $report ) {
			echo esc_html( self::to_csv_line( array( 'section', 'area', 'users', 'last_activity' ) ) );
			$areas = isset( $usage['areas'] ) && is_array( $usage['areas'] ) ? $usage['areas'] : array();
			foreach ( $areas as $area ) {
				echo esc_html(
					self::to_csv_line(
						array(
							'area',
							(string) ( $area['label'] ?? '' ),
							(string) (int) ( $area['users'] ?? 0 ),
							(string) ( $area['last_activity'] ?? '' ),
						)
					)
				);
			}
		}

		if ( ( 'all' === $report || 'members' === $report ) && class_exists( 'HWBL_Usage_Report_Detail' ) ) {
			echo esc_html( self::to_csv_line( array( 'section', 'user_id', 'name', 'email', 'registered', 'source', 'plans', 'cards', 'companion', 'last_activity' ) ) );
			foreach ( HWBL_Usage_Report_Detail::get_members() as $row ) {
				$plan_titles = array();
				foreach ( $row['plans'] as $plan ) {
					$plan_titles[] = (string) $plan['title'];
				}
				echo esc_html(
					self::to_csv_line(
						array(
							'member',
							(string) (int) $row['id'],
							(string) $row['name'],
							(string) $row['email'],
							(string) $row['registered'],
							(string) $row['source'],
							implode( ' | ', $plan_titles ),
							(string) (int) $row['cards'],
							(string) $row['companion'],
							(string) $row['last_activity'],
						)
					)
				);
			}
		}

		if ( ( 'all' === $report || 'enrollments' === $report ) && class_exists( 'HWBL_Usage_Report_Detail' ) ) {
			echo esc_html( self::to_csv_line( array( 'section', 'user_id', 'name', 'email', 'plan', 'topic', 'progress', 'started', 'last_activity' ) ) );
			foreach ( HWBL_Usage_Report_Detail::get_enrollments() as $row ) {
				echo esc_html(
					self::to_csv_line(
						array(
							'enrollment',
							(string) (int) $row['user_id'],
							(string) $row['name'],
							(string) $row['email'],
							(string) $row['title'],
							(string) $row['topic'],
							(string) $row['progress'],
							(string) $row['started_at'],
							(string) $row['last_advanced_at'],
						)
					)
				);
			}
		}

		if ( 'all' === $report || 'lessons' === $report ) {
			echo esc_html( self::to_csv_line( array( 'section', 'lesson_id', 'title', 'completions' ) ) );
			foreach ( $counts as $lesson_id => $count ) {
				echo esc_html(
					self::to_csv_line(
						array(
							'lesson',
							(string) absint( $lesson_id ),
							(string) get_the_title( $lesson_id ),
							(string) absint( $count ),
						)
					)
				);
			}
		}
		exit;
	}

	/**
	 * Format one CSV row without fopen/fclose (Plugin Check AlternativeFunctions).
	 *
	 * Strips commas/quotes/newlines so the line can be late-escaped with esc_html()
	 * without turning CSV delimiters into HTML entities.
	 *
	 * @param array<int, scalar> $fields Row values.
	 * @return string
	 */
	private static function to_csv_line( $fields ) {
		$cells = array();
		foreach ( $fields as $field ) {
			$cells[] = preg_replace( '/[\r\n,"]+/', ' ', (string) $field );
		}
		return implode( ',', $cells ) . "\n";
	}
}
