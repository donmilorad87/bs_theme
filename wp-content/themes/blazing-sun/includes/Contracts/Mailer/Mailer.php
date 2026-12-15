<?php
/**
 * Mailer contract — single boundary for outbound email.
 *
 * @package BlazingSun\Contracts\Mailer
 */

declare(strict_types=1);

namespace BlazingSun\Contracts\Mailer;

use BlazingSun\ValueObjects\MailMessage;

interface Mailer {

	public function send( MailMessage $message ): bool;
}
