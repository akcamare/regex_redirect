<?php

namespace Drupal\Tests\regex_redirect\Unit;

use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\PathProcessor\InboundPathProcessorInterface;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\path_alias\AliasManagerInterface;
use Drupal\redirect\RedirectChecker;
use Drupal\regex_redirect\EventSubscriber\RegexRedirectRequestSubscriber;
use Drupal\regex_redirect\RegexRedirectRepository;
use Prophecy\Argument;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\RequestContext;

/**
 * Tests the regex redirects request event subscriber.
 *
 * @coversDefaultClass \Drupal\regex_redirect\EventSubscriber\RegexRedirectRequestSubscriber
 */
class RegexRedirectRequestSubscriberTest extends RegexRedirectTestBase {

  /**
   * The redirect checker service.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy|RedirectChecker
   */
  protected $checker;

  /**
   * Path processor.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy|InboundPathProcessorInterface
   */
  protected $pathProcessor;

  /**
   * Alias manager.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy|AliasManagerInterface
   */
  protected $aliasManager;

  /**
   * The language manager service.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy|LanguageManagerInterface
   */
  protected $languageManager;

  /**
   * {@inheritdoc}
   */
  public function setUp(): void {
    parent::setUp();

    $this->checker = $this->prophesize(RedirectChecker::class);
    $this->pathProcessor = $this->prophesize(InboundPathProcessorInterface::class);
    $this->aliasManager = $this->prophesize(AliasManagerInterface::class);
    $this->languageManager = $this->prophesize(LanguageManagerInterface::class);
  }

  /**
   * @covers ::onKernelRequestCheckRegexRedirect
   * @dataProvider getValidRedirects
   *
   * @throws \Drupal\redirect\Exception\RedirectLoopException
   * @throws \Drupal\Core\TypedData\Exception\MissingDataException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   */
  public function testWithMatchingRedirect($data) {
    $query_object = self::getQueryObject($data);

    $this->url->toUriString()->willReturn($data[0]['redirect'])->shouldBeCalled();
    $this->url->isRouted()->willReturn(TRUE)->shouldBeCalled();
    $this->url->setAbsolute()->willReturn($this->url)->shouldBeCalled();
    $this->url->toString()->willReturn($data[0]['expected'])->shouldBeCalled();

    $this->regexRedirect->getRedirectUrl()->willReturn($this->url->reveal())->shouldBeCalled();
    $this->regexRedirect->setRedirect($data[0]['expected'])->shouldBeCalled();
    $this->regexRedirect->getStatusCode()->willReturn(301)->shouldBeCalled();
    $this->regexRedirect->getCacheContexts()->willReturn([])->shouldBeCalled();
    $this->regexRedirect->getCacheTags()->willReturn([])->shouldBeCalled();
    $this->regexRedirect->getCacheMaxAge()->willReturn(0)->shouldBeCalled();

    $this->regexRedirectStorage->load(Argument::any())->willReturn($this->regexRedirect->reveal())->shouldBeCalled();
    $this->entityTypeManager->getStorage('regex_redirect')->willReturn($this->regexRedirectStorage->reveal())->shouldBeCalled();
    $this->statement->fetchAll()->willReturn($query_object)->shouldBeCalled();
    $this->connection->query(Argument::any())->willReturn($this->statement->reveal())->shouldBeCalled();

    $this->request->getBaseUrl()->willReturn(Argument::any())->shouldBeCalled();
    $this->requestStack->getCurrentRequest()->willReturn($this->request->reveal())->shouldBeCalled();
    $this->setConfigDefaults();
    $event = $this->getGetResponseEventStub($data[0]['actual']);

    $language = $this->prophesize(LanguageInterface::class);
    $language->getId()->willReturn('en')->shouldBeCalled();

    $this->checker->canRedirect(Argument::any())->willReturn(TRUE)->shouldBeCalled();
    $this->languageManager->getCurrentLanguage()->willReturn($language->reveal());
    $this->aliasManager->getAliasByPath('/' . $data[0]['actual'])->willReturn('/' . $data[0]['actual'])->shouldBeCalled();

    $parsed = parse_url($data[0]['actual']);
    $this->pathProcessor->processInbound('/' . $parsed['path'], Argument::any())->willReturn('/' . $parsed['path'])->shouldBeCalled();

    $regex_redirect_repository = new RegexRedirectRepository(
      $this->entityTypeManager->reveal(),
      $this->connection->reveal(),
      $this->requestStack->reveal(),
      $this->configFactory->reveal()
    );

    $subscriber = new RegexRedirectRequestSubscriber(
      $regex_redirect_repository,
      $this->languageManager->reveal(),
      $this->checker->reveal(),
      new RequestContext(),
      $this->pathProcessor->reveal(),
      $this->aliasManager->reveal(),
    );

    // Run the main redirect method.
    $subscriber->onKernelRequestCheckRegexRedirect($event);
    $response = $event->getResponse();
    self::assertInstanceOf(TrustedRedirectResponse::class, $response);
    self::assertEquals($response->getTargetUrl(), $data[0]['expected']);
  }

  /**
   * Gets request event object.
   *
   * @param $url
   *   The url.
   *
   * @return \Symfony\Component\HttpKernel\Event\RequestEvent
   */
  protected function getGetResponseEventStub($url) {
    $request = Request::create($url, 'GET', [], [], [], ['SCRIPT_NAME' => 'index.php']);

    $prophecy = $this->prophesize(HttpKernelInterface::class);
    return new RequestEvent($prophecy->reveal(), $request, HttpKernelInterface::MAIN_REQUEST);
  }
}
