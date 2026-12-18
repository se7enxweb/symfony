<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Component\Security\Guard\Tests;

use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Exception\AccountExpiredException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Guard\AuthenticatorInterface;
use Symfony\Component\Security\Guard\GuardAuthenticatorHandler;
use Symfony\Component\Security\Http\Event\InteractiveLoginEvent;
use Symfony\Component\Security\Http\SecurityEvents;

class GuardAuthenticatorHandlerTest extends TestCase
{
    private $tokenStorage;
    private $dispatcher;
    private $token;
    private $request;
    private $sessionStrategy;
    private $guardAuthenticator;

    public function testAuthenticateWithToken()
    {
        $this->tokenStorage->expects($this->once())
            ->method('setToken')
            ->with($this->token);

        $loginEvent = new InteractiveLoginEvent($this->request, $this->token);

        $this->dispatcher
            ->expects($this->once())
            ->method('dispatch')
            ->with($this->equalTo(SecurityEvents::INTERACTIVE_LOGIN), $this->equalTo($loginEvent))
        ;

        $handler = new GuardAuthenticatorHandler($this->tokenStorage, $this->dispatcher);
        $handler->authenticateWithToken($this->token, $this->request);
    }

    public function testHandleAuthenticationSuccess()
    {
        $providerKey = 'my_handleable_firewall';
        $response = new Response('Guard all the things!');
        $this->guardAuthenticator->expects($this->once())
            ->method('onAuthenticationSuccess')
            ->with($this->request, $this->token, $providerKey)
            ->willReturn($response);

        $handler = new GuardAuthenticatorHandler($this->tokenStorage, $this->dispatcher);
        $actualResponse = $handler->handleAuthenticationSuccess($this->token, $this->request, $this->guardAuthenticator, $providerKey);
        $this->assertSame($response, $actualResponse);
    }

    public function testHandleAuthenticationFailure()
    {
        // setToken() not called - getToken() will return null, so there's nothing to clear
        $this->tokenStorage->expects($this->never())
            ->method('setToken')
            ->with(null);
        $authException = new AuthenticationException('Bad password!');

        $response = new Response('Try again, but with the right password!');
        $this->guardAuthenticator->expects($this->once())
            ->method('onAuthenticationFailure')
            ->with($this->request, $authException)
            ->willReturn($response);

        $handler = new GuardAuthenticatorHandler($this->tokenStorage, $this->dispatcher);
        $actualResponse = $handler->handleAuthenticationFailure($authException, $this->request, $this->guardAuthenticator, 'firewall_provider_key');
        $this->assertSame($response, $actualResponse);
    }

    /**
     * @dataProvider getTokenClearingTests
     */
    public function testHandleAuthenticationClearsToken($tokenProviderKey, $actualProviderKey)
    {
        $this->tokenStorage->expects($this->never())
            ->method('setToken')
            ->with(null);
        $authException = new AuthenticationException('Bad password!');

        $response = new Response('Try again, but with the right password!');
        $this->guardAuthenticator->expects($this->once())
            ->method('onAuthenticationFailure')
            ->with($this->request, $authException)
            ->willReturn($response);

        $handler = new GuardAuthenticatorHandler($this->tokenStorage, $this->dispatcher);
        $actualResponse = $handler->handleAuthenticationFailure($authException, $this->request, $this->guardAuthenticator, $actualProviderKey);
        $this->assertSame($response, $actualResponse);
    }

    public function getTokenClearingTests()
    {
        $tests = [];
        // matching firewall => clear the token
        $tests[] = ['the_firewall_key', 'the_firewall_key'];
        $tests[] = ['the_firewall_key', 'different_key'];
        $tests[] = ['the_firewall_key', 'the_firewall_key'];

        return $tests;
    }

    public function testNoFailureIfSessionStrategyNotPassed()
    {
        $this->configurePreviousSession();

        $this->tokenStorage->expects($this->once())
            ->method('setToken')
            ->with($this->token);

        $handler = new GuardAuthenticatorHandler($this->tokenStorage, $this->dispatcher);
        $handler->authenticateWithToken($this->token, $this->request);
    }

