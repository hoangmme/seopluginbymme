<?php
/**
 * Minimal JSON Schema validator for the subset used by schema/report-period.v1.json.
 *
 * Supported keywords: type, const, enum, pattern, format (date), minLength, maxLength,
 * minimum, maximum, required, properties, additionalProperties, items, maxItems,
 * oneOf and local $ref (#/$defs/...). Data must be decoded with json_decode( $json )
 * (objects as stdClass) so that {} and [] stay distinguishable.
 *
 * @package MME_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Validates decoded JSON against a schema.
 */
class MME_SEO_Schema_Validator {

	/**
	 * Root schema (decoded as associative arrays).
	 *
	 * @var array
	 */
	private $root;

	/**
	 * Collected errors.
	 *
	 * @var string[]
	 */
	private $errors = array();

	/**
	 * Constructor.
	 *
	 * @param array $schema Root schema as associative array.
	 */
	public function __construct( array $schema ) {
		$this->root = $schema;
	}

	/**
	 * Load the bundled report-period v1 schema.
	 *
	 * @return self
	 */
	public static function report_period_v1() {
		static $schema = null;
		if ( null === $schema ) {
			$raw    = file_get_contents( MME_SEO_DIR . 'schema/report-period.v1.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$schema = json_decode( (string) $raw, true );
		}
		return new self( is_array( $schema ) ? $schema : array() );
	}

	/**
	 * Validate data.
	 *
	 * @param mixed $data Decoded JSON (objects as stdClass).
	 * @return string[] Error messages, empty when valid.
	 */
	public function validate( $data ) {
		$this->errors = array();
		$this->check( $data, $this->root, '$' );
		return $this->errors;
	}

	/**
	 * Validate one node; returns true when valid.
	 *
	 * @param mixed  $data   Value.
	 * @param array  $schema Schema node.
	 * @param string $path   JSON path for messages.
	 * @return bool
	 */
	private function check( $data, array $schema, $path ) {
		$before = count( $this->errors );

		if ( isset( $schema['$ref'] ) ) {
			$target = $this->resolve_ref( $schema['$ref'] );
			if ( null === $target ) {
				$this->errors[] = "{$path}: không tìm thấy \$ref {$schema['$ref']}";
				return false;
			}
			$this->check( $data, $target, $path );
		}

		if ( isset( $schema['oneOf'] ) ) {
			$matches = 0;
			foreach ( $schema['oneOf'] as $sub ) {
				$probe = new self( $this->root );
				if ( array() === $probe->validate_node( $data, $sub, $path ) ) {
					++$matches;
				}
			}
			if ( 1 !== $matches ) {
				$this->errors[] = "{$path}: giá trị không đúng kiểu cho phép";
				return false;
			}
		}

		if ( array_key_exists( 'const', $schema ) && $data !== $schema['const'] ) {
			$this->errors[] = "{$path}: phải là " . wp_json_encode( $schema['const'] );
			return false;
		}

		if ( isset( $schema['enum'] ) && ! in_array( $data, $schema['enum'], true ) ) {
			$this->errors[] = "{$path}: phải là một trong " . implode( ', ', array_map( 'strval', $schema['enum'] ) );
			return false;
		}

		if ( isset( $schema['type'] ) ) {
			$types = (array) $schema['type'];
			$ok    = false;
			foreach ( $types as $type ) {
				if ( $this->is_type( $data, $type ) ) {
					$ok = true;
					break;
				}
			}
			if ( ! $ok ) {
				$this->errors[] = "{$path}: cần kiểu " . implode( '|', $types ) . ', nhận ' . $this->type_of( $data );
				return false;
			}
		}

		if ( is_string( $data ) ) {
			$this->check_string( $data, $schema, $path );
		} elseif ( is_int( $data ) || is_float( $data ) ) {
			if ( isset( $schema['minimum'] ) && $data < $schema['minimum'] ) {
				$this->errors[] = "{$path}: phải ≥ {$schema['minimum']}";
			}
			if ( isset( $schema['maximum'] ) && $data > $schema['maximum'] ) {
				$this->errors[] = "{$path}: phải ≤ {$schema['maximum']}";
			}
		} elseif ( is_array( $data ) ) {
			if ( isset( $schema['maxItems'] ) && count( $data ) > $schema['maxItems'] ) {
				$this->errors[] = "{$path}: tối đa {$schema['maxItems']} phần tử";
			}
			if ( isset( $schema['items'] ) && is_array( $schema['items'] ) ) {
				foreach ( $data as $i => $item ) {
					$this->check( $item, $schema['items'], "{$path}[{$i}]" );
				}
			}
		} elseif ( $data instanceof stdClass ) {
			$this->check_object( $data, $schema, $path );
		}

		return count( $this->errors ) === $before;
	}

	/**
	 * Validate a node and return only its errors (used by oneOf).
	 *
	 * @param mixed  $data   Value.
	 * @param array  $schema Schema.
	 * @param string $path   Path.
	 * @return string[]
	 */
	private function validate_node( $data, array $schema, $path ) {
		$this->errors = array();
		$this->check( $data, $schema, $path );
		return $this->errors;
	}

	/**
	 * String keywords.
	 *
	 * @param string $data   Value.
	 * @param array  $schema Schema.
	 * @param string $path   Path.
	 */
	private function check_string( $data, array $schema, $path ) {
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $data, 'UTF-8' ) : strlen( $data );
		if ( isset( $schema['minLength'] ) && $len < $schema['minLength'] ) {
			$this->errors[] = "{$path}: tối thiểu {$schema['minLength']} ký tự";
		}
		if ( isset( $schema['maxLength'] ) && $len > $schema['maxLength'] ) {
			$this->errors[] = "{$path}: tối đa {$schema['maxLength']} ký tự";
		}
		if ( isset( $schema['pattern'] ) ) {
			$regex = '~' . str_replace( '~', '\~', $schema['pattern'] ) . '~u';
			if ( ! preg_match( $regex, $data ) ) {
				$this->errors[] = "{$path}: \"{$data}\" không khớp mẫu {$schema['pattern']}";
			}
		}
		if ( isset( $schema['format'] ) && 'date' === $schema['format'] && ! self::is_date( $data ) ) {
			$this->errors[] = "{$path}: \"{$data}\" không phải ngày hợp lệ YYYY-MM-DD";
		}
	}

