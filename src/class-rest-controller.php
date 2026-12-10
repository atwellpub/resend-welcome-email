<?php
/**
 * REST route the profile screen sends through.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * POST /resend-welcome-email/v1/users/{id}/send
 *
 * Lets the profile screen send without leaving the page, so unsaved edits
 * on that screen are kept. Cookie requests need core's wp_rest nonce, which
 * wp.apiFetch adds; without it WordPress treats the request as logged out.
 *
 * @since 2.0.0
 */
final class Rest_Controller {

	/**
	 * Route namespace.
	 */
	public const ROUTE_NAMESPACE = 'resend-welcome-email/v1';

	/**
	 * Sends welcome emails and decides who may send them.
	 *
	 * @var Welcome_Email
	 */
	private Welcome_Email $welcome_email;

	/**
	 * Copy for each outcome.
	 *
	 * @var Messages
	 */
	private Messages $messages;

	/**
	 * Sets up the controller.
	 *
	 * @param Welcome_Email $welcome_email Welcome email service.
	 * @param Messages      $messages      Copy for each outcome.
	 */
	public function __construct( Welcome_Email $welcome_email, Messages $messages ) {
		$this->welcome_email = $welcome_email;
		$this->messages      = $messages;
	}

	/**
	 * Registers the route when the REST API starts.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the route.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/users/(?P<id>[\d]+)/send',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'send' ),
				'permission_callback' => array( $this, 'can_send' ),
				'args'                => array(
					'id' => array(
						'description' => __( 'ID of the user to send the welcome email to.', 'resend-welcome-email' ),
						'type'        => 'integer',
						'minimum'     => 1,
						'required'    => true,
					),
				),
			)
		);
	}

	/**
	 * Whether the current user may send to the user in the route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 *
	 * @return bool Whether the request may go ahead.
	 */
	public function can_send( WP_REST_Request $request ): bool {
		return $this->welcome_email->can_send( absint( $request->get_param( 'id' ) ) );
	}

	/**
	 * Sends the email and reports the outcome.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 *
	 * @return WP_REST_Response|WP_Error 200 when sent; 403, 429 or 500 otherwise.
	 */
	public function send( WP_REST_Request $request ) {
		$user_id = absint( $request->get_param( 'id' ) );
		$outcome = $this->welcome_email->attempt( $user_id );
		$user    = get_userdata( $user_id );

		if ( ! $user instanceof WP_User || Welcome_Email::DENIED === $outcome ) {
			return new WP_Error(
				'resend_welcome_email_denied',
				__( 'Sorry, you are not allowed to send a welcome email to this user.', 'resend-welcome-email' ),
				array( 'status' => 403 )
			);
		}

		if ( Welcome_Email::THROTTLED === $outcome ) {
			return new WP_Error(
				'resend_welcome_email_throttled',
				$this->messages->throttled( $user ),
				array(
					'status'      => 429,
					'retry_after' => $this->welcome_email->seconds_until_allowed( $user_id ),
				)
			);
		}

		if ( Welcome_Email::FAILED === $outcome ) {
			return new WP_Error(
				'resend_welcome_email_failed',
				$this->messages->failed( array( $user ) ),
				array( 'status' => 500 )
			);
		}

		return new WP_REST_Response(
			array(
				'code'      => 'resend_welcome_email_sent',
				'message'   => $this->messages->sent( $user ),
				'last_sent' => $this->messages->last_sent( $user_id ),
			),
			200
		);
	}
}
