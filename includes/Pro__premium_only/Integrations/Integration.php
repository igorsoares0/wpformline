<?php
/**
 * Contract for an integration (webhook, Mailchimp, Google Sheets…).
 *
 * @package Formline
 */

namespace Formline\Pro\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * An integration sanitizes its own settings and delivers one entry.
 */
interface Integration {

	/**
	 * Type slug stored in the schema.
	 *
	 * @return string
	 */
	public function type();

	/**
	 * Sanitizes the type-specific settings.
	 *
	 * @param array<string, mixed> $raw Raw settings.
	 * @return array<string, mixed>
	 */
	public function sanitize( array $raw );

	/**
	 * Sends one entry.
	 *
	 * @param array<string, mixed> $config  Sanitized settings.
	 * @param array<string, mixed> $payload See Integrations::payload().
	 * @return array{status: string, code: int, message: string, retry: bool} status: sent|failed|skipped.
	 */
	public function deliver( array $config, array $payload );
}
