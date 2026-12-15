<?php
/**
 * Shop settings of the source (PS_* names) → our settings (BS_* names).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration;

/**
 * A setting is copied when we have the same one (PS_X → BS_X saved or on one of our settings screens). Never copied:
 * secrets, addresses and switches of the old server, PHP serialized values. Settings that hold an id are rewritten
 * through the id map, and skipped when the row they point to was not copied.
 */
final class ConfigMap {

	/** Name parts of settings that belong to the old server or are secret. */
	private const DENY = '/_PASSWD$|PASSWORD|SECRET|_KEY|TOKEN|COOKIE|DOMAIN|_SSL|SMTP|MAIL_SERVER|MAIL_USER|MAIL_METHOD|MULTISHOP|WEBSERVICE|_URL$|BASE_URI|MEDIA_SERVER|LANG_DEFAULT|PS_INSTALL|VERSION/';

	/** Settings the WordPress site already has (its name, shown on documents and emails): never taken from the old shop. */
	private const SITE_OWN = array( 'PS_SHOP_NAME' );

	/** Settings that hold an id: name => table. */
	private const IDS = array(
		'PS_COUNTRY_DEFAULT'    => 'country',
		'PS_SHOP_COUNTRY_ID'    => 'country',
		'PS_SHOP_STATE_ID'      => 'state',
		'PS_CURRENCY_DEFAULT'   => 'currency',
		'PS_CUSTOMER_GROUP'     => 'group',
		'PS_GUEST_GROUP'        => 'group',
		'PS_UNIDENTIFIED_GROUP' => 'group',
		'PS_CARRIER_DEFAULT'    => 'carrier',
		'PS_HOME_CATEGORY'      => 'category',
		'PS_ROOT_CATEGORY'      => 'category',
		'PS_TAX_DEFAULT'        => 'tax',
	);

	/**
	 * The value of each setting for shop 1 (shop value over group value over global value), in the chosen language.
	 *
	 * @param array<int,array<string,mixed>> $rows Rows of the configuration table.
	 * @param array<string,string>           $lang id_configuration => value of configuration_lang in the chosen language.
	 * @return array<string,string> name => value
	 */
	public static function values( array $rows, array $lang ): array {
		$values = array();
		$ranks  = array();
		foreach ( $rows as $row ) {
			$shop  = (int) ( $row['id_shop'] ?? 0 );
			$group = (int) ( $row['id_shop_group'] ?? 0 );
			if ( $shop > 1 || $group > 1 ) {
				continue;
			}
			$rank = 1 === $shop ? 2 : ( 1 === $group ? 1 : 0 );
			$name = (string) $row['name'];
			if ( $rank >= ( $ranks[ $name ] ?? -1 ) ) {
				$ranks[ $name ]  = $rank;
				$values[ $name ] = (string) ( $lang[ (string) ( $row['id_configuration'] ?? '' ) ] ?? $row['value'] ?? '' );
			}
		}

		return $values;
	}

	/**
	 * Our settings from the source's, and the source settings left out with the reason.
	 *
	 * @param array<string,string> $values Source name => value.
	 * @param string[]             $ours   Setting names we have.
	 * @param IdMap                $map    Id map.
	 * @param bool                 $dry    Dry run: nothing is copied yet, ids are not checked.
	 * @return array{values:array<string,string>,skipped:array<string,string>}
	 */
	public static function convert( array $values, array $ours, IdMap $map, bool $dry = false ): array {
		$out     = array();
		$skipped = array();
		foreach ( $values as $name => $value ) {
			$target = str_starts_with( $name, 'PS_' ) ? 'BS_' . substr( $name, 3 ) : '';
			$entity = self::IDS[ $name ] ?? ( str_starts_with( $name, 'PS_OS_' ) ? 'order_state' : null );
			if ( '' === $target || ! in_array( $target, $ours, true ) ) {
				$skipped[ $name ] = __( 'BS Store has no such setting.', 'bs-store' );
			} elseif ( in_array( $name, self::SITE_OWN, true ) ) {
				$skipped[ $name ] = __( 'The site keeps its own name.', 'bs-store' );
			} elseif ( 1 === preg_match( self::DENY, $name ) ) {
				$skipped[ $name ] = __( 'Belongs to the old server or is secret.', 'bs-store' );
			} elseif ( is_serialized( $value ) ) {
				$skipped[ $name ] = __( 'PHP serialized value, never read.', 'bs-store' );
			} elseif ( null !== $entity && ! $dry && null === $map->get( $entity, $value ) ) {
				$skipped[ $name ] = __( 'Points to a row that was not copied.', 'bs-store' );
			} else {
				$out[ $target ] = null === $entity || $dry ? $value : (string) $map->get( $entity, $value );
			}
		}

		return array(
			'values'  => $out,
			'skipped' => $skipped,
		);
	}
}
