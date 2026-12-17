<?php
/**
 * Template Part: Registration Form
 *
 * @package BlazingSun
 */

assert( function_exists( 'esc_html__' ), 'esc_html__ must exist' );
assert( function_exists( 'esc_attr__' ), 'esc_attr__ must exist' );

$bs_reg_gdpr = \BlazingSun\Gdpr\GdprSettings::enabled();
?>
<div class="bs-af bs-af-reg" role="form" aria-label="<?php esc_attr_e( 'Registration form', 'blazing-sun' ); ?>">
	<div class="bs-af-h bs-df bs-jcsb bs-aic">
		<h3 class="bs-af-t bs-m0"><?php esc_html_e( 'Create Account', 'blazing-sun' ); ?></h3>
	</div>

	<div class="bs-af-msgs" role="alert" aria-live="polite"></div>

	<div class="bs-af-fs">
		<div class="bs-af-f">
			<label for="bs-reg-user" class="bs-af-l bs-fs14"><?php esc_html_e( 'Username', 'blazing-sun' ); ?><span class="bs-af-req" aria-hidden="true">*</span></label>
			<input type="text" id="bs-reg-user" class="bs-af-i bs-fs14" name="username"
					autocomplete="username" required
					data-bs-validate-required="true"
					data-bs-validate-username="true">
			<div class="bs-af-val bs-af-val-h" aria-live="polite">
				<div class="bs-af-r bs-df bs-aic" data-rule="username-min"><?php esc_html_e( 'At least 4 characters', 'blazing-sun' ); ?></div>
				<div class="bs-af-r bs-df bs-aic" data-rule="username-chars"><?php esc_html_e( 'Only letters, numbers, -, _, .', 'blazing-sun' ); ?></div>
				<div class="bs-af-r bs-df bs-aic" data-rule="username-special"><?php esc_html_e( 'Max 2 special characters (-, _, .)', 'blazing-sun' ); ?></div>
			</div>
		</div>
		<div class="bs-af-f">
			<label for="bs-reg-email" class="bs-af-l bs-fs14"><?php esc_html_e( 'Email', 'blazing-sun' ); ?><span class="bs-af-req" aria-hidden="true">*</span></label>
			<input type="email" id="bs-reg-email" class="bs-af-i bs-fs14" name="email"
					autocomplete="email" required
					data-bs-validate-required="true"
					data-bs-validate-email="true">
			<div class="bs-af-val bs-af-val-h" aria-live="polite">
				<div class="bs-af-r bs-df bs-aic" data-rule="email-format"><?php esc_html_e( 'Please enter a valid email address', 'blazing-sun' ); ?></div>
			</div>
		</div>
		<div class="bs-af-nr bs-df">
			<div class="bs-af-f">
				<label for="bs-reg-first" class="bs-af-l bs-fs14"><?php esc_html_e( 'First Name', 'blazing-sun' ); ?><span class="bs-af-req" aria-hidden="true">*</span></label>
				<input type="text" id="bs-reg-first" class="bs-af-i bs-fs14" name="first_name"
						autocomplete="given-name" required
						data-bs-validate-required="true">
				<div class="bs-af-val bs-af-val-h" aria-live="polite">
					<div class="bs-af-r bs-df bs-aic" data-rule="required"><?php esc_html_e( 'This field is required', 'blazing-sun' ); ?></div>
				</div>
			</div>
			<div class="bs-af-f">
				<label for="bs-reg-last" class="bs-af-l bs-fs14"><?php esc_html_e( 'Last Name', 'blazing-sun' ); ?><span class="bs-af-req" aria-hidden="true">*</span></label>
				<input type="text" id="bs-reg-last" class="bs-af-i bs-fs14" name="last_name"
						autocomplete="family-name" required
						data-bs-validate-required="true">
				<div class="bs-af-val bs-af-val-h" aria-live="polite">
					<div class="bs-af-r bs-df bs-aic" data-rule="required"><?php esc_html_e( 'This field is required', 'blazing-sun' ); ?></div>
				</div>
			</div>
		</div>
		<div class="bs-af-f">
			<label for="bs-reg-pass" class="bs-af-l bs-fs14"><?php esc_html_e( 'Password', 'blazing-sun' ); ?><span class="bs-af-req" aria-hidden="true">*</span></label>
			<div class="bs-af-pw">
				<input type="password" id="bs-reg-pass" class="bs-af-i bs-fs14" name="password"
						autocomplete="new-password" required
						data-bs-validate-required="true"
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
			<label for="bs-reg-pass-confirm" class="bs-af-l bs-fs14"><?php esc_html_e( 'Confirm Password', 'blazing-sun' ); ?><span class="bs-af-req" aria-hidden="true">*</span></label>
			<div class="bs-af-pw">
				<input type="password" id="bs-reg-pass-confirm" class="bs-af-i bs-fs14" name="password_confirm"
						autocomplete="new-password" required
						data-bs-validate-required="true"
						data-bs-validate-match="password">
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

	<?php if ( $bs_reg_gdpr ) : ?>
		<?php
		$bs_reg_policies = new \BlazingSun\Gdpr\Policies();
		$bs_reg_terms_v  = $bs_reg_policies->current_version( 'terms' );
		$bs_reg_priv_v   = $bs_reg_policies->current_version( 'privacy' );
		$bs_reg_age      = (int) \BlazingSun\Gdpr\GdprSettings::get()['minimum_age'];
		$bs_reg_priv_url = get_privacy_policy_url();
		?>
		<div class="bs-af-ag">
			<label class="bs-af-ag-l bs-df bs-aic bs-fs14">
				<input type="checkbox" class="bs-af-ag-c" name="accept_terms" required
						data-bs-validate-required="true"
						data-bs-validate-agree="true">
				<span>
				<?php
				printf(
					/* translators: 1: opening <a> tag for the terms link, 2: closing </a>, 3: terms version such as " (v2)" or empty, 4: opening <a> tag for the privacy policy link, 5: privacy policy version such as " (v3)" or empty */
					esc_html__( 'I accept the %1$sTerms and Conditions%2$s%3$s and the %4$sPrivacy Policy%2$s%5$s', 'blazing-sun' ),
					'<a href="' . esc_url( bs_get_page_url_by_slug( 'terms-and-conditions' ) ) . '" target="_blank" class="bs-af-lk">',
					'</a>',
					esc_html( $bs_reg_terms_v > 0 ? ' (v' . $bs_reg_terms_v . ')' : '' ),
					'<a href="' . esc_url( $bs_reg_priv_url ? $bs_reg_priv_url : '#' ) . '" target="_blank" class="bs-af-lk">',
					esc_html( $bs_reg_priv_v > 0 ? ' (v' . $bs_reg_priv_v . ')' : '' )
				);
				?>
				</span>
			</label>
			<div class="bs-af-val bs-af-val-h" aria-live="polite">
				<div class="bs-af-r bs-df bs-aic" data-rule="agree-required"><?php esc_html_e( 'You must accept the Terms and Conditions and the Privacy Policy', 'blazing-sun' ); ?></div>
			</div>
		</div>
		<div class="bs-af-ag">
			<label class="bs-af-ag-l bs-df bs-aic bs-fs14">
				<input type="checkbox" class="bs-af-ag-c" name="confirm_age" required
						data-bs-validate-required="true"
						data-bs-validate-agree="true">
				<?php /* translators: %d: minimum age in years */ ?>
				<span><?php echo esc_html( sprintf( __( 'I am at least %d years old', 'blazing-sun' ), $bs_reg_age ) ); ?></span>
			</label>
			<div class="bs-af-val bs-af-val-h" aria-live="polite">
				<?php /* translators: %d: minimum age in years */ ?>
				<div class="bs-af-r bs-df bs-aic" data-rule="agree-required"><?php echo esc_html( sprintf( __( 'You must be at least %d years old to register', 'blazing-sun' ), $bs_reg_age ) ); ?></div>
			</div>
		</div>
		<div class="bs-af-ag">
			<label class="bs-af-ag-l bs-df bs-aic bs-fs14">
				<input type="checkbox" class="bs-af-ag-c" name="marketing_opt_in">
				<span><?php esc_html_e( 'Send me news and offers by email (optional)', 'blazing-sun' ); ?></span>
			</label>
		</div>
	<?php else : ?>
		<div class="bs-af-ag">
			<label class="bs-af-ag-l bs-df bs-aic bs-fs14">
				<input type="checkbox" class="bs-af-ag-c"
						data-bs-validate-required="true"
						data-bs-validate-agree="true">
				<span>
				<?php
					printf(
						/* translators: %s: opening and closing <a> tag for terms link */
						esc_html__( 'I agree to the %1$sTerms and Conditions%2$s', 'blazing-sun' ),
						'<a href="' . esc_url( bs_get_page_url_by_slug( 'terms-and-conditions' ) ) . '" target="_blank" class="bs-af-lk">',
						'</a>'
					);
				?>
				</span>
			</label>
			<div class="bs-af-val bs-af-val-h" aria-live="polite">
				<div class="bs-af-r bs-df bs-aic" data-rule="agree-required"><?php esc_html_e( 'You must agree to the Terms and Conditions', 'blazing-sun' ); ?></div>
			</div>
		</div>
	<?php endif; ?>

	<?php get_template_part( 'template-parts/gdpr/privacy-notice' ); ?>

	<button type="button" class="bs-af-sub bs-df bs-aic bs-jcc bs-w100 bs-cur-p bs-af-sub-d" data-blazing-sun-auth-action="register" disabled>
		<span class="bs-af-sub-t"><?php esc_html_e( 'Create Account', 'blazing-sun' ); ?></span>
	</button>

</div>
