<?php
/**
 * Submission pipeline.
 *
 * @package Formline
 */

namespace Formline\Submission;

use Formline\Entries\Repository;
use Formline\Render\SmartTags;
use Formline\Schema\Schema;
use Formline\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a raw submission into an entry, following the flow described in the SDD.
 * Transport-agnostic: the REST controller maps the outcome to an HTTP response.
 */
final class Handler {

	const OUTCOME_SUCCESS   = 'success';
	const OUTCOME_SPAM      = 'spam';
	const OUTCOME_INVALID   = 'invalid';
	const OUTCOME_NOT_FOUND = 'not_found';
	const OUTCOME_ERROR     = 'error';

	const OUTCOME_RATE_LIMITED = 'rate_limited';

	/**
	 * Message for a person who sent too many submissions in a minute.
	 *
	 * @return string
	 */
	public static function rate_limit_message() {
		return __( 'Too many submissions from your connection. Please wait a minute and try again.', 'formline' );
	}

	/**
	 * Entry storage.
	 *
	 * @var Repository
	 */
	private $entries;

	/**
	 * Constructor.
	 *
	 * @param Repository|null $entries Entry repository.
	 */
	public function __construct( $entries = null ) {
		$this->entries = $entries ? $entries : new Repository();
	}

	/**
	 * Processes a submission.
	 *
	 * @param int                  $form_id Form ID.
	 * @param array<string, mixed> $params  Request body params (unslashed).
	 * @return array<string, mixed> `outcome` plus `confirmation`, `errors`, `entry_id` or `error` depending on it.
	 */
	public function submit( $form_id, array $params ) {
		// 1. Only active forms accept submissions.
		$schema = Schema::load( $form_id, true );
		if ( ! $schema ) {
			return array( 'outcome' => self::OUTCOME_NOT_FOUND );
		}

		$ip       = Antispam::client_ip();
		$ip_hash  = Antispam::hash_ip( $ip );
		$page_url = self::source_url( $params );
		$input    = isset( $params['formline'] ) && is_array( $params['formline'] ) ? $params['formline'] : array();

		/**
		 * Filters the raw answers keyed by field id (e.g. to add uploaded files).
		 *
		 * @param array<string, mixed> $input  Raw answers.
		 * @param array<string, mixed> $params Request params (`_files` holds $_FILES-style uploads).
		 * @param Schema               $form   Form schema.
		 */
		$input = (array) apply_filters( 'formline_submission_input', $input, $params, $schema );

		// 2. Built-in antispam layers. Spam always looks like a success to the sender.
		$spam_reason = Antispam::check( $schema->form_id(), $params, $ip_hash, (int) $schema->setting_or_global( 'rateLimit', 'rate_limit' ) );

		// Over the limit: say so instead of faking a success, so a person knows to retry. Every request
		// over the limit gets this answer, bot or not (see Antispam::check()).
		if ( 'rate_limit' === $spam_reason ) {
			return array( 'outcome' => self::OUTCOME_RATE_LIMITED );
		}

		// 2b. Optional challenge. A failed challenge is not silent: a real person may need to retry.
		$provider = Captcha::active_provider( $schema->settings()['challenge'] );
		if ( null === $spam_reason && 'none' !== $provider ) {
			$token_key = Captcha::token_key( $provider );
			$token     = isset( $params[ $token_key ] ) && is_string( $params[ $token_key ] ) ? $params[ $token_key ] : '';
			if ( ! Captcha::verify( $provider, $token, $ip ) ) {
				return array(
					'outcome' => self::OUTCOME_INVALID,
					'errors'  => array( '_form' => __( 'We couldn’t confirm you’re human. Please try again.', 'formline' ) ),
				);
			}
		}

		// 3. Visibility (conditional logic lives in the Pro add-on and filters this list).
		$fields = $schema->fields();

		/**
		 * Filters the fields that take part in this submission. Fields removed here are neither validated nor stored.
		 *
		 * @param array<int, array<string, mixed>> $fields Fields.
		 * @param array<string, mixed>             $input  Raw values keyed by field id.
		 * @param Schema                           $form   Form schema.
		 */
		$fields = (array) apply_filters( 'formline_submission_fields', $fields, $input, $schema );

		// 4. Sanitize and validate against the server schema.
		$result = Validator::validate( $fields, $input );
		$values = $result['values'];

		if ( null === $spam_reason && Settings::get( 'use_comment_blocklist' ) && Antispam::matches_blocklist( $values ) ) {
			$spam_reason = 'blocklist';
		}

		if ( null === $spam_reason ) {
			/**
			 * Filters whether a submission is spam (e.g. Akismet integration).
			 *
			 * @param bool                 $is_spam Default false.
			 * @param array<string, mixed> $values  Sanitized values keyed by field id.
			 * @param Schema               $form    Form schema.
			 */
			if ( apply_filters( 'formline_is_spam', false, $values, $schema ) ) {
				$spam_reason = 'filter';
			}
		}

		$meta = array(
			'user_id'        => get_current_user_id(),
			'ip_hash'        => Settings::get( 'store_ip' ) ? $ip_hash : '',
			'user_agent'     => Settings::get( 'store_user_agent' ) ? self::user_agent() : '',
			'source_url'     => $page_url,
			'schema_version' => $schema->version(),
		);

		if ( null !== $spam_reason ) {
			if ( 'mark' === $schema->setting_or_global( 'spamAction', 'spam_action' ) ) {
				$this->entries->create( $schema->form_id(), $values, array_merge( $meta, array( 'status' => 'spam' ) ) );
			}
			return array(
				'outcome'      => self::OUTCOME_SPAM,
				'reason'       => $spam_reason,
				// Same confirmation a real submission would get, so bots can't tell they were caught.
				'confirmation' => $this->confirmation( $schema, $values, null, $page_url ),
			);
		}

		$errors = $result['errors'];

		/**
		 * Filters validation errors, for extra validation rules.
		 *
		 * @param array<string, string> $errors Messages keyed by field id.
		 * @param array<string, mixed>  $values Sanitized values keyed by field id.
		 * @param Schema                $form   Form schema.
		 */
		$errors = (array) apply_filters( 'formline_validate_submission', $errors, $values, $schema );
		if ( $errors ) {
			return array(
				'outcome' => self::OUTCOME_INVALID,
				'errors'  => array_map( 'strval', $errors ),
			);
		}

		/**
		 * Filters the values right before they are stored.
		 *
		 * @param array<string, mixed>             $values Values keyed by field id.
		 * @param Schema                           $form   Form schema.
		 * @param array<int, array<string, mixed>> $fields Fields that took part in this submission
		 *                                                 (hidden and skipped ones are left out).
		 */
		$values = (array) apply_filters( 'formline_before_save_entry', $values, $schema, $fields );

		/**
		 * Filters an error that stops the entry from being stored, e.g. an upload that couldn't be saved.
		 *
		 * @param \WP_Error|null       $error  Default null.
		 * @param array<string, mixed> $values Values keyed by field id.
		 * @param Schema               $form   Form schema.
		 */
		$save_error = apply_filters( 'formline_save_entry_error', null, $values, $schema );
		if ( is_wp_error( $save_error ) ) {
			return array(
				'outcome' => self::OUTCOME_ERROR,
				'error'   => $save_error,
			);
		}

		// 5. Store entry and values in one transaction.
		$entry_id = $this->entries->create( $schema->form_id(), $values, $meta );
		if ( is_wp_error( $entry_id ) ) {
			return array(
				'outcome' => self::OUTCOME_ERROR,
				'error'   => $entry_id,
			);
		}

		/**
		 * Fires after an entry is stored. Notifications and integrations hook here.
		 *
		 * @param int                  $entry_id Entry ID.
		 * @param array<string, mixed> $values   Values keyed by field id.
		 * @param Schema               $form     Form schema.
		 */
		do_action( 'formline_entry_created', $entry_id, $values, $schema );

		return array(
			'outcome'      => self::OUTCOME_SUCCESS,
			'entry_id'     => $entry_id,
			'confirmation' => $this->confirmation(
				$schema,
				$values,
				array(
					'id'     => $entry_id,
					'values' => $values,
				),
				$page_url
			),
		);
	}

