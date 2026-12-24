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

class WPJA_Test_DB {
	public string $options = 'wp_options';
	public array $queries  = [];

	/** GET_LOCK result: "1" taken, "0" timed out, null unsupported. */
	public ?string $lock = '1';

	/** Runs while the caller waits for the lock. */
	public ?Closure $while_waiting = null;

	public function prepare( $query, ...$args ) {
		return vsprintf( $query, $args );
	}

	public function get_var( $query ) {
		$this->queries[] = $query;

		if ( ! str_contains( $query, 'GET_LOCK' ) ) {
			return '1';
		}

		if ( $this->while_waiting ) {
			( $this->while_waiting )();
		}

		return $this->lock;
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
