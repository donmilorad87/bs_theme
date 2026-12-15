<?php
/**
 * BS Authors page, Authors tab (required by page.php): everybody, with links to add, edit and delete.
 *
 * Expects $bs_authors: everybody (Author[], drafts included).
 *
 * @package BlazingSun\Authors
 */

use BlazingSun\Authors\Model\Author;

defined( 'ABSPATH' ) || exit;

$bs_authors_roles = array(
	Author::ROLE_AUTHOR       => __( 'Author', 'bs-authors' ),
	Author::ROLE_FACT_CHECKER => __( 'Fact checker', 'bs-authors' ),
);
?>
<div class="bs-admin-section">
	<h2><?php esc_html_e( 'Authors and fact checkers', 'bs-authors' ); ?></h2>
	<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . Author::POST_TYPE ) ); ?>"><?php esc_html_e( 'Add author', 'bs-authors' ); ?></a></p>

	<?php if ( array() === $bs_authors['everybody'] ) : ?>
		<p><?php esc_html_e( 'No authors yet. Add the first one, then choose the default author on the Settings tab.', 'bs-authors' ); ?></p>
	<?php else : ?>
		<div class="bs-admin-table-wrap">
			<table class="bs-admin-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Name', 'bs-authors' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Job title', 'bs-authors' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Can be chosen as', 'bs-authors' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'bs-authors' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Actions', 'bs-authors' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $bs_authors['everybody'] as $bs_authors_person ) : ?>
						<?php $bs_authors_name = '' === $bs_authors_person->get_name() ? __( '(no name)', 'bs-authors' ) : $bs_authors_person->get_name(); ?>
						<tr>
							<th scope="row"><a href="<?php echo esc_url( (string) get_edit_post_link( $bs_authors_person->get_id() ) ); ?>"><?php echo esc_html( $bs_authors_name ); ?></a></th>
							<td><?php echo esc_html( $bs_authors_person->get_job_title() ); ?></td>
							<td><?php echo esc_html( implode( ', ', array_intersect_key( $bs_authors_roles, array_flip( $bs_authors_person->get_roles() ) ) ) ); ?></td>
							<td><?php $bs_authors_person->is_published() ? esc_html_e( 'Published', 'bs-authors' ) : esc_html_e( 'Not published', 'bs-authors' ); ?></td>
							<td>
								<a href="<?php echo esc_url( (string) get_edit_post_link( $bs_authors_person->get_id() ) ); ?>"><?php esc_html_e( 'Edit', 'bs-authors' ); ?></a>
								<?php if ( $bs_authors_person->is_published() ) : ?>
									· <a href="<?php echo esc_url( $bs_authors_person->get_url() ); ?>"><?php esc_html_e( 'View', 'bs-authors' ); ?></a>
								<?php endif; ?>
								<?php /* translators: %s: author's name. */ ?>
								· <a href="<?php echo esc_url( (string) get_delete_post_link( $bs_authors_person->get_id() ) ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Move %s to the trash', 'bs-authors' ), $bs_authors_name ) ); ?>"><?php esc_html_e( 'Trash', 'bs-authors' ); ?></a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</div>