    public function testSessionStrategyIsCalled()
    {
        $this->configurePreviousSession();

        $this->sessionStrategy->expects($this->once())
            ->method('onAuthentication')
            ->with($this->request, $this->token);

        $handler = new GuardAuthenticatorHandler($this->tokenStorage, $this->dispatcher);
        $handler->setSessionAuthenticationStrategy($this->sessionStrategy);
        $handler->authenticateWithToken($this->token, $this->request);
    }

    public function testSessionStrategyIsNotCalledWhenStateless()
    {
        $this->configurePreviousSession();

        $this->sessionStrategy->expects($this->never())
            ->method('onAuthentication');

        $handler = new GuardAuthenticatorHandler($this->tokenStorage, $this->dispatcher, ['some_provider_key']);
        $handler->setSessionAuthenticationStrategy($this->sessionStrategy);
        $handler->authenticateWithToken($this->token, $this->request, 'some_provider_key');
    }

    /**
     * @requires function \Symfony\Component\HttpFoundation\Request::setSessionFactory
     */
    public function testSessionIsNotInstantiatedOnStatelessFirewall()
    {
        $sessionFactory = $this->getMockBuilder(\stdClass::class)
            ->setMethods(['__invoke'])
            ->getMock();

        $sessionFactory->expects($this->never())
            ->method('__invoke');

        $this->request->setSessionFactory($sessionFactory);

        $handler = new GuardAuthenticatorHandler($this->tokenStorage, $this->dispatcher, ['stateless_provider_key']);
        $handler->setSessionAuthenticationStrategy($this->sessionStrategy);
        $handler->authenticateWithToken($this->token, $this->request, 'stateless_provider_key');
    }

    public function testAuthenticateUserAndHandleSuccessRunsThePostAuthCheckOfTheUserChecker()
    {
        $user = $this->getMockBuilder(UserInterface::class)->getMock();
        $this->guardAuthenticator->expects($this->any())->method('createAuthenticatedToken')->willReturn($this->token);
        $this->guardAuthenticator->expects($this->never())->method('onAuthenticationSuccess');

        $userChecker = $this->getMockBuilder(UserCheckerInterface::class)->getMock();
        $userChecker->expects($this->once())->method('checkPostAuth')->with($user)->willThrowException(new AccountExpiredException());

        $tokenStorage = new TokenStorage();
        $handler = new GuardAuthenticatorHandler($tokenStorage, $this->dispatcher, [], $this->createUserCheckerLocator(['main' => $userChecker]));

        try {
            $handler->authenticateUserAndHandleSuccess($user, $this->request, $this->guardAuthenticator, 'main');
            $this->fail('The user checker should have rejected the user.');
        } catch (AccountExpiredException $e) {
        }

        $this->assertNull($tokenStorage->getToken());
    }

    public function testAuthenticateUserAndHandleSuccessRunsTheUserCheckerOfTheFirewallOnly()
    {
        $user = $this->getMockBuilder(UserInterface::class)->getMock();
        $response = new Response();
        $this->guardAuthenticator->expects($this->any())->method('createAuthenticatedToken')->with($user, 'main')->willReturn($this->token);
        $this->guardAuthenticator->expects($this->any())->method('onAuthenticationSuccess')->willReturn($response);

        $userChecker = $this->getMockBuilder(UserCheckerInterface::class)->getMock();
        $userChecker->expects($this->never())->method('checkPreAuth');
        $userChecker->expects($this->once())->method('checkPostAuth')->with($user);

        $otherUserChecker = $this->getMockBuilder(UserCheckerInterface::class)->getMock();
        $otherUserChecker->expects($this->never())->method('checkPreAuth');
        $otherUserChecker->expects($this->never())->method('checkPostAuth');

        $tokenStorage = new TokenStorage();
        $handler = new GuardAuthenticatorHandler($tokenStorage, $this->dispatcher, [], $this->createUserCheckerLocator(['main' => $userChecker, 'admin' => $otherUserChecker]));

        $this->assertSame($response, $handler->authenticateUserAndHandleSuccess($user, $this->request, $this->guardAuthenticator, 'main'));
        $this->assertSame($this->token, $tokenStorage->getToken());
    }

