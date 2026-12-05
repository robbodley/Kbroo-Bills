<?php
/**
 * Admin menu, screens and form handling.
 */

defined( 'ABSPATH' ) || exit;

class Kbroo_Bills_Admin {

	const CAP = 'manage_options';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );

		foreach ( array( 'save_item', 'delete_item', 'save_domain', 'delete_domain', 'import_domains', 'save_prices', 'use_price_list_for_all', 'save_oneoff', 'delete_oneoff', 'save_settings', 'import_example' ) as $action ) {
			add_action( 'admin_post_kbroo_bills_' . $action, array( $this, 'handle_' . $action ) );
		}
	}

	public function menu() {
		add_menu_page( __( 'Kbroo Bills', 'kbroo-bills' ), __( 'Kbroo Bills', 'kbroo-bills' ), self::CAP, 'kbroo-bills', array( $this, 'page_dashboard' ), 'dashicons-chart-line', 56 );
		add_submenu_page( 'kbroo-bills', __( 'Dashboard', 'kbroo-bills' ), __( 'Dashboard', 'kbroo-bills' ), self::CAP, 'kbroo-bills', array( $this, 'page_dashboard' ) );
		add_submenu_page( 'kbroo-bills', __( 'Clients', 'kbroo-bills' ), __( 'Clients', 'kbroo-bills' ), self::CAP, 'kbroo-bills-clients', array( $this, 'page_clients' ) );
		add_submenu_page( 'kbroo-bills', __( 'Bills', 'kbroo-bills' ), __( 'Bills', 'kbroo-bills' ), self::CAP, 'kbroo-bills-bills', array( $this, 'page_bills' ) );
		add_submenu_page( 'kbroo-bills', __( 'Domains', 'kbroo-bills' ), __( 'Domains', 'kbroo-bills' ), self::CAP, 'kbroo-bills-domains', array( $this, 'page_domains' ) );
		add_submenu_page( 'kbroo-bills', __( 'One-off entries', 'kbroo-bills' ), __( 'One-off entries', 'kbroo-bills' ), self::CAP, 'kbroo-bills-oneoffs', array( $this, 'page_oneoffs' ) );
		add_submenu_page( 'kbroo-bills', __( 'Settings', 'kbroo-bills' ), __( 'Settings', 'kbroo-bills' ), self::CAP, 'kbroo-bills-settings', array( $this, 'page_settings' ) );
	}

	public function assets( $hook ) {
		if ( false !== strpos( $hook, 'kbroo-bills' ) ) {
			wp_enqueue_style( 'kbroo-bills', KBROO_BILLS_URL . 'assets/kbroo-bills.css', array(), KBROO_BILLS_VERSION );
		}
	}

	/* ---------- Helpers ---------- */

	private function check( $nonce_action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'kbroo-bills' ) );
		}
		check_admin_referer( $nonce_action );
	}

	private function back( $page, $message, array $extra = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $page, 'kb_msg' => $message ), $extra ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private function notice() {
		$messages = array(
			'saved'    => __( 'Saved.', 'kbroo-bills' ),
			'deleted'  => __( 'Deleted.', 'kbroo-bills' ),
			'imported' => __( 'Example data from your spreadsheet has been added. Check the client charge days, as these were a guess.', 'kbroo-bills' ),
			'switched' => sprintf(
				/* translators: %d: number of domains */
				_n( '%d domain now uses the price list.', '%d domains now use the price list.', isset( $_GET['kb_count'] ) ? absint( $_GET['kb_count'] ) : 0, 'kbroo-bills' ),
				isset( $_GET['kb_count'] ) ? absint( $_GET['kb_count'] ) : 0
			),
			'domains'  => sprintf(
				/* translators: 1: number added, 2: number updated */
				__( 'Import finished: %1$d domains added, %2$d already in the list had their renewal date updated. Now add what you pay and charge for each one.', 'kbroo-bills' ),
				isset( $_GET['kb_added'] ) ? absint( $_GET['kb_added'] ) : 0,
				isset( $_GET['kb_updated'] ) ? absint( $_GET['kb_updated'] ) : 0
			),
		);
		$errors = array(
			'no_file' => __( 'No file was uploaded. Choose the CSV file and try again.', 'kbroo-bills' ),
			'columns' => __( 'Could not find a domain name column and a renewal or expiry date column in that file.', 'kbroo-bills' ),
			'rows'    => __( 'No domains with a valid renewal date were found in that file.', 'kbroo-bills' ),
			'empty'   => __( 'That file is empty.', 'kbroo-bills' ),
		);
		$key = isset( $_GET['kb_msg'] ) ? sanitize_key( wp_unslash( $_GET['kb_msg'] ) ) : '';
		if ( isset( $messages[ $key ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $messages[ $key ] ) . '</p></div>';
		} elseif ( isset( $errors[ $key ] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $errors[ $key ] ) . '</p></div>';
		}
	}

	private function months() {
		$out = array();
		for ( $m = 1; $m <= 12; $m++ ) {
			$out[ $m ] = date_i18n( 'F', mktime( 0, 0, 0, $m, 1, 2000 ) );
		}
		return $out;
	}

	private function ordinal( $n ) {
		$n = (int) $n;
		if ( in_array( $n % 100, array( 11, 12, 13 ), true ) ) {
			return $n . 'th';
		}
		$suffix = array( 'th', 'st', 'nd', 'rd', 'th', 'th', 'th', 'th', 'th', 'th' );
		return $n . $suffix[ $n % 10 ];
	}

	/* ---------- Pages ---------- */

	public function page_dashboard() {
		$has_data = (bool) Kbroo_Bills_DB::get_items();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Kbroo Bills', 'kbroo-bills' ); ?></h1>
			<?php $this->notice(); ?>
			<?php if ( ! $has_data ) : ?>
				<div class="notice notice-info">
					<p><?php esc_html_e( 'No clients or bills yet. Add them under Clients and Bills, or start with the figures from your spreadsheet:', 'kbroo-bills' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'kbroo_bills_import_example' ); ?>
						<input type="hidden" name="action" value="kbroo_bills_import_example">
						<p><button class="button button-primary"><?php esc_html_e( 'Load my spreadsheet figures', 'kbroo-bills' ); ?></button></p>
					</form>
				</div>
			<?php endif; ?>
			<?php echo Kbroo_Bills_Dashboard::render(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?>
			<p class="kb-muted"><?php esc_html_e( 'Tip: add the shortcode [kbroo_bills] to a page to see this dashboard on the front of your site. Visitors who are not logged in get a login form. Give someone the Kbroo Bills Viewer role to let them view it without changing anything.', 'kbroo-bills' ); ?></p>
		</div>
		<?php
	}

	public function page_clients() {
		$this->items_page( 'client' );
	}

	public function page_bills() {
		$this->items_page( 'bill' );
	}

	private function items_page( $kind ) {
		$is_client = 'client' === $kind;
		$page      = $is_client ? 'kbroo-bills-clients' : 'kbroo-bills-bills';
		$edit_id   = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		$editing   = $edit_id ? Kbroo_Bills_DB::get_item( $edit_id ) : null;
		$item      = $editing ? $editing : array(
			'name'         => '',
			'amount'       => '',
			'frequency'    => 'monthly',
			'day_of_month' => 1,
			'month'        => (int) current_time( 'n' ),
			'active'       => 1,
			'notes'        => '',
		);
		$items     = Kbroo_Bills_DB::get_items( $kind );
		$calc      = Kbroo_Bills_DB::calculator();
		$months    = $this->months();
		?>
		<div class="wrap">
			<h1><?php echo $is_client ? esc_html__( 'Clients', 'kbroo-bills' ) : esc_html__( 'Bills', 'kbroo-bills' ); ?></h1>
			<?php $this->notice(); ?>
			<p class="kb-muted">
				<?php
				echo $is_client
					? esc_html__( 'Clients who pay you through Stripe. Enter the amount you charge them; Stripe fees and the payout delay are worked out for you.', 'kbroo-bills' )
					: esc_html__( 'Things you pay for, monthly or once a year.', 'kbroo-bills' );
				?>
			</p>

			<div class="kb-two-col">
				<div class="kb-form-box">
					<h2>
						<?php
						if ( $editing ) {
							esc_html_e( 'Edit', 'kbroo-bills' );
						} else {
							echo $is_client ? esc_html__( 'Add a client', 'kbroo-bills' ) : esc_html__( 'Add a bill', 'kbroo-bills' );
						}
						?>
					</h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'kbroo_bills_save_item' ); ?>
						<input type="hidden" name="action" value="kbroo_bills_save_item">
						<input type="hidden" name="kind" value="<?php echo esc_attr( $kind ); ?>">
						<input type="hidden" name="id" value="<?php echo esc_attr( $edit_id ); ?>">
						<table class="form-table" role="presentation">
							<tr>
								<th><label for="kb-name"><?php esc_html_e( 'Name', 'kbroo-bills' ); ?></label></th>
								<td><input id="kb-name" name="name" type="text" class="regular-text" required value="<?php echo esc_attr( $item['name'] ); ?>"></td>
							</tr>
							<tr>
								<th><label for="kb-amount"><?php echo $is_client ? esc_html__( 'Amount charged', 'kbroo-bills' ) : esc_html__( 'Amount', 'kbroo-bills' ); ?></label></th>
								<td>
									<input id="kb-amount" name="amount" type="number" step="0.01" min="0" required value="<?php echo esc_attr( $item['amount'] ); ?>">
									<?php if ( $is_client ) : ?>
										<p class="description"><?php esc_html_e( 'What the client pays, before Stripe takes its fee.', 'kbroo-bills' ); ?></p>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><label for="kb-frequency"><?php esc_html_e( 'How often', 'kbroo-bills' ); ?></label></th>
								<td>
									<select id="kb-frequency" name="frequency">
										<option value="monthly" <?php selected( $item['frequency'], 'monthly' ); ?>><?php esc_html_e( 'Monthly', 'kbroo-bills' ); ?></option>
										<option value="yearly" <?php selected( $item['frequency'], 'yearly' ); ?>><?php esc_html_e( 'Yearly', 'kbroo-bills' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th><label for="kb-day"><?php echo $is_client ? esc_html__( 'Charged on day', 'kbroo-bills' ) : esc_html__( 'Paid on day', 'kbroo-bills' ); ?></label></th>
								<td>
									<input id="kb-day" name="day_of_month" type="number" min="1" max="31" value="<?php echo esc_attr( $item['day_of_month'] ); ?>">
									<p class="description"><?php esc_html_e( 'Day of the month (1–31). Short months use their last day.', 'kbroo-bills' ); ?></p>
								</td>
							</tr>
							<tr>
								<th><label for="kb-month"><?php esc_html_e( 'Month (yearly only)', 'kbroo-bills' ); ?></label></th>
								<td>
									<select id="kb-month" name="month">
										<?php foreach ( $months as $num => $label ) : ?>
											<option value="<?php echo esc_attr( $num ); ?>" <?php selected( (int) $item['month'], $num ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Active', 'kbroo-bills' ); ?></th>
								<td><label><input name="active" type="checkbox" value="1" <?php checked( (int) $item['active'], 1 ); ?>> <?php esc_html_e( 'Include in totals', 'kbroo-bills' ); ?></label></td>
							</tr>
							<tr>
								<th><label for="kb-notes"><?php esc_html_e( 'Notes', 'kbroo-bills' ); ?></label></th>
								<td><textarea id="kb-notes" name="notes" rows="2" class="large-text"><?php echo esc_textarea( (string) $item['notes'] ); ?></textarea></td>
							</tr>
						</table>
						<p>
							<button class="button button-primary"><?php esc_html_e( 'Save', 'kbroo-bills' ); ?></button>
							<?php if ( $editing ) : ?>
								<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $page ) ); ?>"><?php esc_html_e( 'Cancel', 'kbroo-bills' ); ?></a>
							<?php endif; ?>
						</p>
					</form>
				</div>

				<div class="kb-list-box">
					<table class="widefat striped kb-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Name', 'kbroo-bills' ); ?></th>
								<th class="num"><?php esc_html_e( 'Amount', 'kbroo-bills' ); ?></th>
								<?php if ( $is_client ) : ?>
									<th class="num"><?php esc_html_e( 'After fees', 'kbroo-bills' ); ?></th>
								<?php endif; ?>
								<th><?php esc_html_e( 'When', 'kbroo-bills' ); ?></th>
								<th class="num"><?php esc_html_e( 'Per year', 'kbroo-bills' ); ?></th>
								<th></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( ! $items ) : ?>
								<tr><td colspan="6"><?php esc_html_e( 'Nothing added yet.', 'kbroo-bills' ); ?></td></tr>
							<?php endif; ?>
							<?php
							$total_year = 0;
							foreach ( $items as $row ) :
								$times    = 'yearly' === $row['frequency'] ? 1 : 12;
								$per_pay  = $is_client ? (float) $row['amount'] - $calc->stripe_fee( $row['amount'] ) : (float) $row['amount'];
								$per_year = $per_pay * $times;
								if ( $row['active'] ) {
									$total_year += $per_year;
								}
								$when = 'yearly' === $row['frequency']
									/* translators: 1: day ordinal, 2: month name */
									? sprintf( __( 'Yearly, %1$s %2$s', 'kbroo-bills' ), $this->ordinal( $row['day_of_month'] ), $months[ (int) $row['month'] ] )
									/* translators: %s: day ordinal */
									: sprintf( __( 'Monthly, on the %s', 'kbroo-bills' ), $this->ordinal( $row['day_of_month'] ) );
								?>
								<tr class="<?php echo $row['active'] ? '' : 'kb-inactive'; ?>">
									<td>
										<strong><?php echo esc_html( $row['name'] ); ?></strong>
										<?php if ( ! $row['active'] ) : ?>
											<small class="kb-muted">(<?php esc_html_e( 'inactive', 'kbroo-bills' ); ?>)</small>
										<?php endif; ?>
										<?php if ( $row['notes'] ) : ?>
											<br><small class="kb-muted"><?php echo esc_html( $row['notes'] ); ?></small>
										<?php endif; ?>
									</td>
									<td class="num"><?php echo esc_html( Kbroo_Bills_Dashboard::money( $row['amount'] ) ); ?></td>
									<?php if ( $is_client ) : ?>
										<td class="num"><?php echo esc_html( Kbroo_Bills_Dashboard::money( $per_pay ) ); ?></td>
									<?php endif; ?>
									<td><?php echo esc_html( $when ); ?></td>
									<td class="num"><?php echo esc_html( Kbroo_Bills_Dashboard::money( $per_year ) ); ?></td>
									<td class="kb-actions">
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $page . '&edit=' . $row['id'] ) ); ?>"><?php esc_html_e( 'Edit', 'kbroo-bills' ); ?></a>
										|
										<a class="kb-delete" onclick="return confirm('<?php echo esc_js( __( 'Delete this?', 'kbroo-bills' ) ); ?>');" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=kbroo_bills_delete_item&kind=' . $kind . '&id=' . $row['id'] ), 'kbroo_bills_delete_item' ) ); ?>"><?php esc_html_e( 'Delete', 'kbroo-bills' ); ?></a>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
						<?php if ( $items ) : ?>
							<tfoot>
								<tr>
									<th colspan="<?php echo $is_client ? 4 : 3; ?>">
										<?php echo $is_client ? esc_html__( 'Total reaching the bank per year', 'kbroo-bills' ) : esc_html__( 'Total per year', 'kbroo-bills' ); ?>
									</th>
									<th class="num"><?php echo esc_html( Kbroo_Bills_Dashboard::money( $total_year ) ); ?></th>
									<th></th>
								</tr>
							</tfoot>
						<?php endif; ?>
					</table>
				</div>
			</div>
		</div>
		<?php
	}

	public function page_domains() {
		$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		$editing = $edit_id ? Kbroo_Bills_DB::get_domain( $edit_id ) : null;
		$domain  = $editing ? $editing : array(
			'name'         => '',
			'client_id'    => 0,
			'renewal_date' => current_time( 'Y-m-d' ),
			'years'        => 1,
			'cost'         => '',
			'price'        => '',
			'active'       => 1,
			'notes'        => '',
			'use_price_list' => 1,
		);
		$clients = Kbroo_Bills_DB::get_items( 'client' );
		$calc    = Kbroo_Bills_DB::calculator();
		$today   = current_time( 'Y-m-d' );
		$rows    = Kbroo_Bills_DB::get_domains();
		$list    = Kbroo_Bills_DB::price_list();
		$markup  = (float) Kbroo_Bills_DB::settings()['domain_markup'];

		// One row per extension in the list or in use, plus two blank rows to add more.
		$in_use    = array();
		$own_price = 0;
		foreach ( $rows as $row ) {
			if ( ! $row['use_price_list'] ) {
				$own_price++;
			} else {
				$in_use[ $row['extension'] ] = ( isset( $in_use[ $row['extension'] ] ) ? $in_use[ $row['extension'] ] : 0 ) + 1;
			}
		}
		$price_rows = array_unique( array_merge( array_keys( $list ), array_keys( $in_use ) ) );
		sort( $price_rows );
		$price_rows = array_merge( $price_rows, array( '', '' ) );

		foreach ( $rows as &$row ) {
			$row['next'] = $row['active'] ? $calc->next_renewal( $row, $today ) : $row['renewal_date'];
		}
		unset( $row );
		usort(
			$rows,
			function ( $a, $b ) {
				return array( (int) ! $a['active'], $a['next'], $a['name'] ) <=> array( (int) ! $b['active'], $b['next'], $b['name'] );
			}
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Domains', 'kbroo-bills' ); ?></h1>
			<?php $this->notice(); ?>
			<p class="kb-muted"><?php esc_html_e( 'Domain names you renew, what they cost you, and what you charge the client. The client is charged through Stripe on the renewal date, so the fee and payout delay are worked out for you. Leave the client empty for your own domains.', 'kbroo-bills' ); ?></p>

			<div class="kb-two-col">
				<div>
					<div class="kb-form-box">
						<h2><?php echo $editing ? esc_html__( 'Edit domain', 'kbroo-bills' ) : esc_html__( 'Add a domain', 'kbroo-bills' ); ?></h2>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'kbroo_bills_save_domain' ); ?>
							<input type="hidden" name="action" value="kbroo_bills_save_domain">
							<input type="hidden" name="id" value="<?php echo esc_attr( $edit_id ); ?>">
							<table class="form-table" role="presentation">
								<tr>
									<th><label for="kb-dname"><?php esc_html_e( 'Domain', 'kbroo-bills' ); ?></label></th>
									<td><input id="kb-dname" name="name" type="text" class="regular-text" required placeholder="example.co.uk" value="<?php echo esc_attr( $domain['name'] ); ?>"></td>
								</tr>
								<tr>
									<th><label for="kb-dclient"><?php esc_html_e( 'Client', 'kbroo-bills' ); ?></label></th>
									<td>
										<select id="kb-dclient" name="client_id">
											<option value="0"><?php esc_html_e( '— None (my own domain) —', 'kbroo-bills' ); ?></option>
											<?php foreach ( $clients as $client ) : ?>
												<option value="<?php echo esc_attr( $client['id'] ); ?>" <?php selected( (int) $domain['client_id'], (int) $client['id'] ); ?>><?php echo esc_html( $client['name'] ); ?></option>
											<?php endforeach; ?>
										</select>
									</td>
								</tr>
								<tr>
									<th><label for="kb-drenew"><?php esc_html_e( 'Renewal date', 'kbroo-bills' ); ?></label></th>
									<td>
										<input id="kb-drenew" name="renewal_date" type="date" required value="<?php echo esc_attr( $domain['renewal_date'] ); ?>">
										<p class="description"><?php esc_html_e( 'As shown in 20i. Any past or future renewal date works.', 'kbroo-bills' ); ?></p>
									</td>
								</tr>
								<tr>
									<th><label for="kb-dyears"><?php esc_html_e( 'Renews every', 'kbroo-bills' ); ?></label></th>
									<td><input id="kb-dyears" name="years" type="number" min="1" max="10" class="small-text" value="<?php echo esc_attr( $domain['years'] ); ?>"> <?php esc_html_e( 'year(s)', 'kbroo-bills' ); ?></td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Pricing', 'kbroo-bills' ); ?></th>
									<td>
										<input type="hidden" name="use_price_list" value="0">
										<label><input name="use_price_list" type="checkbox" value="1" <?php checked( (int) $domain['use_price_list'], 1 ); ?>> <?php esc_html_e( 'Use the price list for its extension', 'kbroo-bills' ); ?></label>
										<p class="description"><?php esc_html_e( 'Untick to give this domain its own prices below.', 'kbroo-bills' ); ?></p>
									</td>
								</tr>
								<tr>
									<th><label for="kb-dcost"><?php esc_html_e( 'What I pay', 'kbroo-bills' ); ?></label></th>
									<td><input id="kb-dcost" name="cost" type="number" step="0.01" min="0" value="<?php echo esc_attr( $domain['cost'] ); ?>"></td>
								</tr>
								<tr>
									<th><label for="kb-dprice"><?php esc_html_e( 'What I charge', 'kbroo-bills' ); ?></label></th>
									<td>
										<input id="kb-dprice" name="price" type="number" step="0.01" min="0" value="<?php echo esc_attr( $domain['price'] ); ?>">
										<p class="description"><?php esc_html_e( 'Only used when the price list is not. What the client pays per renewal, before Stripe fees; ignored if there is no client.', 'kbroo-bills' ); ?></p>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Renewing', 'kbroo-bills' ); ?></th>
									<td><label><input name="active" type="checkbox" value="1" <?php checked( (int) $domain['active'], 1 ); ?>> <?php esc_html_e( 'Include in totals (untick if you are letting it lapse)', 'kbroo-bills' ); ?></label></td>
								</tr>
								<tr>
									<th><label for="kb-dnotes"><?php esc_html_e( 'Notes', 'kbroo-bills' ); ?></label></th>
									<td><textarea id="kb-dnotes" name="notes" rows="2" class="large-text"><?php echo esc_textarea( (string) $domain['notes'] ); ?></textarea></td>
								</tr>
							</table>
							<p>
								<button class="button button-primary"><?php esc_html_e( 'Save', 'kbroo-bills' ); ?></button>
								<?php if ( $editing ) : ?>
									<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=kbroo-bills-domains' ) ); ?>"><?php esc_html_e( 'Cancel', 'kbroo-bills' ); ?></a>
								<?php endif; ?>
							</p>
						</form>
					</div>

					<div class="kb-form-box kb-import-box">
						<h2><?php esc_html_e( 'Import from 20i', 'kbroo-bills' ); ?></h2>
						<p><?php esc_html_e( 'In My20i go to Manage Domains, click "Download as .csv" at the bottom of the list, then upload the file here. New domains are added; ones already listed just get their renewal date updated.', 'kbroo-bills' ); ?></p>
						<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'kbroo_bills_import_domains' ); ?>
							<input type="hidden" name="action" value="kbroo_bills_import_domains">
							<p><input type="file" name="csv" accept=".csv,text/csv" required></p>
							<p><button class="button"><?php esc_html_e( 'Import domains', 'kbroo-bills' ); ?></button></p>
						</form>
					</div>
				</div>

				<div class="kb-list-box">
					<div class="kb-form-box kb-price-box">
						<h2><?php esc_html_e( 'Price list', 'kbroo-bills' ); ?></h2>
						<p class="kb-muted"><?php esc_html_e( 'What each extension costs you at 20i and what you charge. Leave "I charge" empty to use the markup. Every domain using the price list updates as soon as you save. Clear a row\'s cost to remove it.', 'kbroo-bills' ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'kbroo_bills_save_prices' ); ?>
							<input type="hidden" name="action" value="kbroo_bills_save_prices">
							<p>
								<label for="kb-markup"><strong><?php esc_html_e( 'Markup', 'kbroo-bills' ); ?></strong></label>
								<input id="kb-markup" name="markup" type="number" step="0.1" min="0" class="small-text" value="<?php echo esc_attr( $markup ); ?>"> %
							</p>
							<table class="widefat kb-table kb-price-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Extension', 'kbroo-bills' ); ?></th>
										<th class="num"><?php esc_html_e( '20i price', 'kbroo-bills' ); ?></th>
										<th class="num"><?php esc_html_e( 'I charge', 'kbroo-bills' ); ?></th>
										<th class="num"><?php esc_html_e( 'Profit each', 'kbroo-bills' ); ?></th>
										<th class="num"><?php esc_html_e( 'Domains', 'kbroo-bills' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php
									foreach ( $price_rows as $ext ) :
										$entry = isset( $list[ $ext ] ) ? $list[ $ext ] : null;
										$sell  = $entry ? Kbroo_Bills_Prices::sell_price( $entry, $markup ) : null;
										?>
										<tr>
											<td>
												<?php if ( '' === $ext ) : ?>
													<input name="ext[]" type="text" class="small-text" placeholder="<?php esc_attr_e( 'e.g. uk', 'kbroo-bills' ); ?>">
												<?php else : ?>
													<input name="ext[]" type="hidden" value="<?php echo esc_attr( $ext ); ?>"><strong>.<?php echo esc_html( $ext ); ?></strong>
												<?php endif; ?>
											</td>
											<td class="num"><input name="cost[]" type="number" step="0.01" min="0" class="kb-money" value="<?php echo $entry ? esc_attr( number_format( (float) $entry['cost'], 2, '.', '' ) ) : ''; ?>"></td>
											<td class="num"><input name="price[]" type="number" step="0.01" min="0" class="kb-money" value="<?php echo $entry && null !== $entry['price'] ? esc_attr( number_format( (float) $entry['price'], 2, '.', '' ) ) : ''; ?>" placeholder="<?php echo null !== $sell ? esc_attr( number_format( $sell, 2, '.', '' ) ) : ''; ?>"></td>
											<td class="num">
												<?php if ( $entry ) : ?>
													<?php echo esc_html( Kbroo_Bills_Dashboard::money( $sell - $calc->stripe_fee( $sell ) - (float) $entry['cost'], true ) ); ?>
												<?php elseif ( '' !== $ext ) : ?>
													<span class="kb-neg"><?php esc_html_e( 'Needs a price', 'kbroo-bills' ); ?></span>
												<?php endif; ?>
											</td>
											<td class="num"><?php echo '' !== $ext ? (int) ( isset( $in_use[ $ext ] ) ? $in_use[ $ext ] : 0 ) : ''; ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
							<p class="description"><?php esc_html_e( 'Profit each is per renewal, after the Stripe fee, for a domain charged to a client.', 'kbroo-bills' ); ?></p>
							<p><button class="button button-primary"><?php esc_html_e( 'Save price list', 'kbroo-bills' ); ?></button></p>
						</form>
						<?php if ( $own_price ) : ?>
							<form class="kb-switch-all" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Replace the own prices of these domains with the price list?', 'kbroo-bills' ) ); ?>');">
								<?php wp_nonce_field( 'kbroo_bills_use_price_list_for_all' ); ?>
								<input type="hidden" name="action" value="kbroo_bills_use_price_list_for_all">
								<p>
									<?php
									printf(
										/* translators: %d: number of domains */
										esc_html( _n( '%d domain has its own price and ignores this list.', '%d domains have their own prices and ignore this list.', $own_price, 'kbroo-bills' ) ),
										(int) $own_price
									);
									?>
									<button class="button"><?php esc_html_e( 'Use the price list for all domains', 'kbroo-bills' ); ?></button>
								</p>
							</form>
						<?php endif; ?>
					</div>

					<table class="widefat striped kb-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Domain', 'kbroo-bills' ); ?></th>
								<th><?php esc_html_e( 'Client', 'kbroo-bills' ); ?></th>
								<th><?php esc_html_e( 'Next renewal', 'kbroo-bills' ); ?></th>
								<th class="num"><?php esc_html_e( 'I pay', 'kbroo-bills' ); ?></th>
								<th class="num"><?php esc_html_e( 'I charge', 'kbroo-bills' ); ?></th>
								<th class="num"><?php esc_html_e( 'Profit per year', 'kbroo-bills' ); ?></th>
								<th></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( ! $rows ) : ?>
								<tr><td colspan="7"><?php esc_html_e( 'No domains yet. Add one, or import the list from 20i.', 'kbroo-bills' ); ?></td></tr>
							<?php endif; ?>
							<?php
							$totals = array( 'cost' => 0, 'price' => 0, 'profit' => 0 );
							foreach ( $rows as $row ) :
								$years  = max( 1, (int) $row['years'] );
								$price  = (int) $row['client_id'] > 0 ? (float) $row['price'] : 0;
								$net    = $price - $calc->stripe_fee( $price );
								$profit = ( $net - (float) $row['cost'] ) / $years;
								$days   = (int) round( ( strtotime( $row['next'] ) - strtotime( $today ) ) / DAY_IN_SECONDS );
								if ( $row['active'] ) {
									$totals['cost']   += (float) $row['cost'] / $years;
									$totals['price']  += $price / $years;
									$totals['profit'] += $profit;
								}
								$no_price = $row['active'] && ( (float) $row['cost'] <= 0 || ( (int) $row['client_id'] > 0 && $price <= 0 ) );
								if ( 'list_missing' === $row['priced_from'] ) {
									/* translators: %s: domain extension such as uk */
									$price_note = sprintf( __( 'No .%s price in the price list', 'kbroo-bills' ), $row['extension'] );
								} elseif ( $no_price ) {
									$price_note = __( 'Price missing', 'kbroo-bills' );
								} else {
									$price_note = '';
								}
								?>
								<tr class="<?php echo $row['active'] ? '' : 'kb-inactive'; ?>">
									<td>
										<strong><?php echo esc_html( $row['name'] ); ?></strong>
										<?php if ( $row['active'] && $price_note ) : ?>
											<br><small class="kb-neg"><?php echo esc_html( $price_note ); ?></small>
										<?php elseif ( 'own' === $row['priced_from'] ) : ?>
											<br><small class="kb-muted"><?php esc_html_e( 'Own price', 'kbroo-bills' ); ?></small>
										<?php endif; ?>
										<?php if ( $row['notes'] ) : ?>
											<br><small class="kb-muted"><?php echo esc_html( $row['notes'] ); ?></small>
										<?php endif; ?>
									</td>
									<td><?php echo $row['client_name'] ? esc_html( $row['client_name'] ) : '<span class="kb-muted">' . esc_html__( 'Mine', 'kbroo-bills' ) . '</span>'; ?></td>
									<td>
										<?php echo esc_html( date_i18n( 'j M Y', strtotime( $row['next'] ) ) ); ?>
										<br><small class="<?php echo $row['active'] ? 'kb-muted' : 'kb-neg'; ?>">
											<?php
											if ( ! $row['active'] ) {
												echo $days < 0 ? esc_html__( 'Expired, not renewing', 'kbroo-bills' ) : esc_html__( 'Not renewing', 'kbroo-bills' );
											} else {
												/* translators: %d: number of days */
												echo esc_html( 0 === $days ? __( 'Today', 'kbroo-bills' ) : sprintf( _n( 'In %d day', 'In %d days', $days, 'kbroo-bills' ), $days ) );
												if ( $years > 1 ) {
													/* translators: %d: number of years */
													echo ' · ' . esc_html( sprintf( __( 'every %d years', 'kbroo-bills' ), $years ) );
												}
											}
											?>
										</small>
									</td>
									<td class="num"><?php echo esc_html( Kbroo_Bills_Dashboard::money( $row['cost'] ) ); ?></td>
									<td class="num"><?php echo (int) $row['client_id'] > 0 ? esc_html( Kbroo_Bills_Dashboard::money( $price ) ) : '<span class="kb-muted">–</span>'; ?></td>
									<td class="num <?php echo $profit < 0 ? 'kb-neg' : 'kb-pos'; ?>"><?php echo esc_html( Kbroo_Bills_Dashboard::money( $profit, true ) ); ?></td>
									<td class="kb-actions">
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=kbroo-bills-domains&edit=' . $row['id'] ) ); ?>"><?php esc_html_e( 'Edit', 'kbroo-bills' ); ?></a>
										|
										<a class="kb-delete" onclick="return confirm('<?php echo esc_js( __( 'Delete this?', 'kbroo-bills' ) ); ?>');" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=kbroo_bills_delete_domain&id=' . $row['id'] ), 'kbroo_bills_delete_domain' ) ); ?>"><?php esc_html_e( 'Delete', 'kbroo-bills' ); ?></a>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
						<?php if ( $rows ) : ?>
							<tfoot>
								<tr>
									<th colspan="3"><?php esc_html_e( 'Per year for renewing domains (profit is after Stripe fees)', 'kbroo-bills' ); ?></th>
									<th class="num"><?php echo esc_html( Kbroo_Bills_Dashboard::money( $totals['cost'] ) ); ?></th>
									<th class="num"><?php echo esc_html( Kbroo_Bills_Dashboard::money( $totals['price'] ) ); ?></th>
									<th class="num <?php echo $totals['profit'] < 0 ? 'kb-neg' : 'kb-pos'; ?>"><?php echo esc_html( Kbroo_Bills_Dashboard::money( $totals['profit'], true ) ); ?></th>
									<th></th>
								</tr>
							</tfoot>
						<?php endif; ?>
					</table>
				</div>
			</div>
		</div>
		<?php
	}

	public function page_oneoffs() {
		$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		$editing = $edit_id ? Kbroo_Bills_DB::get_oneoff( $edit_id ) : null;
		$entry   = $editing ? $editing : array(
			'entry_date'  => current_time( 'Y-m-d' ),
			'description' => '',
			'amount'      => '',
		);
		$is_out  = (float) $entry['amount'] < 0;
		$entries = Kbroo_Bills_DB::get_oneoffs();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'One-off entries', 'kbroo-bills' ); ?></h1>
			<?php $this->notice(); ?>
			<p class="kb-muted"><?php esc_html_e( 'Anything that is not a regular client payment or bill: a transfer in or out, a refund, a one-off purchase, or a correction to match your bank.', 'kbroo-bills' ); ?></p>

			<div class="kb-two-col">
				<div class="kb-form-box">
					<h2><?php echo $editing ? esc_html__( 'Edit entry', 'kbroo-bills' ) : esc_html__( 'Add an entry', 'kbroo-bills' ); ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'kbroo_bills_save_oneoff' ); ?>
						<input type="hidden" name="action" value="kbroo_bills_save_oneoff">
						<input type="hidden" name="id" value="<?php echo esc_attr( $edit_id ); ?>">
						<table class="form-table" role="presentation">
							<tr>
								<th><label for="kb-date"><?php esc_html_e( 'Date', 'kbroo-bills' ); ?></label></th>
								<td><input id="kb-date" name="entry_date" type="date" required value="<?php echo esc_attr( $entry['entry_date'] ); ?>"></td>
							</tr>
							<tr>
								<th><label for="kb-desc"><?php esc_html_e( 'Description', 'kbroo-bills' ); ?></label></th>
								<td><input id="kb-desc" name="description" type="text" class="regular-text" required value="<?php echo esc_attr( $entry['description'] ); ?>"></td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Money', 'kbroo-bills' ); ?></th>
								<td>
									<label><input type="radio" name="direction" value="in" <?php checked( ! $is_out ); ?>> <?php esc_html_e( 'In', 'kbroo-bills' ); ?></label>
									&nbsp;
									<label><input type="radio" name="direction" value="out" <?php checked( $is_out ); ?>> <?php esc_html_e( 'Out', 'kbroo-bills' ); ?></label>
								</td>
							</tr>
							<tr>
								<th><label for="kb-oamount"><?php esc_html_e( 'Amount', 'kbroo-bills' ); ?></label></th>
								<td><input id="kb-oamount" name="amount" type="number" step="0.01" min="0" required value="<?php echo '' === $entry['amount'] ? '' : esc_attr( abs( (float) $entry['amount'] ) ); ?>"></td>
							</tr>
						</table>
						<p>
							<button class="button button-primary"><?php esc_html_e( 'Save', 'kbroo-bills' ); ?></button>
							<?php if ( $editing ) : ?>
								<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=kbroo-bills-oneoffs' ) ); ?>"><?php esc_html_e( 'Cancel', 'kbroo-bills' ); ?></a>
							<?php endif; ?>
						</p>
					</form>
				</div>

				<div class="kb-list-box">
					<table class="widefat striped kb-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Date', 'kbroo-bills' ); ?></th>
								<th><?php esc_html_e( 'Description', 'kbroo-bills' ); ?></th>
								<th class="num"><?php esc_html_e( 'Amount', 'kbroo-bills' ); ?></th>
								<th></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( ! $entries ) : ?>
								<tr><td colspan="4"><?php esc_html_e( 'No one-off entries.', 'kbroo-bills' ); ?></td></tr>
							<?php endif; ?>
							<?php foreach ( $entries as $row ) : ?>
								<tr>
									<td><?php echo esc_html( date_i18n( 'j M Y', strtotime( $row['entry_date'] ) ) ); ?></td>
									<td><?php echo esc_html( $row['description'] ); ?></td>
									<td class="num <?php echo (float) $row['amount'] < 0 ? 'kb-neg' : 'kb-pos'; ?>"><?php echo esc_html( Kbroo_Bills_Dashboard::money( $row['amount'], true ) ); ?></td>
									<td class="kb-actions">
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=kbroo-bills-oneoffs&edit=' . $row['id'] ) ); ?>"><?php esc_html_e( 'Edit', 'kbroo-bills' ); ?></a>
										|
										<a class="kb-delete" onclick="return confirm('<?php echo esc_js( __( 'Delete this?', 'kbroo-bills' ) ); ?>');" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=kbroo_bills_delete_oneoff&id=' . $row['id'] ), 'kbroo_bills_delete_oneoff' ) ); ?>"><?php esc_html_e( 'Delete', 'kbroo-bills' ); ?></a>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
		<?php
	}

	public function page_settings() {
		$s = Kbroo_Bills_DB::settings();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Kbroo Bills settings', 'kbroo-bills' ); ?></h1>
			<?php $this->notice(); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'kbroo_bills_save_settings' ); ?>
				<input type="hidden" name="action" value="kbroo_bills_save_settings">
				<h2><?php esc_html_e( 'Starting point', 'kbroo-bills' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th><label for="kb-start-date"><?php esc_html_e( 'Start date', 'kbroo-bills' ); ?></label></th>
						<td><input id="kb-start-date" name="start_date" type="date" value="<?php echo esc_attr( $s['start_date'] ); ?>"></td>
					</tr>
					<tr>
						<th><label for="kb-start-balance"><?php esc_html_e( 'Bank balance on that date', 'kbroo-bills' ); ?></label></th>
						<td>
							<input id="kb-start-balance" name="start_balance" type="number" step="0.01" value="<?php echo esc_attr( $s['start_balance'] ); ?>">
							<p class="description"><?php esc_html_e( 'To bring the forecast back in line with your bank, set today\'s date and today\'s real balance here.', 'kbroo-bills' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="kb-months"><?php esc_html_e( 'Months to forecast', 'kbroo-bills' ); ?></label></th>
						<td><input id="kb-months" name="forecast_months" type="number" min="1" max="36" value="<?php echo esc_attr( $s['forecast_months'] ); ?>"></td>
					</tr>
					<tr>
						<th><label for="kb-currency"><?php esc_html_e( 'Currency symbol', 'kbroo-bills' ); ?></label></th>
						<td><input id="kb-currency" name="currency" type="text" class="small-text" value="<?php echo esc_attr( $s['currency'] ); ?>"></td>
					</tr>
				</table>
				<h2><?php esc_html_e( 'Stripe', 'kbroo-bills' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th><label for="kb-pct"><?php esc_html_e( 'Fee percentage', 'kbroo-bills' ); ?></label></th>
						<td><input id="kb-pct" name="stripe_percent" type="number" step="0.01" min="0" value="<?php echo esc_attr( $s['stripe_percent'] ); ?>"> %</td>
					</tr>
					<tr>
						<th><label for="kb-fixed"><?php esc_html_e( 'Fixed fee per payment', 'kbroo-bills' ); ?></label></th>
						<td>
							<input id="kb-fixed" name="stripe_fixed" type="number" step="0.01" min="0" value="<?php echo esc_attr( $s['stripe_fixed'] ); ?>">
							<p class="description"><?php esc_html_e( 'Stripe UK standard cards are 1.5% + 20p. Check a recent payment in your Stripe dashboard if you\'re not sure.', 'kbroo-bills' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="kb-delay"><?php esc_html_e( 'Days until money reaches the bank', 'kbroo-bills' ); ?></label></th>
						<td><input id="kb-delay" name="payout_delay" type="number" min="0" max="60" value="<?php echo esc_attr( $s['payout_delay'] ); ?>"></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/* ---------- Form handlers ---------- */

	public function handle_save_item() {
		$this->check( 'kbroo_bills_save_item' );
		$data = wp_unslash( $_POST );
		Kbroo_Bills_DB::save_item( $data, isset( $data['id'] ) ? absint( $data['id'] ) : 0 );
		$this->back( 'client' === $data['kind'] ? 'kbroo-bills-clients' : 'kbroo-bills-bills', 'saved' );
	}

	public function handle_delete_item() {
		$this->check( 'kbroo_bills_delete_item' );
		Kbroo_Bills_DB::delete_item( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 );
		$kind = isset( $_GET['kind'] ) ? sanitize_key( $_GET['kind'] ) : '';
		$this->back( 'client' === $kind ? 'kbroo-bills-clients' : 'kbroo-bills-bills', 'deleted' );
	}

	public function handle_save_domain() {
		$this->check( 'kbroo_bills_save_domain' );
		$data = wp_unslash( $_POST );
		Kbroo_Bills_DB::save_domain( $data, isset( $data['id'] ) ? absint( $data['id'] ) : 0 );
		$this->back( 'kbroo-bills-domains', 'saved' );
	}

	public function handle_delete_domain() {
		$this->check( 'kbroo_bills_delete_domain' );
		Kbroo_Bills_DB::delete_domain( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 );
		$this->back( 'kbroo-bills-domains', 'deleted' );
	}

	public function handle_save_prices() {
		$this->check( 'kbroo_bills_save_prices' );
		Kbroo_Bills_DB::save_price_list( wp_unslash( $_POST ) );
		$this->back( 'kbroo-bills-domains', 'saved' );
	}

	public function handle_use_price_list_for_all() {
		$this->check( 'kbroo_bills_use_price_list_for_all' );
		$this->back( 'kbroo-bills-domains', 'switched', array( 'kb_count' => Kbroo_Bills_DB::use_price_list_for_all() ) );
	}

	public function handle_import_domains() {
		$this->check( 'kbroo_bills_import_domains' );
		$file = isset( $_FILES['csv'] ) ? $_FILES['csv'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! $file || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) || $file['size'] > 2 * MB_IN_BYTES ) {
			$this->back( 'kbroo-bills-domains', 'no_file' );
		}
		$result = Kbroo_Bills_DB::import_domains_csv( file_get_contents( $file['tmp_name'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( $result['error'] ) {
			$this->back( 'kbroo-bills-domains', $result['error'] );
		}
		$this->back( 'kbroo-bills-domains', 'domains', array( 'kb_added' => $result['added'], 'kb_updated' => $result['updated'] ) );
	}

	public function handle_save_oneoff() {
		$this->check( 'kbroo_bills_save_oneoff' );
		$data = wp_unslash( $_POST );
		Kbroo_Bills_DB::save_oneoff( $data, isset( $data['id'] ) ? absint( $data['id'] ) : 0 );
		$this->back( 'kbroo-bills-oneoffs', 'saved' );
	}

	public function handle_delete_oneoff() {
		$this->check( 'kbroo_bills_delete_oneoff' );
		Kbroo_Bills_DB::delete_oneoff( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 );
		$this->back( 'kbroo-bills-oneoffs', 'deleted' );
	}

	public function handle_save_settings() {
		$this->check( 'kbroo_bills_save_settings' );
		Kbroo_Bills_DB::save_settings( wp_unslash( $_POST ) );
		$this->back( 'kbroo-bills-settings', 'saved' );
	}

	public function handle_import_example() {
		$this->check( 'kbroo_bills_import_example' );
		if ( ! Kbroo_Bills_DB::get_items() ) {
			Kbroo_Bills_DB::import_example();
		}
		$this->back( 'kbroo-bills', 'imported' );
	}
}
