<?php
/**
 * ContactFormSanitizer — scrubs the JSON payload submitted by the admin
 * contact-form builder into a strictly-typed config that the renderer
 * can trust.
 *
 * Extracted from ThemeSettings::sanitize_contact_form_payload +
 * sanitize_contact_form_fields so the controller remains focused on AJAX
 * orchestration and this class owns the input-shape knowledge.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

use BlazingSun\Cpt\ContactFormCpt;

final class ContactFormSanitizer {

	private const ALLOWED_TYPES = array(
		'text',
		'email',
		'tel',
		'url',
		'number',
		'textarea',
		'select',
		'radio',
		'checkbox',
		'checkbox_group',
		'range',
		'date',
		'file',
		'hidden',
	);

	private const ALLOWED_OPERATORS = array(
		'equals',
		'not_equals',
		'contains',
		'greater',
		'less',
		'checked',
		'not_checked',
	);

	private const OPTION_TYPES = array( 'select', 'radio', 'checkbox_group' );
	private const MAX_OPTIONS  = 200;
	private const MAX_RULES    = 50;

	/**
	 * @param array<string, mixed> $payload
	 * @return array{settings: array<string, mixed>, fields: array<int, array<string, mixed>>}
	 */
	public function sanitize( array $payload, bool $email_enabled ): array {
		return array(
			'settings' => $this->sanitize_settings( is_array( $payload['settings'] ?? null ) ? $payload['settings'] : array(), $email_enabled ),
			'fields'   => $this->sanitize_fields( is_array( $payload['fields'] ?? null ) ? $payload['fields'] : array() ),
		);
	}

	/**
	 * @param array<string, mixed> $settings_raw
	 * @return array<string, mixed>
	 */
	private function sanitize_settings( array $settings_raw, bool $email_enabled ): array {
		$emails = array();
		if ( $email_enabled && is_array( $settings_raw['emails'] ?? null ) ) {
			$count = 0;
			foreach ( $settings_raw['emails'] as $email ) {
				if ( $count >= ContactFormCpt::MAX_EMAILS ) {
					break;
				}
				++$count;
				$clean = sanitize_email( (string) $email );
				if ( is_email( $clean ) ) {
					$emails[] = $clean;
				}
			}
		}

		$file_uploads_raw = is_array( $settings_raw['file_uploads'] ?? null ) ? $settings_raw['file_uploads'] : array();
		$s3_raw           = is_array( $file_uploads_raw['s3'] ?? null ) ? $file_uploads_raw['s3'] : array();

		return array(
			'emails'          => $emails,
			'logged_in_only'  => ! empty( $settings_raw['logged_in_only'] ),
			'captcha_enabled' => ! empty( $settings_raw['captcha_enabled'] ),
			'file_uploads'    => array(
				'enabled' => ! empty( $file_uploads_raw['enabled'] ),
				'storage' => ( isset( $file_uploads_raw['storage'] ) && 's3' === $file_uploads_raw['storage'] ) ? 's3' : 'wordpress',
				's3'      => array(
					'bucket'     => isset( $s3_raw['bucket'] ) ? sanitize_text_field( (string) $s3_raw['bucket'] ) : '',
					'access_key' => isset( $s3_raw['access_key'] ) ? sanitize_text_field( (string) $s3_raw['access_key'] ) : '',
					'secret_key' => isset( $s3_raw['secret_key'] ) ? sanitize_text_field( (string) $s3_raw['secret_key'] ) : '',
				),
			),
		);
	}

	/**
	 * @param array<int, mixed> $fields_raw
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_fields( array $fields_raw ): array {
		$out   = array();
		$count = 0;

		foreach ( $fields_raw as $field ) {
			if ( $count >= ContactFormCpt::MAX_FIELDS ) {
				break;
			}
			if ( ! is_array( $field ) ) {
				continue;
			}

			$name = isset( $field['name'] ) ? sanitize_key( (string) $field['name'] ) : '';
			if ( '' === $name ) {
				continue;
			}

			$type  = ( isset( $field['type'] ) && in_array( $field['type'], self::ALLOWED_TYPES, true ) ) ? (string) $field['type'] : 'text';
			$label = isset( $field['label'] ) ? sanitize_text_field( (string) $field['label'] ) : '';
			if ( '' === $label ) {
				$label = $name;
			}

			$out[] = array(
				'id'          => isset( $field['id'] ) ? sanitize_key( (string) $field['id'] ) : $name,
				'type'        => $type,
				'label'       => $label,
				'name'        => $name,
				'placeholder' => isset( $field['placeholder'] ) ? sanitize_text_field( (string) $field['placeholder'] ) : '',
				'required'    => ! empty( $field['required'] ),
				'options'     => $this->sanitize_options( $type, is_array( $field['options'] ?? null ) ? $field['options'] : array() ),
				'conditions'  => $this->sanitize_conditions( is_array( $field['conditions'] ?? null ) ? $field['conditions'] : array() ),
				'min'         => isset( $field['min'] ) ? sanitize_text_field( (string) $field['min'] ) : '',
				'max'         => isset( $field['max'] ) ? sanitize_text_field( (string) $field['max'] ) : '',
				'step'        => isset( $field['step'] ) ? sanitize_text_field( (string) $field['step'] ) : '',
				'default'     => isset( $field['default'] ) ? sanitize_text_field( (string) $field['default'] ) : '',
				'accept'      => isset( $field['accept'] ) ? sanitize_text_field( (string) $field['accept'] ) : '',
			);
			++$count;
		}
		return $out;
	}

	/**
	 * @param array<int, mixed> $options_raw
	 * @return array<int, array{value:string,label:string}>
	 */
	private function sanitize_options( string $type, array $options_raw ): array {
		if ( ! in_array( $type, self::OPTION_TYPES, true ) ) {
			return array();
		}

		$out   = array();
		$count = 0;
		foreach ( $options_raw as $opt ) {
			if ( $count >= self::MAX_OPTIONS ) {
				break;
			}
			++$count;
			if ( ! is_array( $opt ) ) {
				continue;
			}
			$value = isset( $opt['value'] ) ? sanitize_text_field( (string) $opt['value'] ) : '';
			$label = isset( $opt['label'] ) ? sanitize_text_field( (string) $opt['label'] ) : '';
			if ( '' === $value && '' === $label ) {
				continue;
			}
			if ( '' === $value ) {
				$value = $label;
			}
			if ( '' === $label ) {
				$label = $value;
			}
			$out[] = array(
				'value' => $value,
				'label' => $label,
			);
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $conditions_raw
	 * @return array{enabled:bool, relation:string, rules:array<int, array<string, string>>}
	 */
	private function sanitize_conditions( array $conditions_raw ): array {
		$rules_raw = is_array( $conditions_raw['rules'] ?? null ) ? $conditions_raw['rules'] : array();
		$rules     = array();
		$count     = 0;

		foreach ( $rules_raw as $rule ) {
			if ( $count >= self::MAX_RULES ) {
				break;
			}
			++$count;
			if ( ! is_array( $rule ) ) {
				continue;
			}
			$field = isset( $rule['field'] ) ? sanitize_key( (string) $rule['field'] ) : '';
			if ( '' === $field ) {
				continue;
			}
			$operator = ( isset( $rule['operator'] ) && in_array( $rule['operator'], self::ALLOWED_OPERATORS, true ) ) ? (string) $rule['operator'] : 'equals';
			$rules[]  = array(
				'field'    => $field,
				'operator' => $operator,
				'value'    => isset( $rule['value'] ) ? sanitize_text_field( (string) $rule['value'] ) : '',
			);
		}

		return array(
			'enabled'  => ! empty( $conditions_raw['enabled'] ),
			'relation' => ( isset( $conditions_raw['relation'] ) && 'any' === $conditions_raw['relation'] ) ? 'any' : 'all',
			'rules'    => $rules,
		);
	}
}