    public function testAuthenticateUserAndHandleSuccessRunsTheUserCheckerOfFirewallsWithDashesInTheirName()
    {
        $user = $this->getMockBuilder(UserInterface::class)->getMock();
        $this->guardAuthenticator->expects($this->any())->method('createAuthenticatedToken')->willReturn($this->token);

        $userChecker = $this->getMockBuilder(UserCheckerInterface::class)->getMock();
        $userChecker->expects($this->once())->method('checkPostAuth')->with($user)->willThrowException(new AccountExpiredException());

        $tokenStorage = new TokenStorage();
        $handler = new GuardAuthenticatorHandler($tokenStorage, $this->dispatcher, [], $this->createUserCheckerLocator(['my_firewall' => $userChecker]));

        try {
            $handler->authenticateUserAndHandleSuccess($user, $this->request, $this->guardAuthenticator, 'my-firewall');
            $this->fail('The user checker should have rejected the user.');
        } catch (AccountExpiredException $e) {
        }

        $this->assertNull($tokenStorage->getToken());
    }

    public function testAuthenticateUserAndHandleSuccessPrefersTheUserCheckerOfTheExactFirewallName()
    {
        $user = $this->getMockBuilder(UserInterface::class)->getMock();
        $this->guardAuthenticator->expects($this->any())->method('createAuthenticatedToken')->willReturn($this->token);

        $userChecker = $this->getMockBuilder(UserCheckerInterface::class)->getMock();
        $userChecker->expects($this->once())->method('checkPostAuth')->with($user);

        $otherUserChecker = $this->getMockBuilder(UserCheckerInterface::class)->getMock();
        $otherUserChecker->expects($this->never())->method('checkPostAuth');

        $handler = new GuardAuthenticatorHandler(new TokenStorage(), $this->dispatcher, [], $this->createUserCheckerLocator(['my-firewall' => $userChecker, 'my_firewall' => $otherUserChecker]));
        $handler->authenticateUserAndHandleSuccess($user, $this->request, $this->guardAuthenticator, 'my-firewall');
    }

    public function testAuthenticateUserAndHandleSuccessWithoutUserCheckerLocator()
    {
        $user = $this->getMockBuilder(UserInterface::class)->getMock();
        $response = new Response();
        $this->guardAuthenticator->expects($this->any())->method('createAuthenticatedToken')->with($user, 'main')->willReturn($this->token);
        $this->guardAuthenticator->expects($this->any())->method('onAuthenticationSuccess')->willReturn($response);

        $tokenStorage = new TokenStorage();
        $handler = new GuardAuthenticatorHandler($tokenStorage, $this->dispatcher);

        $this->assertSame($response, $handler->authenticateUserAndHandleSuccess($user, $this->request, $this->guardAuthenticator, 'main'));
        $this->assertSame($this->token, $tokenStorage->getToken());
    }

    private function createUserCheckerLocator(array $userCheckers)
    {
        $locator = $this->getMockBuilder(ContainerInterface::class)->getMock();
        $locator->expects($this->any())->method('has')->willReturnCallback(static function ($id) use ($userCheckers) {
            return isset($userCheckers[$id]);
        });
        $locator->expects($this->any())->method('get')->willReturnCallback(static function ($id) use ($userCheckers) {
            return $userCheckers[$id];
        });

        return $locator;
    }

    protected function setUp()
    {
        $this->tokenStorage = $this->getMockBuilder('Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface')->getMock();
        $this->dispatcher = $this->getMockBuilder('Symfony\Component\EventDispatcher\EventDispatcherInterface')->getMock();
        $this->token = $this->getMockBuilder('Symfony\Component\Security\Core\Authentication\Token\TokenInterface')->getMock();
        $this->request = new Request([], [], [], [], [], []);
        $this->sessionStrategy = $this->getMockBuilder('Symfony\Component\Security\Http\Session\SessionAuthenticationStrategyInterface')->getMock();
        $this->guardAuthenticator = $this->getMockBuilder(AuthenticatorInterface::class)->getMock();
    }

    protected function tearDown()
    {
        $this->tokenStorage = null;
        $this->dispatcher = null;
        $this->token = null;
        $this->request = null;
        $this->guardAuthenticator = null;
    }

    private function configurePreviousSession()
    {
        $session = $this->getMockBuilder('Symfony\Component\HttpFoundation\Session\SessionInterface')->getMock();
        $session->expects($this->any())
            ->method('getName')
            ->willReturn('test_session_name');
        $this->request->setSession($session);
        $this->request->cookies->set('test_session_name', 'session_cookie_val');
    }
}
