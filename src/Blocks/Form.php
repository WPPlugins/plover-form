<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\Block;
use Plover\Form\Blocks\Traits\HasBlockArgs;
use Plover\Form\Forms\Payload;
use Plover\Form\Forms\Record;
use Plover\Form\Forms\SyncedForm;
use Plover\Form\Forms\Validator;
use Plover\Form\Nest\Settings\Settings;
use Plover\Form\Toolkit\StyleEngine;

/**
 * @since 1.0.0
 */
class Form implements Block {

	use HasBlockArgs;

	/**
	 * Global settings manager
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Dynamic rendering of Form blocks and [plover-form ref=""] shortcode
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;

		// Provide dynamic block context form child blocks
		add_filter( 'render_block_context', array( $this, 'provides_dynamic_context' ), 10, 2 );
	}

	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/form';
	}

	/**
	 * @param $context
	 * @param $parsed_block
	 *
	 * @return mixed
	 */
	public function provides_dynamic_context( $context, $parsed_block ) {
		if ( 'plover-form/form' === $parsed_block['blockName'] ) {
			if ( ! isset( $parsed_block['attrs']['ref'] ) ) { // Ignore synced form block
				$context['plover-form/form'] = \Plover\Form\Forms\FormFactory::create( $parsed_block );
			}
		}

		return $context;
	}

	/**
	 * @param array $attributes
	 * @param string $content
	 * @param \WP_Block $block
	 *
	 * @return string
	 */
	public function render( $attributes, $content, $block ) {
		if ( is_feed() ) {
			return '';
		}

		// Pass the outer reference block attributes (including instance `id`)
		// into SyncedForm, so that inner form blocks created during rendering
		// inherit them through FormFactory's override attributes.
		$synced_content = ( new SyncedForm( $attributes['ref'] ?? '', $attributes ) )->render();

		if ( $synced_content === false ) {
			// Parse and render inline form, Typically, this is a form block form plover_form post.
			// On other types of posts or pages, form block is a reference of plover_form posts, inline forms are not permitted.
			$synced_content = $this->parse( $content, $block, $attributes );
		}

		return $synced_content;
	}