	/**
	 * Builds the confirmation payload: `{type: message, html}` or `{type: redirect, url}`.
	 *
	 * @param Schema                    $schema   Schema.
	 * @param array<string, mixed>      $values   Values keyed by field id.
	 * @param array<string, mixed>|null $entry    Stored entry (`id`, `values`), null for spam.
	 * @param string                    $page_url Source page.
	 * @return array<string, string>
	 */
	private function confirmation( Schema $schema, array $values, $entry, $page_url ) {
		$settings = $schema->confirmation();
		$context  = array(
			'schema'   => $schema,
			'values'   => $values,
			'entry_id' => $entry ? $entry['id'] : 0,
			'page_url' => $page_url,
		);

		if ( 'redirect' === $settings['type'] && '' !== $settings['redirectUrl'] ) {
			$confirmation = array(
				'type' => 'redirect',
				'url'  => esc_url_raw( SmartTags::replace( $settings['redirectUrl'], $context, 'url' ) ),
			);
		} else {
			$confirmation = array(
				'type' => 'message',
				'html' => wp_kses_post( SmartTags::replace( $settings['message'], $context, 'html' ) ),
			);
		}

		/**
		 * Filters the confirmation sent back to the visitor.
		 *
		 * @param array<string, string>     $confirmation `{type, html}` or `{type, url}`.
		 * @param array<string, mixed>|null $entry        Stored entry, or null for spam.
		 * @param Schema                    $form         Form schema.
		 */
		return (array) apply_filters( 'formline_confirmation', $confirmation, $entry, $schema );
	}

	/**
	 * Page the form was submitted from (same-site URLs only).
	 *
	 * @param array<string, mixed> $params Request params.
	 * @return string
	 */
	private static function source_url( array $params ) {
		$url = isset( $params['_formline_source'] ) && is_string( $params['_formline_source'] ) ? $params['_formline_source'] : '';
		if ( '' === $url ) {
			$url = (string) wp_get_raw_referer();
		}
		$url = wp_validate_redirect( esc_url_raw( $url ), '' );
		return remove_query_arg( array( 'formline_status', 'formline_form' ), $url );
	}

	/**
	 * Request user agent.
	 *
	 * @return string
	 */
	private static function user_agent() {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	}
}
