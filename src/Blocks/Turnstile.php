<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\Block;
use Plover\Form\Blocks\Traits\HasBlockArgs;
use Plover\Form\Nest\Settings\Settings;
use Plover\Form\Utils\Visitor;
/**
 * @since 1.0.0
 */
class Turnstile implements Block {
    use HasBlockArgs;
    /**
     * Captcha provider
     *
     * @var null|string
     */
    protected $provider = 'turnstile';

    /**
     * @var Settings
     */
    protected $settings;

    /**
     * @param Settings $settings
     */
    public function __construct( Settings $settings ) {
        $this->settings = $settings;
    }

    /**
     * @return string
     */
    public function block_type() {
        return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/turnstile';
    }

    /**
     * @param array $attributes
     * @param string $content
     * @param \WP_Block $block
     *
     * @return string
     */
    public function render( $attributes, $content, $block ) {
        return '';
    }

}
