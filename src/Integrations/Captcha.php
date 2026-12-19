<?php

namespace Plover\Form\Integrations;

use Plover\Form\Utils\Sanitizer;
/**
 * Captcha integration
 *
 * @since 1.0.0
 */
class Captcha extends AbstractIntegration {
    const NAME = 'captcha';

    /**
     * Register integration settings
     *
     * @return void
     */
    public function register() {
        $fields = array();
        $this->settings->add_group( self::NAME . '_integration', array(
            'fields' => $fields,
        ) );
    }

}
