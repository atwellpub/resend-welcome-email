<?php
/**
 * Tests for Rest_Controller.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Tests\Unit;

use Atwellpub\Resend_Welcome_Email\Messages;
use Atwellpub\Resend_Welcome_Email\Rest_Controller;
use Atwellpub\Resend_Welcome_Email\Welcome_Email;
use Brain\Monkey\Functions;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Covers the route, its permission check, and each outcome's response.
 */
final class Rest_Controller_Test extends Test_Case {

	/**
	 * Controller under test.
	 *
	 * @var Rest_Controller
	 */
	private Rest_Controller $controller;

	/**
	 * Creates the controller.
	 */
	protected function set_up() {
		parent::set_up();

		$email            = new Welcome_Email();
		$this->controller = new Rest_Controller( $email, new Messages( $email ) );
	}

	/**
	 * The route registers when the REST API starts.
	 */
	public function test_register_waits_for_the_rest_api() {
		$this->controller->register();

		$this->assertSame( 10, has_action( 'rest_api_init', array( $this->controller, 'register_routes' ) ) );
	}

	/**
	 * The route takes POST only and has a permission check.
	 */
	public function test_route_is_post_only_with_a_permission_check() {
		Functions\expect( 'register_rest_route' )
			->once()
			->andReturnUsing(
				function ( $route_namespace, $route, $args ) {
					$this->assertSame( 'resend-welcome-email/v1', $route_namespace );
					$this->assertSame( '/users/(?P<id>[\d]+)/send', $route );
					$this->assertSame( 'POST', $args['methods'] );
					$this->assertSame( array( $this->controller, 'can_send' ), $args['permission_callback'] );
					$this->assertSame( array( $this->controller, 'send' ), $args['callback'] );
					return true;
				}
			);

		$this->controller->register_routes();
	}

	/**
	 * The permission check is the same as the row action's.
	 */
	public function test_permission_follows_can_send() {
		$this->allow_editing( 2 );

		$this->assertTrue( $this->controller->can_send( $this->request_for( 2 ) ) );
		$this->assertFalse( $this->controller->can_send( $this->request_for( 3 ) ) );
		$this->assertFalse( $this->controller->can_send( new WP_REST_Request() ) );
	}

	/**
	 * A send returns the message and the new last-sent line.
	 */
	public function test_send_returns_the_message_and_last_sent_line() {
		$this->allow_editing( 2 );
		Functions\expect( 'wp_new_user_notification' )->once()->with( 2, null, 'user' );

		$response = $this->controller->send( $this->request_for( 2 ) );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->status );
		$this->assertSame( 'resend_welcome_email_sent', $response->data['code'] );
		$this->assertStringStartsWith( 'Welcome email sent to Jane Cooper', $response->data['message'] );
		$this->assertSame( 'Last sent just now by Sam Rivera.', $response->data['last_sent'] );
	}

	/**
	 * A repeat inside the window is a 429 that says how long to wait.
	 */
	public function test_throttled_send_is_a_429_with_the_wait() {
		$this->allow_editing( 2 );
		$this->record_send( 2, 15 );
		Functions\expect( 'wp_new_user_notification' )->never();

		$error = $this->controller->send( $this->request_for( 2 ) );

		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'resend_welcome_email_throttled', $error->code );
		$this->assertSame( 429, $error->data['status'] );
		$this->assertEqualsWithDelta( 45, $error->data['retry_after'], 2 );
	}

	/**
	 * A failed mail is a 500 with the mail settings hint.
	 */
	public function test_failed_send_is_a_500() {
		$this->allow_editing( 2 );
		$listener = null;
		\Brain\Monkey\Actions\expectAdded( 'wp_mail_failed' )->whenHappen(
			static function ( $callback ) use ( &$listener ) {
				$listener = $callback;
			}
		);
		Functions\when( 'wp_new_user_notification' )->alias(
			static function () use ( &$listener ) {
				$listener();
			}
		);

		$error = $this->controller->send( $this->request_for( 2 ) );

		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 500, $error->data['status'] );
		$this->assertStringContainsString( 'mail settings', $error->message );
	}

	/**
	 * An unknown user is a 403, sending nothing.
	 */
	public function test_unknown_user_is_a_403() {
		$this->allow_editing( 9 );
		Functions\expect( 'wp_new_user_notification' )->never();

		$error = $this->controller->send( $this->request_for( 9 ) );

		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 403, $error->data['status'] );
	}

	/**
	 * Builds a request for one user.
	 *
	 * @param int $user_id Recipient.
	 *
	 * @return WP_REST_Request Request.
	 */
	private function request_for( int $user_id ): WP_REST_Request {
		return new WP_REST_Request( array( 'id' => (string) $user_id ) );
	}
}
