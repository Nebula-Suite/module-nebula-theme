<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Controller\Adminhtml\CustomerPassword;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth;
use Magento\Backend\Model\Auth\Session as AdminSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\InputException;
use Magento\User\Model\User;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Theme\Controller\Adminhtml\CustomerPassword\Set;
use Nebula\Theme\Model\Customer\PasswordSetter;

/**
 * The security boundary, and the one rule that outranks the rest: a refusal
 * never says what was sent.
 */
class SetTest extends TestCase
{
    private const PASSWORD = 'Autumn2026!';
    private const ADMIN_PASSWORD = 'correct horse battery';

    private HttpRequest&MockObject $request;
    private PasswordSetter&MockObject $setter;
    private AdminSession&MockObject $adminSession;
    private Auth&MockObject $auth;
    private User&MockObject $user;
    private Set $controller;

    /** @var array<string, mixed> */
    private array $response = [];

    /** @var array<string, mixed> */
    private array $sessionData = [];

    /** @var array<string, mixed> */
    private array $params = [];

    protected function setUp(): void
    {
        $this->params = [
            'customer_id' => 42,
            'password' => self::PASSWORD,
            'admin_password' => self::ADMIN_PASSWORD,
            'notify' => 1,
            'unlock' => 0,
        ];

        $this->request = $this->createMock(HttpRequest::class);
        $this->request->method('getServer')->willReturn('203.0.113.9');
        $this->request->method('getParam')->willReturnCallback(
            fn (string $name) => $this->params[$name] ?? null
        );

        $json = $this->createMock(Json::class);
        $json->method('setData')->willReturnCallback(function (array $data) use ($json): Json {
            $this->response = $data;
            return $json;
        });
        $jsonFactory = $this->createMock(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);

        $this->user = $this->createMock(User::class);
        $this->user->method('getId')->willReturn(7);
        $this->user->method('getUserName')->willReturn('support.agent');

        // getData is a real method on Auth\Session; getUser and setData are
        // DataObject magic, so they only exist through __call and cannot be
        // configured by name. Configuring the wrong one fails with a message
        // about the method not existing, which reads like the controller is
        // calling something imaginary.
        $this->adminSession = $this->createMock(AdminSession::class);
        $this->adminSession->method('getData')->willReturnCallback(
            fn (string $key = '', bool $clear = false) => $this->sessionData[$key] ?? null
        );
        $this->adminSession->method('__call')->willReturnCallback(
            function (string $method, array $arguments) {
                if ($method === 'getUser') {
                    return $this->user;
                }

                if ($method === 'setData') {
                    $this->sessionData[$arguments[0]] = $arguments[1];
                }

                return null;
            }
        );

        $this->auth = $this->createMock(Auth::class);

        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($this->request);
        $context->method('getAuth')->willReturn($this->auth);

        $this->setter = $this->createMock(PasswordSetter::class);

        $this->controller = new Set(
            $context,
            $this->adminSession,
            $this->setter,
            $jsonFactory,
            $this->createMock(LoggerInterface::class)
        );
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function post(array $overrides = []): void
    {
        $this->params = $overrides + $this->params;

        $this->controller->execute();
    }

    /**
     * The whole point of decision D3: the switch is a permission, per role, and
     * it is not the one that lets somebody edit a customer.
     */
    public function testIsGuardedByItsOwnPermission(): void
    {
        self::assertSame('Nebula_Theme::customer_set_password', Set::ADMIN_RESOURCE);
        self::assertNotSame('Magento_Customer::manage', Set::ADMIN_RESOURCE);
    }

    public function testAcceptsOnlyAPost(): void
    {
        self::assertInstanceOf(HttpPostActionInterface::class, $this->controller);
    }

    /**
     * Not waiving the form key is the assertion. A controller that changes a
     * credential under a live admin session and skips CSRF validation is a page
     * the administrator merely visited being able to set a customer's password.
     */
    public function testDoesNotWaiveTheFormKey(): void
    {
        self::assertNotInstanceOf(CsrfAwareActionInterface::class, $this->controller);
    }

    public function testRefusesWithoutACustomerOrAPassword(): void
    {
        $this->setter->expects(self::never())->method('set');
        $this->user->expects(self::never())->method('verifyIdentity');

        $this->post(['customer_id' => 0]);

        self::assertFalse($this->response['success']);
    }

    public function testAWrongAdminPasswordChangesNothing(): void
    {
        $this->user->method('verifyIdentity')->willReturn(false);
        $this->setter->expects(self::never())->method('set');
        $this->auth->expects(self::never())->method('logout');

        $this->post();

        self::assertFalse($this->response['success']);
        self::assertFalse($this->response['session_ended']);
        self::assertStringContainsString('not your password', $this->response['message']);
    }

    /**
     * Nothing else on the customer page asks for a password, so a script working
     * through guesses here is worth ending the session over.
     */
    public function testThreeWrongAdminPasswordsEndTheSession(): void
    {
        $this->user->method('verifyIdentity')->willReturn(false);
        $this->auth->expects(self::once())->method('logout');

        $this->post();
        self::assertFalse($this->response['session_ended']);

        $this->post();
        self::assertFalse($this->response['session_ended']);

        $this->post();
        self::assertTrue($this->response['session_ended']);
    }

    public function testAGoodAdminPasswordClearsTheFailureCount(): void
    {
        $this->sessionData['nebula_set_password_failures'] = 2;
        $this->user->method('verifyIdentity')->willReturn(true);
        $this->setter->method('set')->willReturn(true);

        $this->post();

        self::assertSame(0, $this->sessionData['nebula_set_password_failures']);
    }

    public function testTheAnswerNeverContainsWhatWasSent(): void
    {
        $this->user->method('verifyIdentity')->willReturn(true);
        $this->setter->method('set')->willReturn(true);

        $this->post();

        self::assertTrue($this->response['success']);
        $this->assertCarriesNoCredentials();
    }

    /**
     * The refusal path is where this normally leaks: an error branch echoes the
     * input back to help with debugging, and then ships.
     */
    public function testARefusalNeverContainsWhatWasSent(): void
    {
        $this->user->method('verifyIdentity')->willReturn(true);
        $this->setter->method('set')->willThrowException(
            new InputException(__('The password needs at least 8 characters.'))
        );

        $this->post();

        self::assertFalse($this->response['success']);
        self::assertStringContainsString('at least 8 characters', $this->response['message']);
        $this->assertCarriesNoCredentials();
    }

    private function assertCarriesNoCredentials(): void
    {
        $flat = json_encode($this->response);

        self::assertIsString($flat);
        self::assertStringNotContainsString(self::PASSWORD, $flat);
        self::assertStringNotContainsString(self::ADMIN_PASSWORD, $flat);
    }
}
