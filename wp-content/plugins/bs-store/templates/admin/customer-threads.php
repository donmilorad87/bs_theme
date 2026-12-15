<?php
/**
 * Customer Service: list of conversations, or one conversation with its messages and the reply form.
 *
 * Expects $bs_store: notice, contacts, statuses, reply (pre-filled reply text), thread (null for the list);
 * for a conversation: messages; for the list: rows, total, pages, paged, status.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\CustomerThreadsPage;

defined( 'ABSPATH' ) || exit;

$bs_store_thread = $bs_store['thread'];
$bs_store_list   = admin_url( 'admin.php?page=' . CustomerThreadsPage::SLUG );
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1>
			<?php
			if ( null === $bs_store_thread ) {
				esc_html_e( 'Customer Service', 'bs-store' );
			} else {
				/* translators: %d: number of the conversation. */
				echo esc_html( sprintf( __( 'Conversation #%d', 'bs-store' ), $bs_store_thread->id() ) );
			}
			?>
		</h1>
		<?php if ( null !== $bs_store_thread ) : ?>
			<div class="bs-admin-header__actions">
				<a class="button" href="<?php echo esc_url( $bs_store_list ); ?>"><?php esc_html_e( 'Back to list', 'bs-store' ); ?></a>
			</div>
		<?php endif; ?>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<?php if ( null === $bs_store_thread ) : ?>
		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( $bs_store_list ); ?>" <?php echo '' === $bs_store['status'] ? 'class="current" aria-current="page"' : ''; ?>><?php esc_html_e( 'All', 'bs-store' ); ?></a></li>
			<?php foreach ( $bs_store['statuses'] as $bs_store_key => $bs_store_label ) : ?>
				<li>| <a href="<?php echo esc_url( add_query_arg( 'status', $bs_store_key, $bs_store_list ) ); ?>" <?php echo $bs_store_key === $bs_store['status'] ? 'class="current" aria-current="page"' : ''; ?>><?php echo esc_html( $bs_store_label ); ?></a></li>
			<?php endforeach; ?>
		</ul>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Number', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Customer email', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Contact', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Last change', 'bs-store' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( array() === $bs_store['rows'] ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'No messages from customers yet.', 'bs-store' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_store['rows'] as $bs_store_row ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( add_query_arg( 'id', $bs_store_row->id(), $bs_store_list ) ); ?>">#<?php echo esc_html( (string) $bs_store_row->id() ); ?></a></td>
						<td><?php echo esc_html( (string) $bs_store_row->get( 'email' ) ); ?></td>
						<td><?php echo esc_html( $bs_store['contacts'][ $bs_store_row->get( 'id_contact' ) ] ?? '—' ); ?></td>
						<td><?php echo esc_html( $bs_store['statuses'][ $bs_store_row->get( 'status' ) ] ?? (string) $bs_store_row->get( 'status' ) ); ?></td>
						<td><?php echo esc_html( (string) $bs_store_row->get( 'date_upd' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $bs_store['pages'] > 1 ) : ?>
			<div class="tablenav"><div class="tablenav-pages">
				<?php
				echo wp_kses_post(
					(string) paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%' ),
							'current' => $bs_store['paged'],
							'total'   => $bs_store['pages'],
						)
					)
				);
				?>
			</div></div>
		<?php endif; ?>
	<?php else : ?>
		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Details', 'bs-store' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bs_store_thread_update">
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_thread->id() ); ?>">
				<?php wp_nonce_field( CustomerThreadsPage::SLUG . '-' . $bs_store_thread->id() ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Customer email', 'bs-store' ); ?></th>
						<td><a href="mailto:<?php echo esc_attr( (string) $bs_store_thread->get( 'email' ) ); ?>"><?php echo esc_html( (string) $bs_store_thread->get( 'email' ) ); ?></a></td>
					</tr>
					<tr>
						<th scope="row"><label for="bs-store-thread-status"><?php esc_html_e( 'Status', 'bs-store' ); ?></label></th>
						<td>
							<select id="bs-store-thread-status" name="status">
								<?php foreach ( $bs_store['statuses'] as $bs_store_key => $bs_store_label ) : ?>
									<option value="<?php echo esc_attr( $bs_store_key ); ?>" <?php selected( $bs_store_key, $bs_store_thread->get( 'status' ) ); ?>><?php echo esc_html( $bs_store_label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bs-store-thread-contact"><?php esc_html_e( 'Handled by', 'bs-store' ); ?></label></th>
						<td>
							<select id="bs-store-thread-contact" name="id_contact" aria-describedby="bs-store-thread-contact-help">
								<option value="0"><?php esc_html_e( 'Nobody yet', 'bs-store' ); ?></option>
								<?php foreach ( $bs_store['contacts'] as $bs_store_key => $bs_store_label ) : ?>
									<option value="<?php echo esc_attr( (string) $bs_store_key ); ?>" <?php selected( $bs_store_key, $bs_store_thread->get( 'id_contact' ) ); ?>><?php echo esc_html( $bs_store_label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description" id="bs-store-thread-contact-help"><?php esc_html_e( 'Replies tell the customer to answer to this contact\'s email address.', 'bs-store' ); ?></p>
						</td>
					</tr>
				</table>
				<p><button type="submit" class="button"><?php esc_html_e( 'Save', 'bs-store' ); ?></button></p>
			</form>
		</div>

		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Messages', 'bs-store' ); ?></h2>
			<?php foreach ( $bs_store['messages'] as $bs_store_message ) : ?>
				<?php $bs_store_author = (int) $bs_store_message->get( 'id_employee' ) > 0 ? get_userdata( (int) $bs_store_message->get( 'id_employee' ) ) : false; ?>
				<article class="bs-admin-section">
					<p><strong><?php echo esc_html( false !== $bs_store_author ? $bs_store_author->display_name : (string) $bs_store_thread->get( 'email' ) ); ?></strong> · <?php echo esc_html( (string) $bs_store_message->get( 'date_add' ) ); ?></p>
					<?php echo wp_kses_post( wpautop( (string) $bs_store_message->get( 'message' ) ) ); ?>
				</article>
			<?php endforeach; ?>
		</div>

		<div class="bs-admin-section">
			<h2><label for="bs-store-thread-reply"><?php esc_html_e( 'Reply', 'bs-store' ); ?></label></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bs_store_thread_reply">
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_thread->id() ); ?>">
				<?php wp_nonce_field( CustomerThreadsPage::SLUG . '-' . $bs_store_thread->id() ); ?>
				<textarea id="bs-store-thread-reply" name="message" class="large-text" rows="8" required aria-describedby="bs-store-thread-reply-help"><?php echo esc_textarea( (string) ( $bs_store['reply'] ?? '' ) ); ?></textarea>
				<p class="description" id="bs-store-thread-reply-help"><?php esc_html_e( 'Sent by email to the customer. The conversation is closed once the email is sent.', 'bs-store' ); ?></p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Send reply', 'bs-store' ); ?></button></p>
			</form>
		</div>
	<?php endif; ?>
</div>
