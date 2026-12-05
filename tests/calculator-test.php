<?php
/**
 * Standalone checks for the calculator, using the figures from the original
 * spreadsheet. Run with: php tests/calculator-test.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../kbroo-bills/includes/class-kbroo-bills-calculator.php';
require __DIR__ . '/../kbroo-bills/includes/class-kbroo-bills-csv.php';
require __DIR__ . '/../kbroo-bills/includes/class-kbroo-bills-prices.php';

$failures = 0;
function check( $label, $expected, $actual ) {
	global $failures;
	$ok = abs( (float) $expected - (float) $actual ) < 0.005;
	echo ( $ok ? 'PASS' : 'FAIL' ) . "  {$label}: expected {$expected}, got {$actual}\n";
	$failures += $ok ? 0 : 1;
}

function item( $kind, $name, $amount, $freq, $day, $month = 1, $active = 1 ) {
	return array(
		'kind'         => $kind,
		'name'         => $name,
		'amount'       => $amount,
		'frequency'    => $freq,
		'day_of_month' => $day,
		'month'        => $month,
		'active'       => $active,
	);
}

$items = array(
	item( 'client', 'J Kilburn', 30, 'monthly', 1 ),
	item( 'client', 'Morgan', 12, 'monthly', 1 ),
	item( 'client', 'Arctic Smart', 12, 'monthly', 1 ),
	item( 'client', 'Mphigh Class', 12, 'monthly', 1 ),
	item( 'client', 'Julia Tolley', 12, 'monthly', 1 ),
	item( 'client', 'Rob', 45, 'monthly', 1 ),
	item( 'client', 'Sally', 0, 'monthly', 1 ),
	item( 'client', 'Paul & Helen', 144, 'yearly', 5, 3 ),
	item( 'bill', 'Anthropic', 18, 'monthly', 2 ),
	item( 'bill', '1Password', 4.5, 'monthly', 4 ),
	item( 'bill', 'Adobe', 20, 'monthly', 14 ),
	item( 'bill', 'Account charges', 10, 'monthly', 19 ),
	item( 'bill', '20i', 18, 'monthly', 26 ),
	item( 'bill', '20i', 48, 'monthly', 29 ),
	item( 'bill', 'Kbroo domain', 16, 'yearly', 18, 5 ),
	item( 'bill', 'Elementor', 110, 'yearly', 14, 8 ),
	item( 'bill', 'Kbroo domain', 16, 'yearly', 20, 9 ),
	item( 'bill', 'Old thing', 99, 'monthly', 1, 1, 0 ),
);
$oneoffs  = array(
	array( 'entry_date' => '2026-10-30', 'description' => 'Adjustment', 'amount' => -100 ),
);
$settings = array(
	'start_date'      => '2026-01-01',
	'start_balance'   => 50,
	'forecast_months' => 12,
	'stripe_percent'  => 1.5,
	'stripe_fixed'    => 0.20,
	'payout_delay'    => 3,
);

$calc = new Kbroo_Bills_Calculator( $items, $oneoffs, $settings );

// Stripe fee.
check( 'fee on £12', 0.38, $calc->stripe_fee( 12 ) );
check( 'fee on £0', 0, $calc->stripe_fee( 0 ) );

// Yearly totals match the spreadsheet's Bills/Year (1422) and Total Bills/Year (1564).
$s = $calc->annual_summary();
check( 'monthly bills per year', 1422, $s['bills_monthly'] );
check( 'yearly bills', 142, $s['bills_yearly'] );
check( 'total bills', 1564, $s['bills_total'] );
check( 'gross income', 123 * 12 + 144, $s['income_gross'] );
$fees = 12 * ( 0.65 + 0.38 * 4 + 0.88 ) + 2.36;
check( 'stripe fees', $fees, $s['fees'] );
check( 'profit', 123 * 12 + 144 - $fees - 1564, $s['profit'] );
check( 'set aside per month', 142 / 12, $s['set_aside_month'] );

// Forecast.
$f = $calc->forecast();
check( 'months in forecast', 12, count( $f['months'] ) );
$first = $f['events'][0];
check( 'first event is Anthropic on 2 Jan (bills before income on the same day)', -18, $first['amount'] );
$dec_payout = array_filter( $f['events'], function ( $e ) { return 'income' === $e['type'] && '2026-01-04' === $e['date']; } );
check( 'Jan payouts land on 4 Jan (charged 1 Jan + 3 days)', 6, count( $dec_payout ) );
$march = $f['months']['2026-03'];
check( 'March income includes Paul & Helen yearly', ( 123 - 0.65 - 1.52 - 0.88 ) + 144 - 2.36, $march['income'] );
check( 'October one-off', -100, $f['months']['2026-10']['oneoffs'] );
$net = 0;
foreach ( $f['events'] as $e ) {
	$net += $e['amount'];
}
check( 'end balance = start + all movements', 50 + $net, $f['end_balance'] );
check( 'months chain together', $f['months']['2026-02']['closing'], $f['months']['2026-03']['opening'] );

// A charge late in the previous month is paid out inside the window.
$late = new Kbroo_Bills_Calculator(
	array( item( 'client', 'Late', 10, 'monthly', 30 ) ),
	array(),
	array_merge( $settings, array( 'forecast_months' => 1 ) )
);
$ev   = $late->events();
check( 'Dec 30 charge paid out 2 Jan', 1, count( array_filter( $ev, function ( $e ) { return '2026-01-02' === $e['date']; } ) ) );

// Day 31 in February uses the last day.
$short = new Kbroo_Bills_Calculator(
	array( item( 'bill', 'End', 5, 'monthly', 31 ) ),
	array(),
	array_merge( $settings, array( 'start_date' => '2026-02-01', 'forecast_months' => 1 ) )
);
$ev    = $short->events();
check( 'day 31 in Feb falls on the 28th', 1, (int) ( '2026-02-28' === $ev[0]['date'] ) );

// Overdraft warning.
$broke = new Kbroo_Bills_Calculator(
	array( item( 'bill', 'Big', 80, 'monthly', 1 ) ),
	array(),
	$settings
);
$bf    = $broke->forecast();
check( 'lowest balance', 50 - 80 * 12, $bf['lowest_balance'] );
check( 'shortfall', 80 * 12 - 50, $bf['shortfall'] );

// Domains.
function domain( $name, $date, $cost, $price, $client_id = 1, $years = 1, $active = 1 ) {
	return array(
		'name'         => $name,
		'client_id'    => $client_id,
		'client_name'  => $client_id ? 'Client' : '',
		'renewal_date' => $date,
		'years'        => $years,
		'cost'         => $cost,
		'price'        => $price,
		'active'       => $active,
	);
}

$domains = array(
	domain( 'client.co.uk', '2027-04-20', 8, 12 ),
	domain( 'mine.uk', '2027-05-19', 6, 0, 0 ),
	domain( 'twoyear.com', '2028-09-25', 20, 30, 1, 2 ),
	domain( 'free.com', '2026-07-01', 0, 15, 0 ),
	domain( 'lapsed.uk', '2026-11-13', 7, 10, 1, 1, 0 ),
);
$dc      = new Kbroo_Bills_Calculator( array(), array(), $settings, $domains );
$ds      = $dc->annual_summary();
check( 'domains counted (inactive and no-client £0 cost skipped)', 3, $ds['domain_count'] );
check( 'domain costs per year (2-year domain spread)', 8 + 6 + 10, $ds['bills_domains'] );
check( 'domain income per year', 12 + 15, $ds['domain_income'] );
check( 'domain fees per year', 0.38 + 0.65 / 2, $ds['domain_fees'] );
check( 'domain profit', 27 - 0.705 - 24, $ds['domain_profit'] );
check( 'set aside includes domains', 24 / 12, $ds['set_aside_month'] );

$de = $dc->events();
$pick = function ( $type, $date ) use ( $de ) {
	return array_values( array_filter( $de, function ( $e ) use ( $type, $date ) { return $type === $e['type'] && $date === $e['date']; } ) );
};
check( 'renewal cost on anniversary in window', -8, $pick( 'domain', '2026-04-20' )[0]['amount'] );
check( 'client payout 3 days after renewal, less fee', 11.62, $pick( 'income', '2026-04-23' )[0]['amount'] );
check( 'own domain has cost but no income', 0, count( $pick( 'income', '2026-05-22' ) ) );
check( 'two-yearly domain renews in 2026 (2028 - 2)', -20, $pick( 'domain', '2026-09-25' )[0]['amount'] );
check( 'inactive domain ignored', 0, count( $pick( 'domain', '2026-11-13' ) ) );

$leap = new Kbroo_Bills_Calculator( array(), array(), $settings, array( domain( 'leap.uk', '2028-02-29', 5, 0, 0 ) ) );
check( '29 Feb renewal falls on 28 Feb in 2026', 1, count( array_filter( $leap->events(), function ( $e ) { return '2026-02-28' === $e['date']; } ) ) );
check( 'next renewal after today', 1, (int) ( '2027-02-28' === $leap->next_renewal( domain( 'leap.uk', '2028-02-29', 5, 0, 0 ), '2026-03-01' ) ) );
check( 'next renewal of a 2-yearly domain', 1, (int) ( '2026-09-25' === $dc->next_renewal( $domains[2], '2026-01-01' ) ) );

$fd = $dc->forecast();
check( 'domain cost counted as bills in April', 8, $fd['months']['2026-04']['bills'] );

// Domain CSV import.
$csv = "\xEF\xBB\xBFPrimary Domain,Renewal Date,Auto Renewal,Hosting Package\n"
	. "AdventurePods.co.uk,12-11-2027,1 Year,No hosting package\n"
	. "jmbodley.com,04-02-2028,Off,No hosting package\n"
	. "\"kbroo.com\",25/09/2027,On,Linux Pro+\n"
	. "not a domain,01-01-2027,On,\n"
	. "bad-date.uk,31-02-2027,On,\n"
	. "iso.uk,2027-03-05,On,\n";
$parsed = Kbroo_Bills_Csv::parse_domains( $csv );
check( 'csv rows read (bad name and impossible date skipped)', 4, count( $parsed['domains'] ) );
check( 'csv lower-cases names and reads UK dates', 1, (int) ( 'adventurepods.co.uk' === $parsed['domains'][0]['name'] && '2027-11-12' === $parsed['domains'][0]['renewal_date'] ) );
check( 'csv auto renew off -> inactive', 0, $parsed['domains'][1]['active'] );
check( 'csv slash dates and quotes', 1, (int) ( 'kbroo.com' === $parsed['domains'][2]['name'] && '2027-09-25' === $parsed['domains'][2]['renewal_date'] ) );
check( 'csv ISO dates', 1, (int) ( '2027-03-05' === $parsed['domains'][3]['renewal_date'] ) );
$semi = Kbroo_Bills_Csv::parse_domains( "Domain;Expiry date\nfoo.uk;1-2-2027\n" );
check( 'csv semicolons and single-digit dates', 1, (int) ( '2027-02-01' === $semi['domains'][0]['renewal_date'] ) );
check( 'csv without usable columns', 1, (int) ( 'columns' === Kbroo_Bills_Csv::parse_domains( "a,b\n1,2\n" )['error'] ) );

// Domain price list.
$list = Kbroo_Bills_Prices::from_rows(
	array( '.CO.UK', 'com', 'me', '', 'uk', 'bad ext' ),
	array( '9.99', '15.99', '18.99', '5', '', '1' ),
	array( '', '20', '', '', '', '' )
);
check( 'price list keeps rows with an extension and cost', 3, count( $list ) );
check( 'extension cleaned', 1, (int) isset( $list['co.uk'] ) );
check( 'blank price means markup', 12.49, Kbroo_Bills_Prices::sell_price( $list['co.uk'], 25 ) );
check( 'own price wins over markup', 20, Kbroo_Bills_Prices::sell_price( $list['com'], 25 ) );
check( '.co.uk is not .uk', 1, (int) ( 'co.uk' === Kbroo_Bills_Prices::extension( 'kbroo.co.uk', array( 'uk' => array() ) ) ) );
check( 'plain .uk', 1, (int) ( 'uk' === Kbroo_Bills_Prices::extension( 'kbroo.uk' ) ) );
check( 'new extension from the list', 1, (int) ( 'photography' === Kbroo_Bills_Prices::extension( 'cheri.photography', array() ) ) );
$applied = Kbroo_Bills_Prices::apply(
	array(
		array( 'name' => 'a.co.uk', 'use_price_list' => 1, 'cost' => 1, 'price' => 1 ),
		array( 'name' => 'b.com', 'use_price_list' => 0, 'cost' => 7, 'price' => 9 ),
		array( 'name' => 'c.uk', 'use_price_list' => 1, 'cost' => 3, 'price' => 4 ),
	),
	$list,
	25
);
check( 'list domain gets list cost', 9.99, $applied[0]['cost'] );
check( 'list domain gets marked-up price', 12.49, $applied[0]['price'] );
check( 'own-price domain unchanged', 9, $applied[1]['price'] );
check( 'missing extension priced at nothing', 0, $applied[2]['cost'] );
check( 'missing extension flagged', 1, (int) ( 'list_missing' === $applied[2]['priced_from'] ) );

echo $failures ? "\n{$failures} failure(s)\n" : "\nAll checks passed\n";
exit( $failures ? 1 : 0 );
