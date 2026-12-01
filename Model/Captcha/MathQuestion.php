<?php
/**
 * Sample of a custom CAPTCHA provider for MageMe WebForms 4.
 */
declare(strict_types=1);

namespace Acme\SampleCaptcha\Model\Captcha;

use MageMe\WebForms\Api\Utility\Captcha\CaptchaBlockInterface;
use MageMe\WebForms\Api\Utility\Captcha\CaptchaRendererInterface;
use MageMe\WebForms\Model\Captcha\AbstractCaptcha;
use MageMe\WebForms\Model\Captcha\Context;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * A math question: the visitor adds two small numbers. The page carries the question and a signature of its answer;
 * the browser posts "answer:signature" as the captcha token, and the answer is right when it signs to the same value.
 *
 * Shows the contract, not a hardened captcha: a signed pair stays valid, so a bot that learns one can reuse it.
 */
class MathQuestion extends AbstractCaptcha
{
    public const TYPE_NAME = 'acme_math';

    private const CONFIG_GROUP = 'webforms/captcha/acme_math/';

    private EncryptorInterface $encryptor;

    private ScopeConfigInterface $scopeConfig;

    public function __construct(
        CaptchaBlockInterface    $captchaBlock,
        CaptchaRendererInterface $captchaRenderer,
        Context                  $context,
        EncryptorInterface       $encryptor,
        ScopeConfigInterface     $scopeConfig,
        array                    $data = []
    ) {
        parent::__construct($captchaBlock, $captchaRenderer, $context, $data);
        $this->encryptor = $encryptor;
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Nothing to set up: the question is signed with the store's own encryption key.
     */
    public function isConfigured(): bool
    {
        return true;
    }

    public function verify(string $response): bool
    {
        $parts = explode(':', $response, 2);
        if (count($parts) !== 2 || !preg_match('/^\d{1,3}$/', $parts[0])) {
            return false;
        }

        return hash_equals($this->sign($parts[0]), $parts[1]);
    }

    /**
     * Posted only when the browser cannot hand over the token; the form posts the token as captcha_token.
     */
    public function getResponseName(): string
    {
        return 'acme_math_answer';
    }

    public function getValidationFailureMessage(): string
    {
        return $this->setting('validation_failure_message');
    }

    public function getTechnicalFailureMessage(): string
    {
        return $this->setting('technical_failure_message');
    }

    /**
     * A new question and the signature of its answer.
     *
     * @return array{question: string, signature: string}
     */
    public function newQuestion(): array
    {
        $left = random_int(1, 9);
        $right = random_int(1, 9);

        return ['question' => $left . ' + ' . $right, 'signature' => $this->sign((string)($left + $right))];
    }

    private function sign(string $answer): string
    {
        return $this->encryptor->hash(self::TYPE_NAME . '|' . $answer);
    }

    private function setting(string $field): string
    {
        return (string)$this->scopeConfig->getValue(
            self::CONFIG_GROUP . $field,
            ScopeInterface::SCOPE_STORE,
            $this->getStoreId()
        );
    }
}
