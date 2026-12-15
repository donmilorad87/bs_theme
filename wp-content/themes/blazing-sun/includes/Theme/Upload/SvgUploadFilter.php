<?php
/**
 * SvgUploadFilter — whitelists SVG uploads for administrators.
 *
 * @package BlazingSun\Theme\Upload
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Upload;

use BlazingSun\Hooks\HookSubscriberInterface;

final class SvgUploadFilter implements HookSubscriberInterface {

	public function get_subscribed_hooks(): array {
		return array(
			'upload_mimes' => array( 'allow_svg_upload', 10, 1 ),
		);
	}

	public function allow_svg_upload( mixed $mimes ): array {
		if ( ! is_array( $mimes ) ) {
			$mimes = array();
		}
		if ( ! current_user_can( 'upload_files' ) ) {
			return $mimes;
		}
		$mimes['svg']  = 'image/svg+xml';
		$mimes['svgz'] = 'image/svg+xml';
		return $mimes;
	}
}