	/**
	 * Parse and render an inline form
	 *
	 * @param mixed $content
	 * @param \WP_Block $block
	 *
	 * @return string
	 */
	protected function parse( $content, $block, $attributes ) {
		/** @var $form \Plover\Form\Forms\Form */
		$form = $block->context['plover-form/form'] ?? null;
		if ( ! $form ) { // No form instance, something wrong happen.
			return '';
		}

		$steps        = $form->get_attribute( 'steps', array() );
		$steps_count  = is_array( $steps ) ? count( $steps ) : 0;
		$is_multistep = $steps_count > 0;

		// $page is used in the contact-form submission redirect
		global $page, $multipage;

		// Read final attributes from the Form instance, which already merged
		// parsed block attributes with the outer reference block override.
		$id              = $form->get_attribute( 'id' );
		$thanks_type     = $form->get_attribute( 'thanksType', 'text' );
		$thanks_heading  = $form->get_attribute( 'thanksHeading', '' );
		$thanks_message  = $form->get_attribute( 'thanksMessage', '' );
		$show_summary    = $form->get_attribute( 'showSummary', true );
		$show_go_back    = $form->get_attribute( 'showGoBack', true );
		$thanks_redirect = $form->get_attribute( 'thanksRedirect', '' );

		$honeypot_id = uniqid( 'hp-' );

		$form_signature = Payload::encrypt( array(
			'id'  => $id,
			'ref' => $form->get_attribute( 'ref' ),
			'hp'  => $honeypot_id,
		) );

		$submissions             = array();
		$is_reload_after_success = false;

		if ( $thanks_type === 'text' ) {
			$is_reload_after_success = isset( $_GET['plover-form-id'] )
			                           && sanitize_key( wp_unslash( $_GET['plover-form-id'] ) ) === $id
			                           && isset( $_GET['plover-form-record'] );
			$record_id               = absint( wp_unslash( $_GET['plover-form-record'] ?? 0 ) );

			$is_reload_nonce_valid = isset( $_GET['plover-form-wpnonce'] )
			                         && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['plover-form-wpnonce'] ) ), "plover-form-record-{$record_id}" );

			if ( $is_reload_after_success && $is_reload_nonce_valid ) {
				$record = Record::from_post( $record_id );
				if ( ! is_wp_error( $record ) ) {
					$submissions = $record->get_compiled_fields( 'web' );
				}
			}
		}

		$submission_success = $is_reload_after_success;

		// Interactivity config
		wp_interactivity_config( 'plover-form/form', array(
			'error_types'    => array(
				'is_required'        => __( 'This field is required.', 'plover-form' ),
				'invalid_form_empty' => __( 'The form you are trying to submit is empty.', 'plover-form' ),
				'invalid_form'       => __( 'Please fill out the form correctly.', 'plover-form' ),
				'network_error'      => __( 'Connection issue while submitting the form. Check that you are connected to the Internet and try again.', 'plover-form' ),
			),
			'admin_ajax_url' => admin_url( 'admin-ajax.php' ),
		) );

		// Show form errors
		$form_errors   = array();
		$form_validate = Validator::result( $form );
		if ( is_wp_error( $form_validate ) ) {
			foreach ( $form_validate->errors as $code => $message ) {
				$form_errors[] = array(
					'code'    => $code,
					'message' => $message[0] ?? '',
				);
			}
		}

		// Interactivity context
		$context = apply_filters( 'plover-form/interactivity_context', array(
			'formId'            => $id,
			'useAjax'           => $this->settings->checked( 'form', 'use_ajax' ) && ! ( $thanks_type === 'redirect' && ! empty( $thanks_redirect ) ),
			'submissionData'    => $submissions,
			'fields'            => array(),
			'captcha'           => array(),
			'submissionSuccess' => $submission_success,
			'submissionErrors'  => $form_errors,
			'isMultiStep'       => $is_multistep,
			'showErrors'        => ! empty( $form_errors ),
			'isSingleInputForm' => count( $form->get_fields() ) === 1,
		) );

		if ( $is_multistep ) {
			$context = array_merge( $context, array(
				'currentStep' => isset( $_GET[ $id . '-step' ] ) ? absint( $_GET[ $id . '-step' ] ) : 1,
				'maxSteps'    => $steps_count,
			) );
		}

		// Container classes
		$container_class_names = 'plover-form-container';
		if ( 'multistep' === $form->get_attribute( 'variationName' ) ) {
			$container_class_names .= ' is-multistep';
		}

		$gap   = StyleEngine::get_block_gap_value( $attributes );
		$style = StyleEngine::compile_css( [
			'--wp--style--block-gap' => $gap
		] );

		$html = '<div data-wp-interactive="plover-form/form" '
		        . wp_interactivity_data_wp_context( $context )
		        . ' id="' . esc_attr( 'plover-form-container-' . $id ) . '"'
		        . ' class="' . $container_class_names . '"'
		        . ' style="' . esc_attr( $style ) . '"'
		        . ' data-wp-class--is-submitting="state.isSubmitting"'
		        . '>';

		// Ajax form errors wrapper
		$html .= '<div class="plover-form-errors-summary" data-wp-class--has-errors="state.getErrors.length">';
		$html .= '<ul class="form-errors" aria-label="' . esc_attr__( 'Form errors', 'plover-form' ) . '">';
		$html .= '<template data-wp-each="state.getErrors" data-wp-key="context.item.code">';
		$html .= "\t<li class='error-message' data-wp-text='context.item.message'></li>\n";
		$html .= '</template>';
		$html .= '</ul>';
		$html .= '</div>';

		// Render submission success messages wrapper
		$submission_classes = 'plover-form-submission';
		if ( $submission_success ) {
			$submission_classes .= ' submission-success';
		}

		$html .= '<div class="' . esc_attr( $submission_classes ) . '" data-wp-bind--aria-hidden="state.isSuccessMessageAriaHidden" data-wp-class--submission-success="context.submissionSuccess">';
		if ( $show_go_back ) {
			$back_url = remove_query_arg( array(
				'plover-form-id',
				'plover-form-record',
				'plover-form-wpnonce',
			) );

			$html .= '<p class="go-back-message">';
			$html .= '<a class="link" role="button" tabindex="0" data-wp-on--click="actions.goBack" href="' . esc_url( $back_url ) . '">' . esc_html__( '← Back', 'plover-form' ) . '</a>';
			$html .= '</p>';
		}

		$html .= '<h4>' . esc_html( $thanks_heading ) . "</h4>";
		if ( ! empty( $thanks_message ) ) {
			// Add more allowed HTML elements for file download links
			$allowed_html = array(
				'br'         => array(),
				'blockquote' => array( 'class' => array() ),
				'p'          => array(),
				'div'        => array(
					'class' => array(),
					'style' => array(),
				),
				'span'       => array(
					'class' => array(),
					'style' => array(),
				),
			);

			$message = wp_kses( $thanks_message, $allowed_html );
			$message = '<div class="plover-form_custom-success-message">' . $message . '</div>';

			$html .= $message;
		}

		if ( $show_summary ) {
			$html .= '<div class="plover-form-record__fields">';
			$html .= '<template data-wp-each--submission="context.submissionData">';
			$html .= '<div class="plover-form-record__field">';
			$html .= '<div class="plover-form-record__field-label" data-wp-text="context.submission.label"></div>';
			$html .= '<div class="plover-form-record__field-value" data-wp-text="context.submission.value"></div>';
			$html .= '</div>';
			$html .= '</template>';
			$html .= '</div>';
		}

		$html .= '</div>';

		// Submit form to the post permalink
		$url = get_permalink();
		if ( $multipage && $page ) {
			$url = add_query_arg( 'page', $page, $url );
		}

		// For SSL/TLS page. See RFC 3986 Section 4.2
		$url = set_url_scheme( $url );

		// Get current post object
		$current_post = get_post();

		/**
		 * Filter the plover form action URL.
		 *
		 * @since 1.0.0
		 */
		$url = apply_filters( 'plover-form/form_action_url', $url, $current_post, $id, $page );

		$post_title           = $current_post instanceof \WP_Post ? $current_post->post_title : '';
		$form_accessible_name = $form->get_attribute( 'formTitle', '' ) ?: $post_title;
		$form_aria_label      = ! empty( $form_accessible_name ) ? 'aria-label="' . esc_attr( $form_accessible_name ) . '"' : '';

		$honeypot_field = sprintf(
			'<div class="plover-form-hp-field" aria-hidden="true">'
			. '<input type="text" id="%1$s" name="%1$s" value="" tabindex="-1" autocomplete="off" />'
			. '</div>',
			esc_attr( $honeypot_id ),
		);

		$form_content = $content;
		$form_content .= $honeypot_field;
		$form_content .= '<input type="hidden" name="plover-form-payload" value="' . esc_attr( $form_signature ) . '" />';

		if ( is_user_logged_in() ) {
			$form_content .= wp_nonce_field( 'plover-form_' . $id, '_wpnonce', true, false );
		}

		$form_classes = 'plover-form__form';
		if ( $submission_success ) {
			$form_classes .= ' submission-success';
		}

		$form_attributes = $form_aria_label;
		$form_attributes .= ' class="' . esc_attr( $form_classes ) . '"';
		$form_attributes .= ' data-wp-on--submit="actions.onFormSubmit"';
		$form_attributes .= ' data-wp-class--submission-success="context.submissionSuccess"';
		$form_attributes .= ' novalidate';

		// Wrap with form tag
		$html .= sprintf(
			'<form id="%s" action="%s" method="post" %s>%s</form>',
			'plover-form-' . $id,
			esc_url( $url ),
			$form_attributes,
			$form_content,
		);

		$html .= '</div>'; // Wrapper end

		/**
		 *  Filter the form html, allowing plugins to modify the HTML.
		 *
		 * @param string $html The form HTML.
		 *
		 * @since 1.0.0
		 */
		return apply_filters( 'plover-form/form_html', $html );
	}
}