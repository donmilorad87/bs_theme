<?php
/**
 * Template Part: User Profile Form
 *
 * $args (all optional): title (card heading, default "My Account"), heading ('h2' inside the account hub, else h3),
 * details (HTML from the bs_profile_details filter, printed below the name fields).
 *
 * @package BlazingSun
 */

assert( function_exists( 'esc_html__' ), 'esc_html__ must exist' );
assert( function_exists( 'esc_attr__' ), 'esc_attr__ must exist' );

$bs_user       = wp_get_current_user();
$bs_avatar_url = $bs_user ? get_avatar_url( $bs_user->ID, array( 'size' => 150 ) ) : '';
$bs_first_name = $bs_user ? (string) $bs_user->first_name : '';
$bs_last_name  = $bs_user ? (string) $bs_user->last_name : '';
$bs_user_email = $bs_user ? (string) $bs_user->user_email : '';
$bs_user_login = $bs_user ? (string) $bs_user->user_login : '';

$bs_gdpr_enabled = \BlazingSun\Gdpr\GdprSettings::enabled();
$bs_gdpr_details = $bs_gdpr_enabled && $bs_user ? \BlazingSun\Gdpr\ProfileDetails::get( (int) $bs_user->ID ) : array();
$bs_card_title   = isset( $args['title'] ) ? (string) $args['title'] : __( 'My Account', 'blazing-sun' );
$bs_card_tag     = 'h2' === ( $args['heading'] ?? '' ) ? 'h2' : 'h3';
$bs_details      = isset( $args['details'] ) ? (string) $args['details'] : '';
?>
<div class="bs-af bs-af-pro" role="form" aria-label="<?php esc_attr_e( 'User profile', 'blazing-sun' ); ?>">
	<div class="bs-af-h bs-df bs-jcsb bs-aic">
		<<?php echo esc_html( $bs_card_tag ); ?> class="bs-af-t bs-m0"><?php echo esc_html( $bs_card_title ); ?></<?php echo esc_html( $bs_card_tag ); ?>>
	</div>

	<div class="bs-af-msgs" role="alert" aria-live="polite"></div>

	<!-- Tab navigation -->
	<div class="bs-af-tabs bs-df" role="tablist">
		<button type="button" class="bs-af-tab bs-af-tab-a bs-fs14" data-bs-profile-tab="profile" role="tab" aria-selected="true">
			<?php esc_html_e( 'Profile', 'blazing-sun' ); ?>
		</button>
		<button type="button" class="bs-af-tab bs-fs14" data-bs-profile-tab="messages" role="tab" aria-selected="false">
			<?php esc_html_e( 'Messages', 'blazing-sun' ); ?>
		</button>
		<?php if ( $bs_gdpr_enabled ) : ?>
			<button type="button" class="bs-af-tab bs-fs14" data-bs-profile-tab="privacy" role="tab" aria-selected="false">
				<?php esc_html_e( 'Privacy', 'blazing-sun' ); ?>
			</button>
		<?php endif; ?>
	</div>

	<!-- Profile tab panel -->
	<div class="bs-af-pan bs-af-pan-a" data-bs-profile-panel="profile" role="tabpanel">

		<!-- Avatar Section -->
		<div class="bs-af-avr bs-df bs-aic">
			<div class="bs-af-av bs-df bs-aic bs-jcc" style="<?php echo $bs_avatar_url ? 'background-image:url(' . esc_url( $bs_avatar_url ) . ')' : ''; ?>">
				<?php if ( ! $bs_avatar_url ) : ?>
					<svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
				<?php endif; ?>
			</div>
			<button type="button" class="bs-af-avb" data-blazing-sun-auth-action="upload-avatar">
				<?php esc_html_e( 'Change Photo', 'blazing-sun' ); ?>
			</button>
			<input type="file" class="bs-af-av-i" accept="image/jpeg,image/png,image/gif,image/webp" aria-hidden="true" style="display:none">
		</div>

		<!-- Profile Info -->
		<div class="bs-af-fs">
			<div class="bs-af-f">
				<label class="bs-af-l bs-fs14"><?php esc_html_e( 'Email', 'blazing-sun' ); ?></label>
				<input type="email" class="bs-af-i bs-af-i-ro bs-fs14" value="<?php echo esc_attr( $bs_user_email ); ?>" readonly>
			</div>
			<div class="bs-af-f">
				<label class="bs-af-l bs-fs14"><?php esc_html_e( 'Username', 'blazing-sun' ); ?></label>
				<input type="text" class="bs-af-i bs-af-i-ro bs-fs14" value="<?php echo esc_attr( $bs_user_login ); ?>" readonly>
			</div>
			<div class="bs-af-nr bs-df">
				<div class="bs-af-f">
					<label for="bs-profile-first" class="bs-af-l bs-fs14"><?php esc_html_e( 'First Name', 'blazing-sun' ); ?></label>
					<input type="text" id="bs-profile-first" class="bs-af-i bs-fs14" name="first_name" value="<?php echo esc_attr( $bs_first_name ); ?>"
							data-bs-validate-required="true">
				</div>
				<div class="bs-af-f">
					<label for="bs-profile-last" class="bs-af-l bs-fs14"><?php esc_html_e( 'Last Name', 'blazing-sun' ); ?></label>
					<input type="text" id="bs-profile-last" class="bs-af-i bs-fs14" name="last_name" value="<?php echo esc_attr( $bs_last_name ); ?>"
							data-bs-validate-required="true">
				</div>
			</div>
		</div>

		<button type="button" class="bs-af-sub bs-df bs-aic bs-jcc bs-w100 bs-cur-p" data-blazing-sun-auth-action="save-profile">
			<span class="bs-af-sub-t"><?php esc_html_e( 'Save Profile', 'blazing-sun' ); ?></span>
		</button>

		<?php if ( '' !== $bs_details ) : ?>
			<div class="bs-pr-more">
				<?php echo $bs_details; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- form markup from the bs_profile_details filter; the plugin escapes its values. ?>
			</div>
		<?php endif; ?>

		<!-- Change Password Section -->
		<hr class="bs-af-div">
		<div class="bs-af-cps" data-bs-password-section>
		<h4 class="bs-af-st"><?php esc_html_e( 'Change Password', 'blazing-sun' ); ?></h4>

		<div class="bs-af-msgs" role="alert" aria-live="polite"></div>

		<div class="bs-af-fs">
			<div class="bs-af-f">
				<label for="bs-profile-current-pass" class="bs-af-l bs-fs14"><?php esc_html_e( 'Current Password', 'blazing-sun' ); ?></label>
				<div class="bs-af-pw">
					<input type="password" id="bs-profile-current-pass" class="bs-af-i bs-fs14" name="current_password"
							autocomplete="current-password"
							data-bs-validate-password="true">
					<button type="button" class="bs-af-pt" aria-label="<?php esc_attr_e( 'Toggle password visibility', 'blazing-sun' ); ?>">
						<svg class="bs-af-eye-s" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
						<svg class="bs-af-eye-h" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
					</button>
				</div>
				<div class="bs-af-val bs-af-val-h" aria-live="polite">
					<div class="bs-af-r bs-df bs-aic" data-rule="min-length"><?php esc_html_e( 'At least 8 characters', 'blazing-sun' ); ?></div>
					<div class="bs-af-r bs-df bs-aic" data-rule="lowercase"><?php esc_html_e( 'One lowercase letter', 'blazing-sun' ); ?></div>
					<div class="bs-af-r bs-df bs-aic" data-rule="uppercase"><?php esc_html_e( 'One uppercase letter', 'blazing-sun' ); ?></div>
					<div class="bs-af-r bs-df bs-aic" data-rule="digit"><?php esc_html_e( 'One digit', 'blazing-sun' ); ?></div>
					<div class="bs-af-r bs-df bs-aic" data-rule="special"><?php esc_html_e( 'One special character', 'blazing-sun' ); ?></div>
				</div>
			</div>
			<div class="bs-af-f">
				<label for="bs-profile-new-pass" class="bs-af-l bs-fs14"><?php esc_html_e( 'New Password', 'blazing-sun' ); ?></label>
				<div class="bs-af-pw">
					<input type="password" id="bs-profile-new-pass" class="bs-af-i bs-fs14" name="new_password"
							autocomplete="new-password"
							data-bs-validate-password="true">
					<button type="button" class="bs-af-pt" aria-label="<?php esc_attr_e( 'Toggle password visibility', 'blazing-sun' ); ?>">
						<svg class="bs-af-eye-s" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
						<svg class="bs-af-eye-h" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
					</button>
				</div>
				<div class="bs-af-val bs-af-val-h" aria-live="polite">
					<div class="bs-af-r bs-df bs-aic" data-rule="min-length"><?php esc_html_e( 'At least 8 characters', 'blazing-sun' ); ?></div>
					<div class="bs-af-r bs-df bs-aic" data-rule="lowercase"><?php esc_html_e( 'One lowercase letter', 'blazing-sun' ); ?></div>
					<div class="bs-af-r bs-df bs-aic" data-rule="uppercase"><?php esc_html_e( 'One uppercase letter', 'blazing-sun' ); ?></div>
					<div class="bs-af-r bs-df bs-aic" data-rule="digit"><?php esc_html_e( 'One digit', 'blazing-sun' ); ?></div>
					<div class="bs-af-r bs-df bs-aic" data-rule="special"><?php esc_html_e( 'One special character', 'blazing-sun' ); ?></div>
					<div class="bs-af-r bs-df bs-aic" data-rule="different" data-rule-compare="current_password">
						<span class="bs-af-rd"><?php esc_html_e( 'Must be different from current password', 'blazing-sun' ); ?></span>
						<span class="bs-af-rn"><?php esc_html_e( 'This is your current password — no need to change it', 'blazing-sun' ); ?></span>
					</div>
				</div>
			</div>
			<div class="bs-af-f">
				<label for="bs-profile-confirm-pass" class="bs-af-l bs-fs14"><?php esc_html_e( 'Confirm New Password', 'blazing-sun' ); ?></label>
				<div class="bs-af-pw">
					<input type="password" id="bs-profile-confirm-pass" class="bs-af-i bs-fs14" name="new_password_confirm"
							autocomplete="new-password"
							data-bs-validate-match="new_password">
					<button type="button" class="bs-af-pt" aria-label="<?php esc_attr_e( 'Toggle password visibility', 'blazing-sun' ); ?>">
						<svg class="bs-af-eye-s" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
						<svg class="bs-af-eye-h" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
					</button>
				</div>
				<div class="bs-af-mh bs-af-mh-h" aria-live="polite">
					<div class="bs-af-r bs-af-mh-pi bs-df bs-aic"><?php esc_html_e( 'Passwords match', 'blazing-sun' ); ?></div>
					<div class="bs-af-r bs-af-mh-fi bs-df bs-aic"><?php esc_html_e( 'Passwords do not match', 'blazing-sun' ); ?></div>
				</div>
			</div>
		</div>

		<button type="button" class="bs-af-sub bs-df bs-aic bs-jcc bs-w100 bs-cur-p bs-af-sub-s bs-af-sub-d" data-blazing-sun-auth-action="change-password" disabled>
			<span class="bs-af-sub-t"><?php esc_html_e( 'Change Password', 'blazing-sun' ); ?></span>
		</button>
		</div>

	</div>

	<!-- Messages tab panel -->
	<div class="bs-af-pan" data-bs-profile-panel="messages" role="tabpanel" style="display:none;">
		<div class="bs-af-msg-h" id="bs_profile_messages">
			<p class="bs-af-load bs-fs14"><?php esc_html_e( 'Loading messages...', 'blazing-sun' ); ?></p>
		</div>
	</div>
	<?php if ( $bs_gdpr_enabled ) : ?>
	<!-- Privacy tab panel -->
	<div class="bs-af-pan bs-pv" data-bs-profile-panel="privacy" role="tabpanel" style="display:none;">

		<h4 class="bs-af-st"><?php esc_html_e( 'Your data', 'blazing-sun' ); ?></h4>
		<p class="bs-fs14"><?php esc_html_e( 'Everything this site stores that is linked to your account.', 'blazing-sun' ); ?></p>
		<div class="bs-pv-data" data-bs-privacy-data aria-live="polite">
			<p class="bs-af-load bs-fs14"><?php esc_html_e( 'Loading your data...', 'blazing-sun' ); ?></p>
		</div>

		<hr class="bs-af-div">
		<h4 class="bs-af-st"><?php esc_html_e( 'Profile details', 'blazing-sun' ); ?></h4>
		<p class="bs-fs14"><?php esc_html_e( 'Correct or complete your details at any time.', 'blazing-sun' ); ?></p>
		<form class="bs-pv-form" data-bs-privacy-details novalidate>
			<div class="bs-af-f">
				<label for="bs-pv-full-name" class="bs-af-l bs-fs14"><?php esc_html_e( 'Full name', 'blazing-sun' ); ?></label>
				<input type="text" id="bs-pv-full-name" class="bs-af-i bs-fs14" name="full_name" maxlength="200" autocomplete="name" value="<?php echo esc_attr( (string) ( $bs_gdpr_details['full_name'] ?? '' ) ); ?>">
			</div>
			<div class="bs-af-f">
				<label for="bs-pv-phone" class="bs-af-l bs-fs14"><?php esc_html_e( 'Phone', 'blazing-sun' ); ?></label>
				<input type="tel" id="bs-pv-phone" class="bs-af-i bs-fs14" name="phone" maxlength="40" autocomplete="tel" value="<?php echo esc_attr( (string) ( $bs_gdpr_details['phone'] ?? '' ) ); ?>">
			</div>
			<div class="bs-af-f">
				<label for="bs-pv-address" class="bs-af-l bs-fs14"><?php esc_html_e( 'Address', 'blazing-sun' ); ?></label>
				<textarea id="bs-pv-address" class="bs-af-i bs-pv-ta bs-fs14" name="address" rows="3" maxlength="500" autocomplete="street-address"><?php echo esc_textarea( (string) ( $bs_gdpr_details['address'] ?? '' ) ); ?></textarea>
			</div>
			<div class="bs-af-f">
				<label for="bs-pv-info" class="bs-af-l bs-fs14"><?php esc_html_e( 'Additional information (for example for prize delivery)', 'blazing-sun' ); ?></label>
				<textarea id="bs-pv-info" class="bs-af-i bs-pv-ta bs-fs14" name="info" rows="3" maxlength="2000"><?php echo esc_textarea( (string) ( $bs_gdpr_details['info'] ?? '' ) ); ?></textarea>
			</div>
			<label class="bs-pv-ok bs-fs14">
				<input type="checkbox" name="marketing_opt_in" value="1" <?php checked( ! empty( $bs_gdpr_details['marketing_opt_in'] ) ); ?>>
				<span>
					<?php esc_html_e( 'Send me news and offers by email', 'blazing-sun' ); ?>
					<?php if ( ! empty( $bs_gdpr_details['marketing_opt_in_at'] ) ) : ?>
						<?php /* translators: %s: date and time (UTC) */ ?>
						<small class="bs-pv-note"><?php echo esc_html( sprintf( __( 'Choice made on %s (UTC)', 'blazing-sun' ), (string) $bs_gdpr_details['marketing_opt_in_at'] ) ); ?></small>
					<?php endif; ?>
				</span>
			</label>
			<div class="bs-af-msgs" data-bs-privacy-details-msg role="status" aria-live="polite"></div>
			<button type="submit" class="bs-pv-btn"><?php esc_html_e( 'Save details', 'blazing-sun' ); ?></button>
		</form>

		<hr class="bs-af-div">
		<h4 class="bs-af-st"><?php esc_html_e( 'Download my data', 'blazing-sun' ); ?></h4>
		<p class="bs-fs14"><?php esc_html_e( 'A ZIP file with your data in a machine-readable file (JSON) and a page you can open in any browser (HTML).', 'blazing-sun' ); ?></p>
		<button type="button" class="bs-pv-btn" data-bs-privacy-download><?php esc_html_e( 'Download my data', 'blazing-sun' ); ?></button>

		<hr class="bs-af-div">
		<h4 class="bs-af-st"><?php esc_html_e( 'Consents', 'blazing-sun' ); ?></h4>
		<p class="bs-fs14"><?php esc_html_e( 'Review or withdraw the cookie permissions you gave.', 'blazing-sun' ); ?></p>
		<button type="button" class="bs-pv-btn" data-bs-consent-open><?php esc_html_e( 'Cookie settings', 'blazing-sun' ); ?></button>
		<h5 class="bs-pv-sh bs-fs14"><?php esc_html_e( 'Your cookie choices', 'blazing-sun' ); ?></h5>
		<div class="bs-pv-list" data-bs-privacy-consents aria-live="polite"
			data-bs-labels="
			<?php
			echo esc_attr(
				(string) wp_json_encode(
					array(
						'accept_all' => __( 'Accepted all', 'blazing-sun' ),
						'reject_all' => __( 'Rejected all', 'blazing-sun' ),
						'save'       => __( 'Saved choices', 'blazing-sun' ),
						'withdraw'   => __( 'Withdrew consent', 'blazing-sun' ),
						'gpc'        => __( 'Browser privacy signal', 'blazing-sun' ),
					)
				)
			);
			?>
							"
			data-bs-empty="<?php esc_attr_e( 'No cookie choices recorded while you were signed in.', 'blazing-sun' ); ?>"
			data-bs-cols="<?php echo esc_attr( (string) wp_json_encode( array( __( 'Date (UTC)', 'blazing-sun' ), __( 'Action', 'blazing-sun' ), __( 'Allowed', 'blazing-sun' ), __( 'Consent ID', 'blazing-sun' ) ) ) ); ?>"></div>
		<h5 class="bs-pv-sh bs-fs14"><?php esc_html_e( 'Accepted policies', 'blazing-sun' ); ?></h5>
		<div class="bs-pv-list" data-bs-privacy-acceptances aria-live="polite"
			data-bs-empty="<?php esc_attr_e( 'No policy acceptances recorded.', 'blazing-sun' ); ?>"
			data-bs-cols="<?php echo esc_attr( (string) wp_json_encode( array( __( 'Document', 'blazing-sun' ), __( 'Version', 'blazing-sun' ), __( 'Date (UTC)', 'blazing-sun' ) ) ) ); ?>"></div>

		<hr class="bs-af-div">
		<h4 class="bs-af-st"><?php esc_html_e( 'Requests', 'blazing-sun' ); ?></h4>
		<p class="bs-fs14"><?php esc_html_e( 'Ask us for something you cannot do here yourself. Downloading and deleting your data need no request: use the buttons on this page. We answer within one month.', 'blazing-sun' ); ?></p>
		<form class="bs-pv-form" data-bs-privacy-request novalidate>
			<div class="bs-af-f">
				<label for="bs-pv-req-type" class="bs-af-l bs-fs14"><?php esc_html_e( 'Type of request', 'blazing-sun' ); ?></label>
				<select id="bs-pv-req-type" class="bs-af-i bs-fs14" name="type" required>
					<option value="rectification"><?php esc_html_e( 'Correction of data I cannot edit myself', 'blazing-sun' ); ?></option>
					<option value="restriction"><?php esc_html_e( 'Restriction of processing', 'blazing-sun' ); ?></option>
					<option value="objection"><?php esc_html_e( 'Objection to processing', 'blazing-sun' ); ?></option>
					<option value="other"><?php esc_html_e( 'Other', 'blazing-sun' ); ?></option>
				</select>
			</div>
			<div class="bs-af-f">
				<label for="bs-pv-req-details" class="bs-af-l bs-fs14"><?php esc_html_e( 'Describe your request', 'blazing-sun' ); ?></label>
				<textarea id="bs-pv-req-details" class="bs-af-i bs-pv-ta bs-fs14" name="details" rows="4" maxlength="5000" required></textarea>
			</div>
			<div class="bs-af-msgs" data-bs-privacy-request-msg role="status" aria-live="polite"></div>
			<button type="submit" class="bs-pv-btn"><?php esc_html_e( 'Send request', 'blazing-sun' ); ?></button>
		</form>
		<h5 class="bs-pv-sh bs-fs14"><?php esc_html_e( 'Your requests', 'blazing-sun' ); ?></h5>
		<div class="bs-pv-list" data-bs-privacy-requests aria-live="polite"
			data-bs-labels="
			<?php
			echo esc_attr(
				(string) wp_json_encode(
					array(
						'unverified'  => __( 'Not confirmed', 'blazing-sun' ),
						'received'    => __( 'Received', 'blazing-sun' ),
						'in_progress' => __( 'In progress', 'blazing-sun' ),
						'extended'    => __( 'Extended', 'blazing-sun' ),
						'completed'   => __( 'Completed', 'blazing-sun' ),
						'rejected'    => __( 'Refused', 'blazing-sun' ),
					)
				)
			);
			?>
							"
			data-bs-empty="<?php esc_attr_e( 'You have not sent any requests.', 'blazing-sun' ); ?>"
			data-bs-cols="<?php echo esc_attr( (string) wp_json_encode( array( __( 'Reference', 'blazing-sun' ), __( 'Type', 'blazing-sun' ), __( 'Status', 'blazing-sun' ), __( 'Sent (UTC)', 'blazing-sun' ), __( 'Answer due (UTC)', 'blazing-sun' ), __( 'Answer', 'blazing-sun' ) ) ) ); ?>"></div>

		<hr class="bs-af-div">
		<h4 class="bs-af-st"><?php esc_html_e( 'Delete account', 'blazing-sun' ); ?></h4>
		<p class="bs-fs14"><?php esc_html_e( 'Deletes your account, your messages, your profile photo and your details. Your cookie and policy consent records are kept as proof but no longer linked to you. This cannot be undone.', 'blazing-sun' ); ?></p>
		<div class="bs-af-msgs" data-bs-privacy-msg role="alert" aria-live="polite"></div>
		<div class="bs-af-f">
			<label for="bs-privacy-pass" class="bs-af-l bs-fs14"><?php esc_html_e( 'Current Password', 'blazing-sun' ); ?></label>
			<input type="password" id="bs-privacy-pass" class="bs-af-i bs-fs14" autocomplete="current-password">
		</div>
		<label class="bs-pv-ok bs-fs14">
			<input type="checkbox" data-bs-privacy-confirm>
			<?php esc_html_e( 'I understand that my account and data will be permanently deleted.', 'blazing-sun' ); ?>
		</label>
		<button type="button" class="bs-af-sub bs-pv-del bs-df bs-aic bs-jcc bs-w100 bs-cur-p" data-bs-privacy-delete disabled
			data-bs-fail="<?php esc_attr_e( 'Something went wrong. Please try again.', 'blazing-sun' ); ?>">
			<span class="bs-af-sub-t"><?php esc_html_e( 'Delete my account', 'blazing-sun' ); ?></span>
		</button>
	</div>
	<?php endif; ?>
</div>
