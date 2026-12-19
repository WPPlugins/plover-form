<?php

namespace Plover\Form\Nest\Settings;

/**
 * @since 1.0.0
 */
class Settings {

	/**
	 * All setting groups.
	 *
	 * @var array
	 */
	protected $groups = array();

	/**
	 * Global option prefix
	 * 
	 * @var string|null
	 */
	protected $prefix = null;

	/**
	 * Add a new setting group.
	 *
	 * @param $id
	 * @param array $args
	 *
	 * @return void
	 */
	public function add_group( $id, array $args = array() ) {
		$id = $this->get_id_with_prefix( $id );
	
		$args = wp_parse_args( $args, array(
			'default' => 'yes',
			'fields'  => array(),
		) );

		if ( ! isset( $this->groups[ $id ] ) ) {
			$this->groups[ $id ] = array(
				'default' => $args['default'],
				'fields'  => array(),
			);
		}

		foreach ( $args['fields'] as $field_id => $field_args ) {
			$this->add_field( $id, $field_id, $field_args );
		}
	}

	/**
	 * Add a setting field to an existed setting group.
	 *
	 * @param $group
	 * @param $field_id
	 * @param $field_args
	 *
	 * @return array|false
	 */
	public function add_field( $group, $field_id, $field_args ) {
		$group 	 = $this->get_id_with_prefix( $group );
	
		if ( ! isset( $this->groups[ $group ] ) ) {
			return false;
		}

		$field_args = wp_parse_args( $field_args, array(
			'default'  => '',
			'sanitize' => 'sanitize_text_field',
		) );

		// $fields_data = get_option( $group . '_fields', array() );
		// $field_args['value'] = $fields_data[ $field_id ] ?? $field_args['default'];

		$this->groups[ $group ]['fields'][ $field_id ] = $field_args;

		return $field_args;
	}

	/**
	 * Load a group's values from the database if not already loaded.
	 *
	 * @param string $group_id
	 */
	protected function load_group( $group_id ) {
		if ( ! isset( $this->groups[ $group_id ] ) ) {
			return;
		}

		$group = &$this->groups[ $group_id ];

		// Save group status value
		if ( ! array_key_exists( 'value', $group ) ) {
			$group['value'] = get_option( $group_id . '_enabled', $group['default'] );
		}

		if ( empty( $group['fields'] ) ) {
			return;
		}

		// Check if any fields don't have database value
		$should_load_fields = false;
		foreach ( $group['fields'] as $field_args ) {
			if ( ! array_key_exists( 'value', $field_args ) ) {
				$should_load_fields = true;
				break;
			}
		}

		// Load all fields from database
		if ( $should_load_fields ) {
			$fields_data = get_option( $group_id . '_fields', array() );
			foreach ( $group['fields'] as $field_id => &$field_args ) {
				if ( ! array_key_exists( 'value', $field_args ) ) {
					$field_args['value'] = isset( $fields_data[ $field_id ] )
						? $fields_data[ $field_id ]
						: $field_args['default'];
				}
			}
			unset( $field_args );
		}
	}

	/**
	 * Get group/field saved value.
	 *
	 * @param $group
	 * @param null|string $field
	 * @param null|string $default
	 *
	 * @return mixed|null
	 */
	public function get( $group, $field = null, $default = null, $context = 'raw' ) {
		$group_id = $this->get_id_with_prefix( $group );

		$group_data = $this->groups[ $group_id ] ?? null;
		if ( ! $group_data ) {
			return $default;
		}

		$this->load_group( $group_id );

		if ( $field === null ) {
			return array_key_exists( 'value', $this->groups[ $group_id ] )
				? $this->groups[ $group_id ]['value']
				: $default;
		}

		$field_args = $this->groups[ $group_id ]['fields'][ $field ] ?? null;
		if ( ! $field_args ) {
			return $default;
		}

		$value = array_key_exists( 'value', $field_args ) ? $field_args['value'] : $default;

		// Apply field transform
		if ( isset( $field_args['transform'] ) && is_callable( $field_args['transform'] ) ) {
			$value = call_user_func( $field_args['transform'], $value, $context );
		}

		return $value;
	}

	/**
	 * @param $group
	 * @param $field
	 * @param $default
	 *
	 * @return bool
	 */
	public function checked( $group, $field = null, $default = null, $context = 'raw' ) {
		$v = $this->get( $group, $field, $default, $context );

		return in_array( $v, array( 'yes', '1', 1, true, 'on' ), true );
	}

