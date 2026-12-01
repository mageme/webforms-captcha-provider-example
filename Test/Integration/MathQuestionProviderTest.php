<?php
/**
 * Sample of a custom CAPTCHA provider for MageMe WebForms 4.
 */
declare(strict_types=1);

namespace Acme\SampleCaptcha\Test\Integration;

use Acme\SampleCaptcha\Model\Captcha\MathQuestion;
use MageMe\WebForms\Api\Data\FormInterface;
use MageMe\WebForms\Api\FormRepositoryInterface;
use MageMe\WebForms\Block\Init;
use MageMe\WebForms\Config\Config;
use MageMe\WebForms\Config\Options\Captcha\Type;
use MageMe\WebForms\Helper\Result\PostHelper;
use MageMe\WebForms\Model\Form;
use MageMe\WebForms\Model\FormFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * The module installed next to WebForms: the provider is listed, its model is built, a form drawing the captcha gets
 * its field adapter, and a submission is verified with the token the adapter posts.
 *
 * @magentoAppArea frontend
 * @magentoAppIsolation enabled
 * @magentoDbIsolation enabled
 */
class MathQuestionProviderTest extends TestCase
{
    private ObjectManagerInterface $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
    }

    public function testTheProviderIsRegisteredAndListed(): void
    {
        $type = $this->objectManager->get(Config::class)->getCaptchaTypeById(MathQuestion::TYPE_NAME);

        self::assertNotNull($type);
        self::assertSame(MathQuestion::class, $type['model']);
        self::assertContains(
            MathQuestion::TYPE_NAME,
            array_column($this->objectManager->get(Type::class)->toOptionArray(), 'value')
        );
    }

    /**
     * @magentoConfigFixture default_store webforms/captcha/type acme_math
     * @magentoConfigFixture default_store webforms/captcha/mode always
     */
    public function testAFormDrawsTheMathQuestion(): void
    {
        $form = $this->form();

        self::assertInstanceOf(MathQuestion::class, $form->getCaptcha());
        self::assertTrue($form->useCaptcha());
        self::assertSame('on', $form->getCaptchaRenderMode());
    }

    public function testTheFieldAdapterIsInTheManifest(): void
    {
        $manifest = $this->objectManager->create(Init::class)->getAdapterManifest();

        self::assertArrayHasKey(MathQuestion::TYPE_NAME, $manifest);
        self::assertStringEndsWith('Acme_SampleCaptcha/js/field/acme_math.js', $manifest[MathQuestion::TYPE_NAME]);
    }

    /**
     * @magentoConfigFixture default_store webforms/captcha/type acme_math
     * @magentoConfigFixture default_store webforms/captcha/mode always
     */
    public function testTheRightAnswerPassesAndAWrongOneGetsTheProviderMessage(): void
    {
        $form = $this->form();
        /** @var MathQuestion $captcha */
        $captcha = $form->getCaptcha();
        $question = $captcha->newQuestion();
        [$left, $right] = array_map('intval', explode(' + ', $question['question']));

        $wrong = ($left + $right + 1) . ':' . $question['signature'];
        self::assertSame(
            ['The answer to the math question is not right.'],
            array_map('strval', $this->validate($form, $wrong))
        );

        $right = ($left + $right) . ':' . $question['signature'];
        self::assertSame([], $this->validate($form, $right));
    }

    /**
     * @magentoConfigFixture default_store webforms/captcha/type acme_math
     * @magentoConfigFixture default_store webforms/captcha/mode always
     */
    public function testASubmissionWithoutAnAnswerGetsTheProviderMessage(): void
    {
        self::assertSame(
            ['Please answer the math question.'],
            array_map('strval', $this->validate($this->form(), ''))
        );
    }

    /**
     * A saved form, loaded for the default store view: the captcha settings are read for the form's own store view.
     */
    private function form(): Form
    {
        $form = $this->objectManager->get(FormFactory::class)->create();
        $form->setName('Math Question ' . uniqid())->setData(FormInterface::CAPTCHA_MODE, 'default');
        $repository = $this->objectManager->get(FormRepositoryInterface::class);
        $storeId = (int)$this->objectManager->get(StoreManagerInterface::class)->getStore('default')->getId();

        /** @var Form $loaded */
        $loaded = $repository->getById((int)$repository->save($form)->getId(), $storeId);

        return $loaded;
    }

    private function validate(Form $form, string $token): array
    {
        $request = $this->objectManager->get(RequestInterface::class);
        $request->setParam('captcha_token', $token);

        // a fresh helper: a verified captcha is remembered in the session per form
        return $this->objectManager->create(PostHelper::class)->validateCaptcha($form, []);
    }
}
