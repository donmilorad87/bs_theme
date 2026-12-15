<?php
/**
 * Booking → Calendar. Month: a grid of weeks; week: seven day columns; day: one list. On narrow screens every view
 * becomes a list of days. Buffers are the striped bands above and below a booking.
 *
 * Expects $bs_store_booking: view, date, today, product, products, days, items (date => items), url (callable),
 * prev, next, block (address of a new blocked time), title.
 *
 * @package BlazingSun\StoreBooking
 */

defined( 'ABSPATH' ) || exit;

$bs_store_booking_url   = $bs_store_booking['url'];
$bs_store_booking_views = array(
	'month' => __( 'Month', 'bs-store-booking' ),
	'week'  => __( 'Week', 'bs-store-booking' ),
	'day'   => __( 'Day', 'bs-store-booking' ),
);
$bs_store_booking_tz    = wp_timezone();
?>
<div class="wrap bs-admin-page bs-booking-cal bs-booking-cal--<?php echo esc_attr( $bs_store_booking['view'] ); ?>">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Booking calendar', 'bs-store-booking' ); ?></h1>
		<div class="bs-admin-header__actions">
			<?php if ( '' !== $bs_store_booking['block'] ) : ?>
				<a class="button" href="<?php echo esc_url( $bs_store_booking['block'] ); ?>"><?php esc_html_e( 'Block a time', 'bs-store-booking' ); ?></a>
			<?php endif; ?>
		</div>
	</div>
	<hr class="wp-header-end">

	<div class="bs-admin-section">
		<div class="bs-booking-cal__bar">
			<nav class="bs-booking-cal__nav" aria-label="<?php esc_attr_e( 'Calendar dates', 'bs-store-booking' ); ?>">
				<a class="button" href="<?php echo esc_url( $bs_store_booking_url( array( 'date' => $bs_store_booking['prev'] ) ) ); ?>"><span aria-hidden="true">‹</span> <?php esc_html_e( 'Previous', 'bs-store-booking' ); ?></a>
				<a class="button" href="<?php echo esc_url( $bs_store_booking_url( array( 'date' => $bs_store_booking['today'] ) ) ); ?>"><?php esc_html_e( 'Today', 'bs-store-booking' ); ?></a>
				<a class="button" href="<?php echo esc_url( $bs_store_booking_url( array( 'date' => $bs_store_booking['next'] ) ) ); ?>"><?php esc_html_e( 'Next', 'bs-store-booking' ); ?> <span aria-hidden="true">›</span></a>
			</nav>
			<h2 class="bs-booking-cal__title"><?php echo esc_html( $bs_store_booking['title'] ); ?></h2>
			<nav class="bs-booking-cal__views" aria-label="<?php esc_attr_e( 'Calendar view', 'bs-store-booking' ); ?>">
				<?php foreach ( $bs_store_booking_views as $bs_store_booking_key => $bs_store_booking_label ) : ?>
					<a class="button<?php echo $bs_store_booking_key === $bs_store_booking['view'] ? ' button-primary' : ''; ?>" href="<?php echo esc_url( $bs_store_booking_url( array( 'view' => $bs_store_booking_key ) ) ); ?>"<?php echo $bs_store_booking_key === $bs_store_booking['view'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $bs_store_booking_label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<form class="bs-booking-cal__filter" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="bs-store-booking-calendar">
				<input type="hidden" name="view" value="<?php echo esc_attr( $bs_store_booking['view'] ); ?>">
				<input type="hidden" name="date" value="<?php echo esc_attr( $bs_store_booking['date'] ); ?>">
				<label for="bs-booking-cal-product"><?php esc_html_e( 'Product', 'bs-store-booking' ); ?></label>
				<select id="bs-booking-cal-product" name="product">
					<option value="0"><?php esc_html_e( 'All bookable products', 'bs-store-booking' ); ?></option>
					<?php foreach ( $bs_store_booking['products'] as $bs_store_booking_id => $bs_store_booking_name ) : ?>
						<option value="<?php echo esc_attr( (string) $bs_store_booking_id ); ?>" <?php selected( $bs_store_booking_id, $bs_store_booking['product'] ); ?>><?php echo esc_html( $bs_store_booking_name ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Show', 'bs-store-booking' ); ?></button>
			</form>
		</div>

		<p class="bs-booking-cal__legend">
			<span class="bs-booking-cal__key bs-booking-cal__key--booking" aria-hidden="true"></span> <?php esc_html_e( 'Booked', 'bs-store-booking' ); ?>
			<span class="bs-booking-cal__key bs-booking-cal__key--held" aria-hidden="true"></span> <?php esc_html_e( 'In a cart', 'bs-store-booking' ); ?>
			<span class="bs-booking-cal__key bs-booking-cal__key--block" aria-hidden="true"></span> <?php esc_html_e( 'Blocked', 'bs-store-booking' ); ?>
			<span class="bs-booking-cal__key bs-booking-cal__key--buffer" aria-hidden="true"></span> <?php esc_html_e( 'Buffer (not for sale)', 'bs-store-booking' ); ?>
		</p>

		<?php if ( 'month' === $bs_store_booking['view'] ) : ?>
			<ul class="bs-booking-cal__weekdays" aria-hidden="true">
				<?php foreach ( array_slice( $bs_store_booking['days'], 0, 7 ) as $bs_store_booking_day ) : ?>
					<li><?php echo esc_html( wp_date( 'D', ( new DateTimeImmutable( $bs_store_booking_day . ' 12:00', $bs_store_booking_tz ) )->getTimestamp() ) ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<ol class="bs-booking-cal__days">
			<?php foreach ( $bs_store_booking['days'] as $bs_store_booking_day ) : ?>
				<?php
				$bs_store_booking_items = $bs_store_booking['items'][ $bs_store_booking_day ] ?? array();
				$bs_store_booking_ts    = ( new DateTimeImmutable( $bs_store_booking_day . ' 12:00', $bs_store_booking_tz ) )->getTimestamp();
				$bs_store_booking_other = 'month' === $bs_store_booking['view'] && substr( $bs_store_booking_day, 0, 7 ) !== substr( $bs_store_booking['date'], 0, 7 );
				?>
				<li class="bs-booking-cal__day<?php echo $bs_store_booking_day === $bs_store_booking['today'] ? ' bs-booking-cal__day--today' : ''; ?><?php echo $bs_store_booking_other ? ' bs-booking-cal__day--other' : ''; ?><?php echo array() === $bs_store_booking_items ? ' bs-booking-cal__day--empty' : ''; ?>">
					<h3 class="bs-booking-cal__date">
						<a href="
						<?php
						echo esc_url(
							$bs_store_booking_url(
								array(
									'view' => 'day',
									'date' => $bs_store_booking_day,
								)
							)
						);
						?>
									"><?php echo esc_html( wp_date( 'D j M', $bs_store_booking_ts ) ); ?></a>
					</h3>
					<?php if ( array() !== $bs_store_booking_items ) : ?>
						<ul class="bs-booking-cal__items">
							<?php foreach ( $bs_store_booking_items as $bs_store_booking_item ) : ?>
								<li class="bs-booking-cal__item bs-booking-cal__item--<?php echo esc_attr( $bs_store_booking_item['kind'] ); ?>">
									<?php if ( $bs_store_booking_item['occ_from'] < $bs_store_booking_item['start'] ) : ?>
										<?php /* translators: %s: time the buffer before a booking starts. */ ?>
										<span class="bs-booking-cal__buffer"><?php echo esc_html( sprintf( __( 'Buffer from %s', 'bs-store-booking' ), wp_date( 'H:i', $bs_store_booking_item['occ_from'], $bs_store_booking_tz ) ) ); ?></span>
									<?php endif; ?>
									<span class="bs-booking-cal__body">
										<strong class="bs-booking-cal__time"><?php echo esc_html( $bs_store_booking_item['time'] ); ?></strong>
										<?php if ( '' !== $bs_store_booking_item['order'] ) : ?>
											<a href="<?php echo esc_url( $bs_store_booking_item['order'] ); ?>" aria-label="<?php echo esc_attr( $bs_store_booking_item['product'] . ', ' . $bs_store_booking_item['label'] ); ?>"><?php echo esc_html( $bs_store_booking_item['product'] ); ?></a>
										<?php else : ?>
											<span><?php echo esc_html( $bs_store_booking_item['product'] ); ?></span>
										<?php endif; ?>
										<?php if ( '' !== $bs_store_booking_item['customer'] ) : ?>
											<a class="bs-booking-cal__customer" href="<?php echo esc_url( $bs_store_booking_item['cust_url'] ); ?>"><?php echo esc_html( $bs_store_booking_item['customer'] ); ?></a>
										<?php endif; ?>
										<?php if ( '' !== $bs_store_booking_item['note'] ) : ?>
											<span class="bs-booking-cal__note"><?php echo esc_html( $bs_store_booking_item['note'] ); ?></span>
										<?php endif; ?>
									</span>
									<?php if ( $bs_store_booking_item['occ_to'] > $bs_store_booking_item['end'] ) : ?>
										<?php /* translators: %s: time the buffer after a booking ends. */ ?>
										<span class="bs-booking-cal__buffer"><?php echo esc_html( sprintf( __( 'Buffer until %s', 'bs-store-booking' ), wp_date( 'H:i', $bs_store_booking_item['occ_to'], $bs_store_booking_tz ) ) ); ?></span>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php elseif ( 'day' === $bs_store_booking['view'] ) : ?>
						<p class="description"><?php esc_html_e( 'Nothing booked on this day.', 'bs-store-booking' ); ?></p>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
	</div>
</div>
