<?php
/**
 * Minimal WP_Error and REST classes for the unit suite.
 *
 * @package Atwellpub\Resend_Welcome_Email
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound, Generic.Files.OneObjectStructurePerFile.MultipleFound -- Stand in for the core classes of these names.

/**
 * Carries a code, a message and data, like core's WP_Error.
 */
class WP_Error {

	/**
	 * Error code.
	 *
	 * @var string
	 */
	public $code;

	/**
	 * Message.
	 *
	 * @var string
	 */
	public $message;

	/**
	 * Data.
	 *
	 * @var array<string, mixed>
	 */
	public $data;

	/**
	 * Creates an error.
	 *
	 * @param string               $code    Error code.
	 * @param string               $message Message.
	 * @param array<string, mixed> $data    Data.
	 */
	public function __construct( string $code = '', string $message = '', array $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
}

/**
 * Carries route parameters, like core's WP_REST_Request.
 */
class WP_REST_Request {

	/**
	 * Parameters.
	 *
	 * @var array<string, mixed>
	 */
	private $params;

	/**
	 * Creates a request.
	 *
	 * @param array<string, mixed> $params Parameters.
	 */
	public function __construct( array $params = array() ) {
		$this->params = $params;
	}

	/**
	 * Returns a parameter.
	 *
	 * @param string $key Parameter name.
	 *
	 * @return mixed Value, or null.
	 */
	public function get_param( string $key ) {
		return $this->params[ $key ] ?? null;
	}
}

/**
 * Carries data and a status, like core's WP_REST_Response.
 */
class WP_REST_Response {

	/**
	 * Response data.
	 *
	 * @var mixed
	 */
	public $data;

	/**
	 * HTTP status.
	 *
	 * @var int
	 */
	public $status;

	/**
	 * Creates a response.
	 *
	 * @param mixed $data   Response data.
	 * @param int   $status HTTP status.
	 */
	public function __construct( $data = null, int $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}
}