	/**
	 * Get all setting groups.
	 *
	 * @return array
	 */
	public function all( $context = 'raw' ) {
		$result = array();
	
		foreach ( array_keys( $this->groups ) as $group_id ) {
			$result[ $group_id ] = $this->group( $group_id, $context );
		}
	
		return $result;
	}

	/**
	 * Save setting
	 *
	 * @param $group
	 * @param $field
	 * @param $value
	 *
	 * @return bool
	 */
	public function update( $group, $field, $value ) {
		$group_id = $this->get_id_with_prefix( $group );

		if ( ! isset( $this->groups[ $group_id ] ) ) {
			return false;
		}

		$this->load_group( $group_id );

		// update group it self
		if ( $field === null ) {
			$value = ( $value === 'yes' || $value === true ) ? 'yes' : 'no';

			$this->groups[ $group_id ]['value'] = $value;
			update_option( $group_id . '_enabled', $value );

			return true;
		}

		// illegal field
		if ( ! isset( $this->groups[ $group_id ]['fields'][ $field ] ) ) {
			return false;
		}

		$sanitize = $this->groups[ $group_id ]['fields'][ $field ]['sanitize'] ?? null;
		if ( ! is_callable( $sanitize ) ) {
			$sanitize = 'sanitize_text_field';
		}
		$value = call_user_func( $sanitize, $value );

		$field_values = array();
		foreach ( $this->groups[ $group_id ]['fields'] as $fid => $fargs ) {
			$field_values[ $fid ] = array_key_exists( 'value', $fargs ) ? $fargs['value'] : $fargs['default'];
		}
		$field_values[ $field ] = $value;

		// Update internal field value
		$this->groups[ $group_id ]['fields'][ $field ]['value'] = $value;
		// Update database field values
		update_option( $group_id . '_fields', $field_values );

		return true;
	}

	/**
	 * Get setting group data.
	 *
	 * @param $id
	 * @param $context
	 *
	 * @return mixed|null
	 */
	public function group( $id, $context = 'raw' ) {
		$group_id = $this->get_id_with_prefix( $id );

		if ( ! isset( $this->groups[ $group_id ] ) ) {
			return null;
		}

		$this->load_group( $group_id );
	
		$group_data = $this->groups[ $group_id ];

		// Apply field transform
		foreach ( $group_data['fields'] as &$field_args ) {
			if ( isset( $field_args['transform'] ) && is_callable( $field_args['transform'] ) && array_key_exists( 'value', $field_args ) ) {
				$field_args['value'] = call_user_func( $field_args['transform'], $field_args['value'], $context );
			}
		}

		unset( $field_args );

		return $group_data;
	}

	/**
	 * Reset setting groups.
	 *
	 * @param $group
	 *
	 * @return void
	 */
	public function reset( $group = null ) {
		if ( $group !== null ) {
			$group = $this->get_id_with_prefix( $group );

			$this->reset_group( $group );
		} else {
			foreach ( $this->groups as $each_group => $args ) {
				$this->reset_group( $each_group );
			}
		}
	}

	/**
	 * Get the ID with the prefix; if the ID already begins with the prefix, do not add it again.
	 * 
	 * @param mixed $id
	 * @return string
	 */
	protected function get_id_with_prefix( $id ) {
		if ( $this->prefix === null ) { // Lazy load settings prefix from config
			$this->prefix = \Plover\Form\Nest\Config\Facades\Config::get( 'settings.prefix', '' );
		}

		if ( empty( $this->prefix ) ) {
			return $id;
		}

		if ( substr( $id, 0, strlen( $this->prefix ) ) === $this->prefix ) {
			return $id;
		}
	
		return $this->prefix . $id;
	}

	/**
	 * Reset a group.
	 *
	 * @param $group
	 *
	 * @return void
	 */
	protected function reset_group( $group ) {
		if ( ! isset( $this->groups[ $group ] ) ) {
			return;
		}

		delete_option( $group . '_enabled' );
		delete_option( $group . '_fields' );

		$this->groups[ $group ]['value'] = $this->groups[ $group ]['default'] ?? null;
		foreach ( $this->groups[ $group ]['fields'] as $field => &$args ) {
			$args['value'] = $args['default'] ?? null;
		}

		unset( $args );
	}
}
