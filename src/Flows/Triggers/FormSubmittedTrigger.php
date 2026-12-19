<?php

namespace Plover\Form\Flows\Triggers;

use Plover\Form\Flows\Contracts\TriggerInterface;
use Plover\Form\Flows\Engine\Engine;

class FormSubmittedTrigger implements TriggerInterface {

	/**
	 * Flow engin
	 *
	 * @var Engine
	 */
	private $engine;

	public function __construct( Engine $engine ) {
		$this->engine = $engine;
	}

	public function boot( $type ) {
		add_action( 'plover-form/after_record_post_inserted', function ( $record ) use ( $type ) {
			if ( $record->is_spam() ) {
				return;
			}

			$record_id = $record->get_post_id();
			if ( ! $record_id ) {
				return;
			}

			$flows = get_posts( [
				'post_type'      => PLOVER_FORM_FLOW_POST_TYPE,
				'post_parent'    => $record->get_form_id(),
				'post_status'    => 'publish',
				'meta_key'       => '_pf_trigger_type',
				'meta_value'     => $type,
				'posts_per_page' => - 1,
			] );

			foreach ( $flows as $flow ) {
				$this->engine->dispatch( $flow->ID, $record_id );
			}
		}, 10, 3 );
	}
}