	/**
	 * Object keywords.
	 *
	 * @param stdClass $data   Value.
	 * @param array    $schema Schema.
	 * @param string   $path   Path.
	 */
	private function check_object( stdClass $data, array $schema, $path ) {
		$props = get_object_vars( $data );

		foreach ( isset( $schema['required'] ) ? $schema['required'] : array() as $key ) {
			if ( ! array_key_exists( $key, $props ) ) {
				$this->errors[] = "{$path}: thiếu trường bắt buộc \"{$key}\"";
			}
		}

		$defined = isset( $schema['properties'] ) ? $schema['properties'] : array();
		foreach ( $props as $key => $value ) {
			$child = "{$path}.{$key}";
			if ( isset( $defined[ $key ] ) ) {
				$this->check( $value, $defined[ $key ], $child );
			} elseif ( isset( $schema['additionalProperties'] ) ) {
				if ( false === $schema['additionalProperties'] ) {
					$this->errors[] = "{$path}: trường không được phép \"{$key}\"";
				} elseif ( is_array( $schema['additionalProperties'] ) ) {
					$this->check( $value, $schema['additionalProperties'], $child );
				}
			}
		}
	}

	/**
	 * Resolve a local "#/$defs/name" reference.
	 *
	 * @param string $ref Reference.
	 * @return array|null
	 */
	private function resolve_ref( $ref ) {
		if ( 0 !== strpos( $ref, '#/' ) ) {
			return null;
		}
		$node = $this->root;
		foreach ( explode( '/', substr( $ref, 2 ) ) as $part ) {
			if ( ! is_array( $node ) || ! isset( $node[ $part ] ) ) {
				return null;
			}
			$node = $node[ $part ];
		}
		return is_array( $node ) ? $node : null;
	}

	/**
	 * JSON Schema type test.
	 *
	 * @param mixed  $data Value.
	 * @param string $type Type name.
	 * @return bool
	 */
	private function is_type( $data, $type ) {
		switch ( $type ) {
			case 'object':
				return $data instanceof stdClass;
			case 'array':
				return is_array( $data );
			case 'string':
				return is_string( $data );
			case 'integer':
				return is_int( $data ) || ( is_float( $data ) && floor( $data ) === $data && abs( $data ) < PHP_INT_MAX );
			case 'number':
				return is_int( $data ) || is_float( $data );
			case 'boolean':
				return is_bool( $data );
			case 'null':
				return null === $data;
		}
		return false;
	}

	/**
	 * JSON type name of a value, for messages.
	 *
	 * @param mixed $data Value.
	 * @return string
	 */
	private function type_of( $data ) {
		if ( $data instanceof stdClass ) {
			return 'object';
		}
		if ( is_array( $data ) ) {
			return 'array';
		}
		if ( null === $data ) {
			return 'null';
		}
		if ( is_bool( $data ) ) {
			return 'boolean';
		}
		if ( is_int( $data ) ) {
			return 'integer';
		}
		if ( is_float( $data ) ) {
			return 'number';
		}
		return 'string';
	}

	/**
	 * Strict YYYY-MM-DD calendar date.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function is_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}
}
