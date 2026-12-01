<?php
/**
 * Sample of a custom CAPTCHA provider for MageMe WebForms 4.
 */
declare(strict_types=1);

namespace Acme\SampleCaptcha\Block\Captcha;

use MageMe\WebForms\Block\Form\Element\Captcha\AbstractCaptcha;

/**
 * Prints the descriptor the field adapter mounts in the form's captcha container.
 */
class MathQuestion extends AbstractCaptcha
{
    protected $_template = 'Acme_SampleCaptcha::captcha/math-question.phtml';
}
