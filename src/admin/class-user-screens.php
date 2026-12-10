<?php
/**
 * The Users list row action and the profile's Welcome Email row.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

namespace Atwellpub\Resend_Welcome_Email\Admin;

use Atwellpub\Resend_Welcome_Email\Messages;
use Atwellpub\Resend_Welcome_Email\Rest_Controller;
use WP_User;

use const Atwellpub\Resend_Welcome_Email\PLUGIN_FILE;
use const Atwellpub\Resend_Welcome_Email\VERSION;

defined( 'ABSPATH' ) || exit;

/**
 * Puts the resend control beside WordPress's own password reset controls.
 *
 * On the profile, the row is printed in its own section, because core has
 * no hook inside the Account Management table. The script moves it under
 * core's "Password Reset" row and sends in place through the REST route.
 * Without JavaScript the row stays where it is printed and its button is a
 * plain nonced link. Whether the control appears at all is decided by
 * Resend_Action.
 *
 * @since 2.0.0
 */
final class User_Screens {

	/**
	 * Script handle for the profile screen.
	 */
	public const SCRIPT = 'resend-welcome-email-profile';

	/**
	 * Builds the action links.
	 *
	 * @var Resend_Action
	 */
	private Resend_Action $resend_action;

	/**
	 * Copy for the row.
	 *
	 * @var Messages
	 */
	private Messages $messages;

	/**
	 * Sets up the screens.
	 *
	 * @param Resend_Action $resend_action Action that builds the links.
	 * @param Messages      $messages      Copy for the row.
	 */
	public function __construct( Resend_Action $resend_action, Messages $messages ) {
		$this->resend_action = $resend_action;
		$this->messages      = $messages;
	}

	/**
	 * Registers the screen hooks.
	 */
	public function register(): void {
		add_filter( 'user_row_actions', array( $this, 'add_row_action' ), 10, 2 );
		add_filter( 'ms_user_row_actions', array( $this, 'add_row_action' ), 10, 2 );
		add_action( 'edit_user_profile', array( $this, 'render_profile_section' ) );
		add_action( 'show_user_profile', array( $this, 'render_profile_section' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_profile_script' ) );
	}

	/**
	 * Adds the link to a user's row actions on the Users list.
	 *
	 * @param array<string, string> $actions Row action links, keyed by action.
	 * @param WP_User               $user    User the row is for.
	 *
	 * @return array<string, string> Row action links.
	 */
	public function add_row_action( array $actions, WP_User $user ): array {
		$url = $this->resend_action->url( $user );

		if ( null === $url ) {
			return $actions;
		}

		$actions['resend_welcome_email'] = sprintf(
			'<a href="%1$s" aria-label="%2$s">%3$s</a>',
			esc_url( $url ),
			esc_attr(
				sprintf(
					/* translators: %s: User's display name. */
					__( 'Resend welcome email to %s', 'resend-welcome-email' ),
					$user->display_name
				)
			),
			esc_html__( 'Resend welcome email', 'resend-welcome-email' )
		);

		return $actions;
	}

	/**
	 * Prints the Welcome Email section on the Edit User and Profile screens.
	 *
	 * @param WP_User $user User whose profile is being edited.
	 */
	public function render_profile_section( WP_User $user ): void {
		$url = $this->resend_action->url( $user );

		if ( null === $url ) {
			return;
		}

		$last_sent = $this->messages->last_sent( $user->ID );
		?>
		<div id="resend-welcome-email-section">
			<h2><?php esc_html_e( 'Welcome Email', 'resend-welcome-email' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr id="resend-welcome-email-row" class="user-resend-welcome-email-wrap">
					<th scope="row"><?php esc_html_e( 'Welcome Email', 'resend-welcome-email' ); ?></th>
					<td>
						<p>
							<a href="<?php echo esc_url( $url ); ?>" class="button button-secondary" id="resend-welcome-email" data-user-id="<?php echo esc_attr( (string) $user->ID ); ?>" aria-describedby="resend-welcome-email-description"><?php esc_html_e( 'Resend Welcome Email', 'resend-welcome-email' ); ?></a>
						</p>
						<p class="description" id="resend-welcome-email-description"><?php echo esc_html( $this->messages->description( $user ) ); ?></p>
						<p class="description" id="resend-welcome-email-last-sent"<?php echo '' === $last_sent ? ' hidden' : ''; ?>><?php echo esc_html( $last_sent ); ?></p>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Loads the profile script on the Edit User and Profile screens.
	 *
	 * @param string $hook_suffix Current admin screen's hook suffix.
	 */
	public function enqueue_profile_script( string $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, array( 'user-edit.php', 'profile.php' ), true ) || ! current_user_can( 'edit_users' ) ) {
			return;
		}

		wp_enqueue_script(
			self::SCRIPT,
			plugins_url( 'assets/js/profile.js', PLUGIN_FILE ),
			array( 'wp-api-fetch', 'wp-a11y' ),
			VERSION,
			true
		);

		$settings = array(
			'route'   => '/' . Rest_Controller::ROUTE_NAMESPACE . '/users/%d/send',
			'sending' => __( 'Sending…', 'resend-welcome-email' ),
			'failed'  => __( 'The email could not be sent. Your site\'s mail settings may need attention.', 'resend-welcome-email' ),
		);

		wp_add_inline_script( self::SCRIPT, 'window.resendWelcomeEmail = ' . wp_json_encode( $settings ) . ';', 'before' );
	}
}
