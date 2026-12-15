<?php
/**
 * Notifications menu: the channels (email, SMS providers, push, connectors), the message templates and the log.
 * Its own section, not under Customers: order emails, abandoned-cart reminders, booking and marketplace messages
 * all go through it.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Sections;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\Pages\NotifyChannelsPage;
use BlazingSun\Store\Admin\Pages\NotifyLogPage;
use BlazingSun\Store\Admin\Pages\NotifyTemplatesPage;
use BlazingSun\Store\Admin\SettingsScreen;

/**
 * Notifications section.
 */
final class Notifications {

	/**
	 * Section description.
	 *
	 * @return array{title:string,icon:string,position:int,screens:array<int,CrudScreen|SettingsScreen|CustomScreen>}
	 */
	public static function section(): array {
		return array(
			'title'    => __( 'Notifications', 'bs-store' ),
			'icon'     => 'dashicons-megaphone',
			'position' => 35,
			'screens'  => array(
				new CustomScreen( NotifyChannelsPage::SLUG, __( 'Channels', 'bs-store' ), NotifyChannelsPage::class ),
				new CustomScreen( NotifyTemplatesPage::SLUG, __( 'Message templates', 'bs-store' ), NotifyTemplatesPage::class ),
				new CustomScreen( NotifyLogPage::SLUG, __( 'Message log', 'bs-store' ), NotifyLogPage::class ),
			),
		);
	}
}
