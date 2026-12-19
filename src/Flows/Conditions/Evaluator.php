<?php

namespace Plover\Form\Flows\Conditions;

use Plover\Form\Flows\Engine\Context;

/**
 * React QueryBuilder Condition Evaluator
 *
 * @since 1.0.0
 */
class Evaluator {
	/**
	 * @var Context
	 */
	private Context $context;

	/**
	 * @param Context $context
	 */
	public function __construct( Context $context ) {
		$this->context = $context;
	}

	/**
	 * Evaluate react-querybuilder condition structure (array or JSON string).
	 *
	 * @param array|string $query
	 *
	 * @return bool
	 */
	public function evaluate( $query ): bool {
		if ( is_string( $query ) ) {
			$query = json_decode( $query, true );
			if ( json_last_error() !== JSON_ERROR_NONE ) {
				return false;
			}
		}

		if ( empty( $query ) || ! is_array( $query ) ) {
			return true; // Pass empty conditions
		}

		return $this->evaluateNode( $query );
	}

	/**
	 * Evaluate a node (can be a rule group or a single rule).
	 *
	 * @param array $node
	 *
	 * @return bool
	 */
	protected function evaluateNode( array $node ): bool {
		// Handle rule group (contains `rules` and `combinator`)
		if ( isset( $node['rules'] ) && is_array( $node['rules'] ) ) {
			$combinator = strtolower( $node['combinator'] ?? 'and' );
			$isNot      = ! empty( $node['not'] );

			$result = $this->evaluateGroup( $node['rules'], $combinator );

			return $isNot ? ! $result : $result;
		}

		// Handle single rule
		if ( isset( $node['field'], $node['operator'] ) ) {
			return $this->evaluateRule( $node );
		}

		return true;
	}

	/**
	 * Evaluate a group of rules with 'and' or 'or' combinator.
	 *
	 * @param array $rules
	 * @param string $combinator
	 *
	 * @return bool
	 */
	protected function evaluateGroup( array $rules, string $combinator ): bool {
		if ( empty( $rules ) ) {
			// Empty group: AND is true, OR is false
			return $combinator !== 'or';
		}

		if ( $combinator === 'and' ) {
			foreach ( $rules as $rule ) {
				if ( ! $this->evaluateNode( $rule ) ) {
					return false;
				}
			}

			return true;
		} elseif ( $combinator === 'or' ) {
			foreach ( $rules as $rule ) {
				if ( $this->evaluateNode( $rule ) ) {
					return true;
				}
			}

			return false;
		}

		return false;
	}

	/**
	 * Evaluate a single rule against Context types and operators.
	 *
	 * @param array $rule
	 *
	 * @return bool
	 */
	protected function evaluateRule( array $rule ): bool {
		$field    = $rule['field'] ?? null;
		$operator = $rule['operator'] ?? null;
		$value    = $rule['value'] ?? null;

		if ( ! $field || ! $operator ) {
			return false;
		}

		// Get the type instance corresponding to a field from the Context
		$typedValue = $this->context->get( $field );
		if ( ! $typedValue ) {
			return false; // The field does not exist in this context; treat it as not meeting the criteria.
		}

		// If `value` is a string and contains variable placeholders,
		// dynamic resolution is supported.
		if ( is_string( $value ) && str_contains( $value, '#{' ) ) {
			$value = $this->context->resolve( $value );
		}

		try {
			// Call the TypeInterface::match method
			return $typedValue->match( $operator, $value );
		} catch ( \Throwable $e ) {
			// Safely return `false` if an operator throws an exception or is not supported
			return false;
		}
	}
}
