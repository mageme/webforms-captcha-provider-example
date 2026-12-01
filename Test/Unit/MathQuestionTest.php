<?php
/**
 * Sample of a custom CAPTCHA provider for MageMe WebForms 4.
 */
declare(strict_types=1);

namespace Acme\SampleCaptcha\Test\Unit;

use Acme\SampleCaptcha\Model\Captcha\MathQuestion;
use MageMe\WebForms\Api\Utility\Captcha\CaptchaBlockInterface;
use MageMe\WebForms\Api\Utility\Captcha\CaptchaRendererInterface;
use MageMe\WebForms\Model\Captcha\Context;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\TestCase;

class MathQuestionTest extends TestCase
{
    public function testTheAnswerOfANewQuestionVerifies(): void
    {
        $captcha = $this->captcha();
        $question = $captcha->newQuestion();
        [$left, $right] = array_map('intval', explode(' + ', $question['question']));

        self::assertTrue($captcha->verify(($left + $right) . ':' . $question['signature']));
        self::assertFalse($captcha->verify(($left + $right + 1) . ':' . $question['signature']));
    }

    public function testATokenOfAnotherShapeIsRefused(): void
    {
        $captcha = $this->captcha();

        foreach (['', '7', ':sig', 'seven:sig', '1234:sig'] as $token) {
            self::assertFalse($captcha->verify($token), $token);
        }
    }

    public function testTheMessagesComeFromTheProviderSettings(): void
    {
        $captcha = $this->captcha();
        // WebForms sets the store view of the form before it asks for anything
        $captcha->setStoreId(1);

        self::assertSame('wrong (webforms/captcha/acme_math/validation_failure_message)', $captcha->getValidationFailureMessage());
        self::assertSame('wrong (webforms/captcha/acme_math/technical_failure_message)', $captcha->getTechnicalFailureMessage());
        self::assertTrue($captcha->isConfigured());
    }

    private function captcha(): MathQuestion
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('hash')->willReturnCallback(static fn(string $data): string => hash_hmac('sha256', $data, 'key'));
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(static fn(string $path): string => 'wrong (' . $path . ')');

        return new MathQuestion(
            $this->createMock(CaptchaBlockInterface::class),
            $this->createMock(CaptchaRendererInterface::class),
            $this->createMock(Context::class),
            $encryptor,
            $scopeConfig
        );
    }
}
