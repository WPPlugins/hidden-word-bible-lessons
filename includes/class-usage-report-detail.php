<?php
/**
 * Admin drill-through: members, plan enrollments, and one-user activity.
 *
 * @package Hidden_Word_Bible_Lessons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class HWBL_Usage_Report_Detail
 */
class HWBL_Usage_Report_Detail {

	/**
	 * Whether a registration date is inside a named window.
	 *
	 * @param string $registered MySQL datetime.
	 * @param string $window     today|week|month|year or empty.
	 * @param string $today      Y-m-d UTC.
	 * @return bool
	 */
	public static function registered_in_window( $registered, $window, $today = '' ) {
		$window = sanitize_key( (string) $window );
		if ( '' === $window ) {
			return true;
		}
		$day = substr( (string) $registered, 0, 10 );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
			return false;
		}
		$today = $today ? substr( (string) $today, 0, 10 ) : gmdate( 'Y-m-d' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $today ) ) {
			$today = gmdate( 'Y-m-d' );
		}
		$today_ts = strtotime( $today . ' 00:00:00 UTC' );
		$day_ts   = strtotime( $day . ' 00:00:00 UTC' );
		if ( 'today' === $window ) {
			return $day === $today;
		}
		if ( 'week' === $window ) {
			return $day_ts >= $today_ts - ( 6 * DAY_IN_SECONDS );
		}
		if ( 'month' === $window ) {
			return $day_ts >= $today_ts - ( 29 * DAY_IN_SECONDS );
		}
		if ( 'year' === $window ) {
			return substr( $day, 0, 4 ) === substr( $today, 0, 4 );
		}
		return true;
	}

	/**
	 * Render a drill-through view.
	 *
	 * @param string $view View slug.
	 */
	public static function render( $view ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$view = sanitize_key( (string) $view );
		if ( class_exists( 'HWBL_Usage_Report' ) ) {
			HWBL_Usage_Report::render_admin_styles();
		}
		echo '<div class="wrap">';
		echo '<p><a href="' . esc_url( HWBL_Usage_Report::view_url() ) . '">&larr; ' . esc_html__( 'Back to Analytics', 'hidden-word-bible-lessons' ) . '</a></p>';

		if ( 'member' === $view ) {
			self::render_member();
		} elseif ( 'plan' === $view ) {
			self::render_plan();
		} elseif ( 'plans' === $view ) {
			self::render_plans();
		} else {
			self::render_members();
		}
		echo '</div>';
	}

	/**
	 * Member roster rows.
	 *
	 * @param array<string, string> $filters source, window, area, s.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_members( $filters = array() ) {
		$filters = is_array( $filters ) ? $filters : array();
		$source  = isset( $filters['source'] ) ? sanitize_key( (string) $filters['source'] ) : '';
		$window  = isset( $filters['window'] ) ? sanitize_key( (string) $filters['window'] ) : '';
		$area    = isset( $filters['area'] ) ? sanitize_key( (string) $filters['area'] ) : '';
		$search  = isset( $filters['s'] ) ? strtolower( trim( (string) $filters['s'] ) ) : '';
		$today   = gmdate( 'Y-m-d' );

		$users        = self::load_users();
		$enrollments  = self::load_enrollments();
		$srs          = self::load_srs_by_user();
		$flags        = self::load_flags( array_keys( $users ) );
		$by_user_plan = array();
		foreach ( $enrollments as $row ) {
			$uid = (int) $row['user_id'];
			if ( ! isset( $by_user_plan[ $uid ] ) ) {
				$by_user_plan[ $uid ] = array();
			}
			$by_user_plan[ $uid ][] = $row;
		}

		$out = array();
		foreach ( $users as $uid => $user ) {
			$f      = isset( $flags[ $uid ] ) ? $flags[ $uid ] : array();
			$src    = HWBL_Usage_Report::infer_source(
				isset( $f['source'] ) ? $f['source'] : '',
				! empty( $f['google'] ),
				! empty( $f['apple'] ),
				isset( $f['email'] ) ? $f['email'] : ''
			);
			$plans  = isset( $by_user_plan[ $uid ] ) ? $by_user_plan[ $uid ] : array();
			$mem    = isset( $srs[ $uid ] ) ? $srs[ $uid ] : array(
				'cards' => 0,
				'last'  => '',
				'streak'=> 0,
			);
			$comp   = self::companion_label( $f );
			$active = self::latest_activity(
				array(
					$mem['last'],
					self::latest_plan_activity( $plans ),
					isset( $f['companion_last'] ) ? $f['companion_last'] : '',
				)
			);
			$used   = ( count( $plans ) > 0 || (int) $mem['cards'] > 0 );

			if ( $source && $src !== $source ) {
				continue;
			}
			if ( ! self::registered_in_window( $user['registered'], $window, $today ) ) {
				continue;
			}
			if ( 'never' === $area && $used ) {
				continue;
			}
			if ( 'plans' === $area && ! $plans ) {
				continue;
			}
			if ( 'memorization' === $area && (int) $mem['cards'] < 1 ) {
				continue;
			}
			if ( 'companion' === $area && ! $comp ) {
				continue;
			}
			if ( $search ) {
				$hay = strtolower( $user['name'] . ' ' . $user['email'] . ' ' . $user['login'] );
				if ( false === strpos( $hay, $search ) ) {
					continue;
				}
			}

			$out[] = array(
				'id'            => $uid,
				'name'          => $user['name'],
				'email'         => $user['email'],
				'login'         => $user['login'],
				'registered'    => $user['registered'],
				'source'        => $src,
				'plans'         => $plans,
				'plan_count'    => count( $plans ),
				'cards'         => (int) $mem['cards'],
				'streak'        => (int) $mem['streak'],
				'companion'     => $comp,
				'last_activity' => $active,
			);
		}

		usort(
			$out,
			static function ( $a, $b ) {
				return strcmp( (string) $b['registered'], (string) $a['registered'] );
			}
		);

		return $out;
	}

	/**
	 * Plan enrollment rows (optionally filtered).
	 *
	 * @param array<string, mixed> $filters plan, topic, status, user.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_enrollments( $filters = array() ) {
		$filters = is_array( $filters ) ? $filters : array();
		$plan_id = isset( $filters['plan'] ) ? (int) $filters['plan'] : 0;
		$topic   = isset( $filters['topic'] ) ? sanitize_title( (string) $filters['topic'] ) : '';
		$status  = isset( $filters['status'] ) ? sanitize_key( (string) $filters['status'] ) : '';
		$user_id = isset( $filters['user'] ) ? (int) $filters['user'] : 0;

		$users       = self::load_users();
		$enrollments = self::load_enrollments();
		$out         = array();

		foreach ( $enrollments as $row ) {
			if ( $plan_id && (int) $row['plan_id'] !== $plan_id ) {
				continue;
			}
			if ( $user_id && (int) $row['user_id'] !== $user_id ) {
				continue;
			}
			if ( $topic && (string) $row['topic'] !== $topic ) {
				continue;
			}
			$complete = ! empty( $row['complete'] );
			if ( 'complete' === $status && ! $complete ) {
				continue;
			}
			if ( 'active' === $status && $complete ) {
				continue;
			}
			$uid  = (int) $row['user_id'];
			$user = isset( $users[ $uid ] ) ? $users[ $uid ] : array(
				'name'  => '#' . $uid,
				'email' => '',
				'login' => '',
			);
			$row['name']     = $user['name'];
			$row['email']    = $user['email'];
			$row['progress'] = HWBL_Usage_Report::plan_progress_label( $row['progress_raw'], (int) $row['length'] );
			$out[]           = $row;
		}

		usort(
			$out,
			static function ( $a, $b ) {
				return strcmp( (string) $b['last_advanced_at'], (string) $a['last_advanced_at'] );
			}
		);

		return $out;
	}

	/**
	 * Render members table.
	 */
	private static function render_members() {
		$filters = array(
			'source' => isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'window' => isset( $_GET['window'] ) ? sanitize_key( wp_unslash( $_GET['window'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'area'   => isset( $_GET['area'] ) ? sanitize_key( wp_unslash( $_GET['area'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			's'      => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);
		$rows = self::get_members( $filters );
		?>
		<h1><?php esc_html_e( 'Who signed up', 'hidden-word-bible-lessons' ); ?></h1>
		<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" style="margin: 1em 0;">
			<input type="hidden" name="post_type" value="hwbl_lesson" />
			<input type="hidden" name="page" value="thw-analytics" />
			<input type="hidden" name="hwbl_view" value="members" />
			<input type="search" name="s" value="<?php echo esc_attr( $filters['s'] ); ?>" placeholder="<?php esc_attr_e( 'Search name or email', 'hidden-word-bible-lessons' ); ?>" />
			<select name="source">
				<option value=""><?php esc_html_e( 'All sources', 'hidden-word-bible-lessons' ); ?></option>
				<?php foreach ( HWBL_Usage_Report::allowed_sources() as $src ) : ?>
					<option value="<?php echo esc_attr( $src ); ?>" <?php selected( $filters['source'], $src ); ?>><?php echo esc_html( HWBL_Usage_Report::source_label( $src ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="window">
				<option value=""><?php esc_html_e( 'Any signup date', 'hidden-word-bible-lessons' ); ?></option>
				<option value="today" <?php selected( $filters['window'], 'today' ); ?>><?php esc_html_e( 'Today', 'hidden-word-bible-lessons' ); ?></option>
				<option value="week" <?php selected( $filters['window'], 'week' ); ?>><?php esc_html_e( 'Last 7 days', 'hidden-word-bible-lessons' ); ?></option>
				<option value="month" <?php selected( $filters['window'], 'month' ); ?>><?php esc_html_e( 'Last 30 days', 'hidden-word-bible-lessons' ); ?></option>
				<option value="year" <?php selected( $filters['window'], 'year' ); ?>><?php esc_html_e( 'This year', 'hidden-word-bible-lessons' ); ?></option>
			</select>
			<select name="area">
				<option value=""><?php esc_html_e( 'Any activity', 'hidden-word-bible-lessons' ); ?></option>
				<option value="plans" <?php selected( $filters['area'], 'plans' ); ?>><?php esc_html_e( 'Reading plans', 'hidden-word-bible-lessons' ); ?></option>
				<option value="memorization" <?php selected( $filters['area'], 'memorization' ); ?>><?php esc_html_e( 'Memorization', 'hidden-word-bible-lessons' ); ?></option>
				<option value="companion" <?php selected( $filters['area'], 'companion' ); ?>><?php esc_html_e( 'Companion app', 'hidden-word-bible-lessons' ); ?></option>
				<option value="never" <?php selected( $filters['area'], 'never' ); ?>><?php esc_html_e( 'Never used a feature', 'hidden-word-bible-lessons' ); ?></option>
			</select>
			<?php submit_button( __( 'Filter', 'hidden-word-bible-lessons' ), 'secondary', '', false ); ?>
			<?php if ( class_exists( 'THW_Premium_Analytics' ) ) : ?>
				<a class="button" href="<?php echo esc_url( THW_Premium_Analytics::export_url( 'members' ) ); ?>"><?php esc_html_e( 'Export CSV', 'hidden-word-bible-lessons' ); ?></a>
			<?php endif; ?>
		</form>
		<p><?php echo esc_html( sprintf( /* translators: %d: member count */ _n( '%d member', '%d members', count( $rows ), 'hidden-word-bible-lessons' ), count( $rows ) ) ); ?></p>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Member', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Email', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Signed up', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Source', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Reading plans', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Memorization', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Companion', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Last activity', 'hidden-word-bible-lessons' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="8"><?php esc_html_e( 'No members match these filters.', 'hidden-word-bible-lessons' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td>
								<a href="<?php echo esc_url( HWBL_Usage_Report::view_url( 'member', array( 'user' => (int) $row['id'] ) ) ); ?>">
									<?php echo esc_html( $row['name'] ); ?>
								</a>
							</td>
							<td><?php echo esc_html( $row['email'] ); ?></td>
							<td><?php echo esc_html( HWBL_Usage_Report::format_activity( $row['registered'] ) ); ?></td>
							<td><?php echo esc_html( HWBL_Usage_Report::source_label( $row['source'] ) ); ?></td>
							<td><?php echo wp_kses_post( self::plans_cell( $row['plans'] ) ); ?></td>
							<td><?php echo esc_html( $row['cards'] ? (string) $row['cards'] . ' ' . __( 'cards', 'hidden-word-bible-lessons' ) : '—' ); ?></td>
							<td><?php echo esc_html( $row['companion'] ? $row['companion'] : '—' ); ?></td>
							<td><?php echo esc_html( HWBL_Usage_Report::format_activity( $row['last_activity'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * One member.
	 */
	private static function render_member() {
		$user_id = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$members = self::get_members();
		$member  = null;
		foreach ( $members as $row ) {
			if ( (int) $row['id'] === $user_id ) {
				$member = $row;
				break;
			}
		}
		if ( ! $member ) {
			echo '<h1>' . esc_html__( 'Member not found', 'hidden-word-bible-lessons' ) . '</h1>';
			return;
		}
		$enrollments = self::get_enrollments( array( 'user' => $user_id ) );
		$profile     = get_edit_user_link( $user_id );
		?>
		<h1><?php echo esc_html( $member['name'] ); ?></h1>
		<p>
			<?php echo esc_html( $member['email'] ); ?>
			&middot;
			<?php echo esc_html( sprintf( /* translators: %s: signup source */ __( 'Signed up via %s', 'hidden-word-bible-lessons' ), HWBL_Usage_Report::source_label( $member['source'] ) ) ); ?>
			&middot;
			<?php echo esc_html( HWBL_Usage_Report::format_activity( $member['registered'] ) ); ?>
			<?php if ( $profile ) : ?>
				&middot; <a href="<?php echo esc_url( $profile ); ?>"><?php esc_html_e( 'WordPress profile', 'hidden-word-bible-lessons' ); ?></a>
			<?php endif; ?>
		</p>
		<div class="hwbl-stats">
			<div class="hwbl-stat"><strong><?php echo esc_html( (string) $member['plan_count'] ); ?></strong><span><?php esc_html_e( 'Reading plans', 'hidden-word-bible-lessons' ); ?></span></div>
			<div class="hwbl-stat"><strong><?php echo esc_html( (string) $member['cards'] ); ?></strong><span><?php esc_html_e( 'Memorization cards', 'hidden-word-bible-lessons' ); ?></span></div>
			<div class="hwbl-stat"><strong><?php echo esc_html( (string) $member['streak'] ); ?></strong><span><?php esc_html_e( 'Streak', 'hidden-word-bible-lessons' ); ?></span></div>
			<div class="hwbl-stat"><strong><?php echo esc_html( $member['companion'] ? $member['companion'] : '—' ); ?></strong><span><?php esc_html_e( 'Companion', 'hidden-word-bible-lessons' ); ?></span></div>
		</div>
		<h2><?php esc_html_e( 'Reading plans', 'hidden-word-bible-lessons' ); ?></h2>
		<?php self::render_enrollment_table( $enrollments, false ); ?>
		<?php
	}

	/**
	 * One plan's members.
	 */
	private static function render_plan() {
		$plan_id = isset( $_GET['plan'] ) ? absint( $_GET['plan'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$rows    = self::get_enrollments( array( 'plan' => $plan_id ) );
		$title   = $rows ? (string) $rows[0]['title'] : ( $plan_id ? get_the_title( $plan_id ) : '' );
		?>
		<h1><?php echo esc_html( $title ? $title : __( 'Reading plan', 'hidden-word-bible-lessons' ) ); ?></h1>
		<p>
			<?php echo esc_html( sprintf( /* translators: %d: enrollment count */ _n( '%d member on this plan', '%d members on this plan', count( $rows ), 'hidden-word-bible-lessons' ), count( $rows ) ) ); ?>
			&middot;
			<?php if ( class_exists( 'THW_Premium_Analytics' ) ) : ?>
				<a href="<?php echo esc_url( THW_Premium_Analytics::export_url( 'enrollments' ) ); ?>"><?php esc_html_e( 'Export CSV', 'hidden-word-bible-lessons' ); ?></a>
			<?php endif; ?>
		</p>
		<?php self::render_enrollment_table( $rows, true ); ?>
		<?php
	}

	/**
	 * All enrollments.
	 */
	private static function render_plans() {
		$filters = array(
			'topic'  => isset( $_GET['topic'] ) ? sanitize_title( wp_unslash( $_GET['topic'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'status' => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);
		$rows = self::get_enrollments( $filters );
		?>
		<h1><?php esc_html_e( 'Who is on each reading plan', 'hidden-word-bible-lessons' ); ?></h1>
		<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" style="margin: 1em 0;">
			<input type="hidden" name="post_type" value="hwbl_lesson" />
			<input type="hidden" name="page" value="thw-analytics" />
			<input type="hidden" name="hwbl_view" value="plans" />
			<input type="text" name="topic" value="<?php echo esc_attr( $filters['topic'] ); ?>" placeholder="<?php esc_attr_e( 'Topic slug', 'hidden-word-bible-lessons' ); ?>" />
			<select name="status">
				<option value=""><?php esc_html_e( 'Any status', 'hidden-word-bible-lessons' ); ?></option>
				<option value="active" <?php selected( $filters['status'], 'active' ); ?>><?php esc_html_e( 'In progress', 'hidden-word-bible-lessons' ); ?></option>
				<option value="complete" <?php selected( $filters['status'], 'complete' ); ?>><?php esc_html_e( 'Complete', 'hidden-word-bible-lessons' ); ?></option>
			</select>
			<?php submit_button( __( 'Filter', 'hidden-word-bible-lessons' ), 'secondary', '', false ); ?>
			<?php if ( class_exists( 'THW_Premium_Analytics' ) ) : ?>
				<a class="button" href="<?php echo esc_url( THW_Premium_Analytics::export_url( 'enrollments' ) ); ?>"><?php esc_html_e( 'Export CSV', 'hidden-word-bible-lessons' ); ?></a>
			<?php endif; ?>
		</form>
		<p><?php echo esc_html( sprintf( /* translators: %d: enrollment count */ _n( '%d enrollment', '%d enrollments', count( $rows ), 'hidden-word-bible-lessons' ), count( $rows ) ) ); ?></p>
		<?php self::render_enrollment_table( $rows, true ); ?>
		<?php
	}

	/**
	 * Shared enrollment table.
	 *
	 * @param array<int, array<string, mixed>> $rows         Rows.
	 * @param bool                             $show_member  Show member column.
	 */
	private static function render_enrollment_table( $rows, $show_member ) {
		$cols = $show_member ? 7 : 5;
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<?php if ( $show_member ) : ?>
						<th><?php esc_html_e( 'Member', 'hidden-word-bible-lessons' ); ?></th>
						<th><?php esc_html_e( 'Email', 'hidden-word-bible-lessons' ); ?></th>
					<?php endif; ?>
					<th><?php esc_html_e( 'Plan', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Topic', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Progress', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Started', 'hidden-word-bible-lessons' ); ?></th>
					<th><?php esc_html_e( 'Last activity', 'hidden-word-bible-lessons' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="<?php echo esc_attr( (string) $cols ); ?>"><?php esc_html_e( 'No reading-plan activity yet.', 'hidden-word-bible-lessons' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<?php if ( $show_member ) : ?>
								<td><a href="<?php echo esc_url( HWBL_Usage_Report::view_url( 'member', array( 'user' => (int) $row['user_id'] ) ) ); ?>"><?php echo esc_html( (string) $row['name'] ); ?></a></td>
								<td><?php echo esc_html( (string) $row['email'] ); ?></td>
							<?php endif; ?>
							<td><a href="<?php echo esc_url( HWBL_Usage_Report::view_url( 'plan', array( 'plan' => (int) $row['plan_id'] ) ) ); ?>"><?php echo esc_html( (string) $row['title'] ); ?></a></td>
							<td><?php echo esc_html( HWBL_Usage_Report::topic_label( (string) $row['topic'] ) ); ?></td>
							<td><?php echo esc_html( (string) $row['progress'] ); ?></td>
							<td><?php echo esc_html( HWBL_Usage_Report::format_activity( $row['started_at'] ) ); ?></td>
							<td><?php echo esc_html( HWBL_Usage_Report::format_activity( $row['last_advanced_at'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Compact plan list for the members table.
	 *
	 * @param array<int, array<string, mixed>> $plans Plans.
	 * @return string
	 */
	private static function plans_cell( $plans ) {
		if ( ! $plans ) {
			return '—';
		}
		$parts = array();
		foreach ( array_slice( $plans, 0, 3 ) as $plan ) {
			$url     = HWBL_Usage_Report::view_url( 'plan', array( 'plan' => (int) $plan['plan_id'] ) );
			$parts[] = '<a href="' . esc_url( $url ) . '">' . esc_html( (string) $plan['title'] ) . '</a>';
		}
		if ( count( $plans ) > 3 ) {
			$parts[] = esc_html( sprintf( /* translators: %d: extra plan count */ __( '+%d more', 'hidden-word-bible-lessons' ), count( $plans ) - 3 ) );
		}
		return implode( '<br />', $parts );
	}

	/**
	 * All WP users (id => identity).
	 *
	 * @return array<int, array{name:string,email:string,login:string,registered:string}>
	 */
	private static function load_users() {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT ID, user_email, user_login, display_name, user_registered FROM {$wpdb->users}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$name = trim( (string) $row->display_name );
			if ( '' === $name ) {
				$name = (string) $row->user_login;
			}
			$out[ (int) $row->ID ] = array(
				'name'       => $name,
				'email'      => (string) $row->user_email,
				'login'      => (string) $row->user_login,
				'registered' => (string) $row->user_registered,
			);
		}
		return $out;
	}

	/**
	 * Started plan enrollments.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function load_enrollments() {
		global $wpdb;
		$like = $wpdb->esc_like( '_hwbl_plan_progress_' ) . '%';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = is_array( $rows ) ? $rows : array();
		$parsed = array();
		$ids    = array();
		foreach ( $rows as $row ) {
			$plan_id = (int) str_replace( '_hwbl_plan_progress_', '', (string) $row->meta_key );
			if ( $plan_id < 1 ) {
				continue;
			}
			$progress = HWBL_Usage_Report::normalize_plan_progress( $row->meta_value );
			if ( ! $progress['started'] ) {
				continue;
			}
			$ids[ $plan_id ] = true;
			$parsed[]        = array(
				'user_id'  => (int) $row->user_id,
				'plan_id'  => $plan_id,
				'progress' => $progress,
			);
		}

		$meta = self::load_plan_meta( array_keys( $ids ) );
		$out  = array();
		foreach ( $parsed as $row ) {
			$info = isset( $meta[ $row['plan_id'] ] ) ? $meta[ $row['plan_id'] ] : array(
				'title'  => '#' . $row['plan_id'],
				'topic'  => '',
				'length' => 0,
			);
			$out[] = array(
				'user_id'           => $row['user_id'],
				'plan_id'           => $row['plan_id'],
				'title'             => $info['title'],
				'topic'             => $info['topic'],
				'length'            => (int) $info['length'],
				'started_at'        => $row['progress']['started_at'],
				'last_advanced_at'  => $row['progress']['last_advanced_at'],
				'complete'          => HWBL_Usage_Report::plan_is_complete( $row['progress'], (int) $info['length'] ),
				'progress_raw'      => $row['progress'],
			);
		}
		return $out;
	}

	/**
	 * Plan title / topic / length.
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
		foreach ( is_array( $posts ) ? $posts : array() as $post ) {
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
		foreach ( is_array( $meta ) ? $meta : array() as $row ) {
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
	 * SRS card counts / last review / streak.
	 *
	 * @return array<int, array{cards:int,last:string,streak:int}>
	 */
	private static function load_srs_by_user() {
		global $wpdb;
		$out  = array();
		$rows = $wpdb->get_results( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = 'hwbl_srs_progress'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$cards = self::maybe_array( $row->meta_value );
			$last  = '';
			foreach ( $cards as $card ) {
				if ( ! is_array( $card ) || empty( $card['last_review'] ) ) {
					continue;
				}
				$review = (string) $card['last_review'];
				if ( $review > $last ) {
					$last = $review;
				}
			}
			$out[ (int) $row->user_id ] = array(
				'cards'  => count( $cards ),
				'last'   => $last,
				'streak' => 0,
			);
		}
		$streaks = $wpdb->get_results( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = 'hwbl_streak'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( is_array( $streaks ) ? $streaks : array() as $row ) {
			$data = self::maybe_array( $row->meta_value );
			$uid  = (int) $row->user_id;
			if ( ! isset( $out[ $uid ] ) ) {
				$out[ $uid ] = array(
					'cards'  => 0,
					'last'   => '',
					'streak' => 0,
				);
			}
			$out[ $uid ]['streak'] = isset( $data['current'] ) ? (int) $data['current'] : 0;
		}
		return $out;
	}

	/**
	 * Signup / companion flags.
	 *
	 * @param int[] $user_ids User IDs.
	 * @return array<int, array<string, mixed>>
	 */
	private static function load_flags( $user_ids ) {
		global $wpdb;
		$flags = array();
		if ( ! $user_ids ) {
			return $flags;
		}
		$keys = array(
			HWBL_Usage_Report::META_SIGNUP_SOURCE,
			'_hwbl_google_sub',
			'_hwbl_apple_sub',
			'_hwbl_email_verified',
			'_hwbl_expo_push_tokens',
			'_application_passwords',
		);
		$in  = implode( ',', array_map( 'absint', $user_ids ) );
		$ph  = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$sql = "SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE user_id IN ({$in}) AND meta_key IN ({$ph})";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $keys ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$name = class_exists( 'HWBL_App_Connect' ) ? HWBL_App_Connect::APP_PASSWORD_NAME : 'Hidden Word Companion';

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$uid = (int) $row->user_id;
			if ( ! isset( $flags[ $uid ] ) ) {
				$flags[ $uid ] = array(
					'source'         => '',
					'google'         => false,
					'apple'          => false,
					'email'          => '',
					'companion'      => false,
					'platforms'      => array(),
					'companion_last' => '',
				);
			}
			switch ( (string) $row->meta_key ) {
				case HWBL_Usage_Report::META_SIGNUP_SOURCE:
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
					$tokens = self::maybe_array( $row->meta_value );
					foreach ( $tokens as $token ) {
						if ( ! is_array( $token ) ) {
							continue;
						}
						$flags[ $uid ]['companion'] = true;
						if ( ! empty( $token['platform'] ) ) {
							$flags[ $uid ]['platforms'][ (string) $token['platform'] ] = true;
						}
						if ( ! empty( $token['updated'] ) ) {
							$updated = gmdate( 'c', (int) $token['updated'] );
							if ( $updated > $flags[ $uid ]['companion_last'] ) {
								$flags[ $uid ]['companion_last'] = $updated;
							}
						}
					}
					break;
				case '_application_passwords':
					$passes = self::maybe_array( $row->meta_value );
					foreach ( $passes as $pass ) {
						if ( is_array( $pass ) && isset( $pass['name'] ) && 0 === strcasecmp( (string) $pass['name'], $name ) ) {
							$flags[ $uid ]['companion'] = true;
						}
					}
					break;
			}
		}
		return $flags;
	}

	/**
	 * Companion platform label.
	 *
	 * @param array<string, mixed> $flags Flags.
	 * @return string
	 */
	private static function companion_label( $flags ) {
		if ( empty( $flags['companion'] ) ) {
			return '';
		}
		$plats = isset( $flags['platforms'] ) && is_array( $flags['platforms'] ) ? array_keys( $flags['platforms'] ) : array();
		if ( $plats ) {
			return implode( ' / ', $plats );
		}
		return __( 'Connected', 'hidden-word-bible-lessons' );
	}

	/**
	 * Latest last_advanced_at from enrollments.
	 *
	 * @param array<int, array<string, mixed>> $plans Plans.
	 * @return string
	 */
	private static function latest_plan_activity( $plans ) {
		$last = '';
		foreach ( $plans as $plan ) {
			$at = isset( $plan['last_advanced_at'] ) ? (string) $plan['last_advanced_at'] : '';
			if ( $at > $last ) {
				$last = $at;
			}
		}
		return $last;
	}

	/**
	 * Latest of several date strings.
	 *
	 * @param string[] $values Dates.
	 * @return string
	 */
	private static function latest_activity( $values ) {
		$last = '';
		foreach ( (array) $values as $value ) {
			$value = (string) $value;
			if ( '' !== $value && $value > $last ) {
				$last = $value;
			}
		}
		return $last;
	}

	/**
	 * Unserialize meta to an array.
	 *
	 * @param mixed $value Raw.
	 * @return array<string, mixed>
	 */
	private static function maybe_array( $value ) {
		if ( is_array( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) && function_exists( 'maybe_unserialize' ) ) {
			$value = maybe_unserialize( $value );
		}
		return is_array( $value ) ? $value : array();
	}
}
