<?php
/**
 * Sample of a custom CAPTCHA provider for MageMe WebForms 4.
 */
declare(strict_types=1);

use Magento\Framework\Component\ComponentRegistrar;

ComponentRegistrar::register(ComponentRegistrar::MODULE, 'Acme_SampleCaptcha', __DIR__);
