<?php

namespace Plover\Form\Services;

/**
 * Register all form blocks
 */
class BlockServiceProvider extends ServiceProvider {

	/**
	 * @var array
	 */
	protected array $blocks = [
		\Plover\Form\Blocks\Form::class,
		// Basic blocks
		\Plover\Form\Blocks\Label::class,
		\Plover\Form\Blocks\Input::class,
		\Plover\Form\Blocks\Option::class,
		\Plover\Form\Blocks\Options::class,
		// Field blocks
		\Plover\Form\Blocks\FieldEmail::class,
		\Plover\Form\Blocks\FieldUrl::class,
		\Plover\Form\Blocks\FieldName::class,
		\Plover\Form\Blocks\FieldNumber::class,
		\Plover\Form\Blocks\FieldText::class,
		\Plover\Form\Blocks\FieldTextarea::class,
		\Plover\Form\Blocks\FieldCheckbox::class,
		\Plover\Form\Blocks\FieldMultipleChoice::class,
		\Plover\Form\Blocks\FieldSingleChoice::class,
		\Plover\Form\Blocks\FieldSelect::class,
		\Plover\Form\Blocks\FieldHidden::class,
		// Multi step blocks
		\Plover\Form\Blocks\FormProgressIndicator::class,
		\Plover\Form\Blocks\FormStep::class,
		\Plover\Form\Blocks\FormSteps::class,
		\Plover\Form\Blocks\FormStepNavigation::class,
		// Captcha block
		\Plover\Form\Blocks\FieldCaptcha::class,
		\Plover\Form\Blocks\LegacyCaptchaInput::class,
		\Plover\Form\Blocks\ReCaptcha::class,
		\Plover\Form\Blocks\HCaptcha::class,
		\Plover\Form\Blocks\Turnstile::class,
	];

	/**
	 * Boot blocks service
	 */
	public function boot() {
		// Add Plover Form block category
		add_filter( 'block_categories_all', array( $this, 'add_block_category' ), PHP_INT_MAX );
		// Register all blocks and shortcode
		add_action( 'init', array( $this, 'register_blocks' ) );
		// Add version form all plover-form blocks
		add_filter( 'block_type_metadata', array( $this, 'add_block_version' ) );
	}

	/**
	 * Register custom block category.
	 *
	 * @param array $categories All categories.
	 *
	 * @since 1.0.0
	 *
	 * @link https://wordpress.org/gutenberg/handbook/extensibility/extending-blocks/#managing-block-categories
	 */
	public function add_block_category( $categories ) {
		return array_merge(
			array(
				array(
					'slug'  => 'plover-form-blocks',
					'title' => __( 'Plover Form', 'plover-form' ),
				),
			),
			$categories
		);
	}

	/**
	 * Register all blocks
	 *
	 * @return void
	 */
	public function register_blocks() {
		\Plover\Form\Forms\Payload::init(); // Start detecting form context information

		foreach ( $this->blocks as $block_class ) {
			$block = $this->nest->make( $block_class );
			if ( $block instanceof \Plover\Form\Blocks\Contracts\Block ) {
				register_block_type(
					$block->block_type(),
					$block->block_args()
				);
			}
		}
	}

	/**
	 * Add block version
	 *
	 * @param $metadata
	 *
	 * @return mixed
	 */
	public function add_block_version( $metadata ) {
		if ( ! empty( $metadata['name'] ) && str_starts_with( $metadata['name'], 'plover-form/' ) ) {
			$metadata['version'] = PLOVER_FORM_VERSION;
		}

		return $metadata;
	}
}