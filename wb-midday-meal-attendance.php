<?php
/**
 * Plugin Name: West Bengal Mid Day Meal Attendance
 * Description: Track daily Mid Day Meal attendance for Class V-VIII with daily and monthly reports.
 * Version: 1.0
 * Author: WP Developer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// 1. DATABASE TABLE CREATION ON ACTIVATION
register_activation_hook( __FILE__, 'wb_mdm_create_db' );
function wb_mdm_create_db() {
	global $wpdb;
	$table_name      = $wpdb->prefix . 'wb_midday_meal_attendance';
	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE $table_name (
		id mediumint(9) NOT NULL AUTO_INCREMENT,
		date date NOT NULL,
		class varchar(10) NOT NULL,
		section varchar(10) NOT NULL,
		students int NOT NULL,
		created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
		PRIMARY KEY  (id)
	) $charset_collate;";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}

// 2. ENQUEUE STYLES
add_action( 'wp_enqueue_scripts', 'wb_mdm_enqueue_assets' );
function wb_mdm_enqueue_assets() {
	wp_enqueue_style( 'wb-mdm-style', plugins_url( 'css/style.css', __FILE__ ), array(), '1.0' );
}

// 3. FORM PROCESSING (Logic for Latest Entry Wins)
add_action( 'init', 'wb_mdm_handle_form_submission' );
function wb_mdm_handle_form_submission() {
	if ( isset( $_POST['wb_mdm_submit'] ) && isset( $_POST['wb_mdm_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wb_mdm_nonce'] ) ), 'wb_mdm_save_attendance' ) ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'wb_midday_meal_attendance';

		$date     = current_time( 'Y-m-d' );
		$class    = isset( $_POST['class'] ) ? sanitize_text_field( wp_unslash( $_POST['class'] ) ) : '';
		$section  = isset( $_POST['section'] ) ? sanitize_text_field( wp_unslash( $_POST['section'] ) ) : '';
		$students = isset( $_POST['students'] ) ? intval( $_POST['students'] ) : 0;

		$wpdb->insert(
			$table_name,
			array(
				'date'       => $date,
				'class'      => $class,
				'section'    => $section,
				'students'   => $students,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%d', '%s' )
		);

		wp_safe_redirect( add_query_arg( 'status', 'success', home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) );
		exit;
	}

	// Export Logic.
	if ( isset( $_GET['wb_mdm_export'] ) && isset( $_GET['month'] ) ) {
		$month = sanitize_text_field( wp_unslash( $_GET['month'] ) );
		wb_mdm_export_csv( $month );
	}
}

// 4. SHORTCODE [wb_midday_meal_attendance]
add_shortcode( 'wb_midday_meal_attendance', 'wb_mdm_display_dashboard' );
function wb_mdm_display_dashboard() {
	ob_start();
	?>
	<div class="wb-mdm-container">
		<h1>West Bengal Mid Day Meal Attendance</h1>

		<?php if ( isset( $_GET['status'] ) && 'success' === $_GET['status'] ) : ?>
			<div class="wb-mdm-alert success">Attendance submitted successfully!</div>
		<?php endif; ?>

		<div class="wb-mdm-card">
			<h2>New Entry</h2>
			<form method="post" action="">
				<?php wp_nonce_field( 'wb_mdm_save_attendance', 'wb_mdm_nonce' ); ?>
				<div class="wb-mdm-row">
					<div class="wb-mdm-col">
						<label>Select Class</label>
						<select name="class" required>
							<option value="V">V</option>
							<option value="VI">VI</option>
							<option value="VII">VII</option>
							<option value="VIII">VIII</option>
						</select>
					</div>
					<div class="wb-mdm-col">
						<label>Select Section</label>
						<select name="section" required>
							<option value="A">A</option>
							<option value="B">B</option>
							<option value="C">C</option>
							<option value="D">D</option>
						</select>
					</div>
				</div>
				<div class="wb-mdm-row">
					<div class="wb-mdm-col">
						<label>Number of Students Present</label>
						<input type="number" name="students" min="0" required placeholder="Ex: 45">
					</div>
				</div>
				<button type="submit" name="wb_mdm_submit" class="wb-mdm-btn">Submit Attendance</button>
			</form>
		</div>

		<hr>

		<div class="wb-mdm-card">
			<h2>Present Day Report (<?php echo esc_html( date_i18n( 'd-m-Y' ) ); ?>)</h2>
			<div class="table-responsive">
				<table class="wb-mdm-table">
					<thead>
						<tr>
							<th>Class</th>
							<th>A</th>
							<th>B</th>
							<th>C</th>
							<th>D</th>
							<th>Total</th>
						</tr>
					</thead>
					<tbody>
						<?php echo wp_kses_post( wb_mdm_get_today_report() ); ?>
					</tbody>
				</table>
			</div>
		</div>

		<hr>

		<div class="wb-mdm-card">
			<h2>Monthly Report</h2>
			<form method="get" action="" class="filter-form">
				<select name="report_month">
					<?php
					for ( $m = 1; $m <= 12; $m++ ) {
						$month    = date_i18n( 'F', mktime( 0, 0, 0, $m, 1 ) );
						$val      = date_i18n( 'm', mktime( 0, 0, 0, $m, 1 ) );
						$selected = ( isset( $_GET['report_month'] ) && $_GET['report_month'] === $val ) ? 'selected' : '';
						echo "<option value='$val' $selected>$month</option>";
					}
					?>
				</select>
				<button type="submit" class="wb-mdm-btn secondary">View Report</button>
				<?php if ( isset( $_GET['report_month'] ) ) : ?>
					<a href="?wb_mdm_export=1&month=<?php echo esc_attr( $_GET['report_month'] ); ?>" class="wb-mdm-btn export">Download Excel</a>
					<button type="button" onclick="window.print()" class="wb-mdm-btn pdf">Print PDF</button>
				<?php endif; ?>
			</form>

			<?php if ( isset( $_GET['report_month'] ) ) : ?>
				<div class="table-responsive">
					<table class="wb-mdm-table">
						<thead>
							<tr>
								<th>Date</th>
								<th>Class</th>
								<th>A</th>
								<th>B</th>
								<th>C</th>
								<th>D</th>
								<th>Total</th>
							</tr>
						</thead>
						<tbody>
							<?php echo wp_kses_post( wb_mdm_get_monthly_report( sanitize_text_field( wp_unslash( $_GET['report_month'] ) ) ) ); ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

// 5. HELPER: GET LATEST DATA QUERY
function wb_mdm_get_base_query( $where_clause, $where_args = array() ) {
	global $wpdb;
	$table = $wpdb->prefix . 'wb_midday_meal_attendance';

	$sql = "SELECT * FROM $table t1
			WHERE id = (
				SELECT MAX(id) FROM $table t2
				WHERE t1.date = t2.date
				AND t1.class = t2.class
				AND t1.section = t2.section
			)
			AND $where_clause
			ORDER BY date DESC, class ASC";

	if ( ! empty( $where_args ) ) {
		return $wpdb->prepare( $sql, $where_args );
	}

	return $sql;
}

// 6. TODAY'S REPORT LOGIC
function wb_mdm_get_today_report() {
	global $wpdb;
	$today   = current_time( 'Y-m-d' );
	$query   = wb_mdm_get_base_query( 'date = %s', array( $today ) );
	$results = $wpdb->get_results( $query );

	$data     = array();
	$classes  = array( 'V', 'VI', 'VII', 'VIII' );
	$sections = array( 'A', 'B', 'C', 'D' );
	$output   = '';

	foreach ( $results as $row ) {
		$data[ $row->class ][ $row->section ] = $row->students;
	}

	foreach ( $classes as $c ) {
		$output   .= '<tr><td>' . esc_html( $c ) . '</td>';
		$row_total = 0;
		foreach ( $sections as $s ) {
			$val = isset( $data[ $c ][ $s ] ) ? $data[ $c ][ $s ] : '-';
			if ( is_numeric( $val ) ) {
				$row_total += (int) $val;
			}
			$output .= '<td>' . esc_html( $val ) . '</td>';
		}
		$output .= '<td><strong>' . esc_html( (string) $row_total ) . '</strong></td></tr>';
	}
	return $output;
}

// 7. MONTHLY REPORT LOGIC
function wb_mdm_get_monthly_report( $month_num ) {
	global $wpdb;
	$year    = date_i18n( 'Y' );
	$query   = wb_mdm_get_base_query( 'MONTH(date) = %d AND YEAR(date) = %d', array( (int) $month_num, (int) $year ) );
	$results = $wpdb->get_results( $query );

	$report   = array();
	$output   = '';
	$sections = array( 'A', 'B', 'C', 'D' );

	foreach ( $results as $row ) {
		$report[ $row->date ][ $row->class ][ $row->section ] = $row->students;
	}

	foreach ( $report as $date => $classes_data ) {
		foreach ( $classes_data as $class_name => $sec_data ) {
			$output   .= '<tr><td>' . esc_html( date_i18n( 'd-m-Y', strtotime( $date ) ) ) . '</td><td>' . esc_html( $class_name ) . '</td>';
			$row_total = 0;
			foreach ( $sections as $s ) {
				$val = isset( $sec_data[ $s ] ) ? $sec_data[ $s ] : '-';
				if ( is_numeric( $val ) ) {
					$row_total += (int) $val;
				}
				$output .= '<td>' . esc_html( $val ) . '</td>';
			}
			$output .= '<td><strong>' . esc_html( (string) $row_total ) . '</strong></td></tr>';
		}
	}
	return $output;
}

// 8. EXPORT CSV
function wb_mdm_export_csv( $month_num ) {
	global $wpdb;
	$year    = date_i18n( 'Y' );
	$query   = wb_mdm_get_base_query( 'MONTH(date) = %d AND YEAR(date) = %d', array( (int) $month_num, (int) $year ) );
	$results = $wpdb->get_results( $query );

	header( 'Content-Type: text/csv' );
	header( 'Content-Disposition: attachment; filename="mdm-report-' . (int) $month_num . '.csv"' );

	$output = fopen( 'php://output', 'w' );
	fputcsv( $output, array( 'Date', 'Class', 'A', 'B', 'C', 'D', 'Total' ) );

	$report = array();
	foreach ( $results as $row ) {
		$report[ $row->date ][ $row->class ][ $row->section ] = $row->students;
	}

	foreach ( $report as $date => $classes_data ) {
		foreach ( $classes_data as $class_name => $sec_data ) {
			$row_total = 0;
			$line      = array( date_i18n( 'd-m-Y', strtotime( $date ) ), $class_name );
			foreach ( array( 'A', 'B', 'C', 'D' ) as $s ) {
				$val       = isset( $sec_data[ $s ] ) ? (int) $sec_data[ $s ] : 0;
				$row_total += $val;
				$line[]    = $val;
			}
			$line[] = $row_total;
			fputcsv( $output, $line );
		}
	}
	fclose( $output );
	exit;
}
