<?php
/**
 * Minimal stand-ins for WordPress core classes used by the plugin.
 *
 * @package WPJobAdder
 */

// phpcs:disable

class WP_Error {
	public function __construct( private string $code = '', private string $message = '', private $data = null ) {}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}
}

class WP_REST_Request implements ArrayAccess {
	public function __construct( private array $params = [] ) {}

	public function get_params() {
		return $this->params;
	}

	public function offsetExists( $offset ): bool {
		return isset( $this->params[ $offset ] );
	}

	public function offsetGet( $offset ): mixed {
		return $this->params[ $offset ] ?? null;
	}

	public function offsetSet( $offset, $value ): void {
		$this->params[ $offset ] = $value;
	}

	public function offsetUnset( $offset ): void {
		unset( $this->params[ $offset ] );
	}
}

class WP_REST_Response {
	public array $headers = [];

	public function __construct( public $data = null ) {}

	public function header( $key, $value ) {
		$this->headers[ $key ] = $value;
	}

	public function get_data() {
		return $this->data;
	}
}
