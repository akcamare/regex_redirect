<?php

namespace Drupal\Tests\regex_redirect\Unit;

use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\EntityInterface;
use Drupal\redirect\Exception\RedirectLoopException;
use Drupal\regex_redirect\RegexRedirectRepository;
use Prophecy\Argument;

/**
 * Tests regex redirects repository.
 *
 * @coversDefaultClass \Drupal\regex_redirect\RegexRedirectRepository
 */
class RegexRedirectRepositoryTest extends RegexRedirectTestBase {

  /**
   * @covers ::findMatchingRedirect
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
    $this->url->toString()->willReturn($data[0]['redirect'])->shouldBeCalled();
    $this->regexRedirect->getRedirectUrl()->willReturn($this->url->reveal())->shouldBeCalled();
    $this->regexRedirect->setRedirect($data[0]['expected'])->shouldBeCalled();
    $this->regexRedirectStorage->load(Argument::any())->willReturn($this->regexRedirect->reveal())->shouldBeCalled();
    $this->entityTypeManager->getStorage('regex_redirect')->willReturn($this->regexRedirectStorage->reveal())->shouldBeCalled();
    $this->statement->fetchAll()->willReturn($query_object)->shouldBeCalled();
    $this->connection->query(Argument::any())->willReturn($this->statement->reveal())->shouldBeCalled();
    $this->request->getBaseUrl()->willReturn(Argument::any())->shouldBeCalled();
    $this->requestStack->getCurrentRequest()->willReturn($this->request->reveal())->shouldBeCalled();
    $this->setConfigDefaults();

    $regex_redirect_repository = new RegexRedirectRepository(
      $this->entityTypeManager->reveal(),
      $this->connection->reveal(),
      $this->requestStack->reveal(),
      $this->configFactory->reveal()
    );
    $result = $regex_redirect_repository->findMatchingRedirect($data[0]['actual']);
    $this->assertInstanceOf(EntityInterface::class, $result);
  }

  /**
   * Data provider for test.
   */
  public static function getValidRecursiveRedirects() {
    return [
      [
        [
          [
            'id' => 1,
            'source' => 'first-page',
            'redirect' => 'base.org/second-page',
            'actual' => 'first-page',
            'expected' => 'base.org/second-page',
          ],
          [
            'id' => 2,
            'source' => 'second-page',
            'redirect' => 'base.org/third-page',
            'actual' => 'second-page',
            'expected' => 'base.org/third-page',
          ],
        ],
      ],
      [
        [
          [
            'id' => 1,
            'source' => 'test\/(?P<alphanumerical>[0-9a-z]+)',
            'redirect' => 'base.org/success/<alphanumerical>',
            'actual' => 'test/abc1',
            'expected' => 'base.org/success/abc1',
          ],
          [
            'id' => 2,
            'source' => '^success\/(?P<alphanumerical>[0-9a-z]+)$',
            'redirect' => 'base.org/another-success/<alphanumerical>',
            'actual' => 'success/abc1',
            'expected' => 'base.org/another-success/abc1',
          ],
        ],
      ],
      [
        [
          [
            'id' => 1,
            'source' => 'chapter\/(?P<chapternr>[0-9\.]+)\/page\/(?P<pagenr>[0-9\.]+)\/paragraph\/(?P<paragraph>[0-9a-z]+)',
            'redirect' => 'base.org/book/<chapternr>/<pagenr>/<paragraph>',
            'actual' => 'chapter/3/page/623/paragraph/4b',
            'expected' => 'base.org/book/3/623/4b',
          ],
          [
            'id' => 2,
            'source' => '^book\/(?P<chapternr>[0-9\.]+)\/(?P<pagenr>[0-9\.]+)\/(?P<paragraph>[0-9a-z]+)$',
            'redirect' => 'base.org/<chapternr>-<pagenr>-<paragraph>',
            'actual' => 'book/3/623/4b',
            'expected' => 'base.org/3-623-4b',
          ],
        ],
      ],
    ];
  }

  /**
   * @covers ::findMatchingRedirect
   * @dataProvider getValidRecursiveRedirects
   *
   * @throws \Drupal\redirect\Exception\RedirectLoopException
   * @throws \Drupal\Core\TypedData\Exception\MissingDataException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   */
  public function testWithMatchingRecurrentRedirects($data) {
    $query_object = self::getQueryObject($data);

    $this->url->toUriString()->willReturn($data[0]['redirect'], $data[1]['redirect'])->shouldBeCalled();
    $this->url->toString()->willReturn($data[0]['redirect'], $data[1]['redirect'])->shouldBeCalled();
    $this->regexRedirect->getRedirectUrl()->willReturn($this->url->reveal())->shouldBeCalled();
    $this->regexRedirect->setRedirect($data[0]['expected'])->shouldBeCalled();
    $this->regexRedirect->setRedirect($data[1]['expected'])->shouldBeCalled();
    $this->regexRedirectStorage->load(Argument::any())->willReturn($this->regexRedirect->reveal())->shouldBeCalled();
    $this->entityTypeManager->getStorage('regex_redirect')->willReturn($this->regexRedirectStorage->reveal())->shouldBeCalled();
    $this->statement->fetchAll()->willReturn($query_object)->shouldBeCalled();
    $this->connection->query(Argument::any())->willReturn($this->statement->reveal())->shouldBeCalled();
    $this->request->getBaseUrl()->willReturn('base.org')->shouldBeCalled();
    $this->requestStack->getCurrentRequest()->willReturn($this->request->reveal())->shouldBeCalled();
    $this->setConfigDefaults();

    $regex_redirect_repository = new RegexRedirectRepository(
      $this->entityTypeManager->reveal(),
      $this->connection->reveal(),
      $this->requestStack->reveal(),
      $this->configFactory->reveal()
    );
    $result = $regex_redirect_repository->findMatchingRedirect($data[0]['actual']);
    $this->assertInstanceOf(EntityInterface::class, $result);
  }

  /**
   * Data provider for test.
   */
  public static function getNonRedirects() {
    return [
      [
        [
          [
            'actual' => 'admin/page',
          ],
        ],
      ],
      [
        [
          [
            'actual' => 'node/type/1',
          ],
        ],
      ],
    ];
  }

  /**
   * @covers ::findMatchingRedirect
   * @dataProvider getNonRedirects
   *
   * @throws \Drupal\redirect\Exception\RedirectLoopException
   * @throws \Drupal\Core\TypedData\Exception\MissingDataException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   */
  public function testForNonRequiredRedirect($data) {
    $this->connection->query(Argument::any())->shouldNotBeCalled();
    $config = $this->prophesize(ImmutableConfig::class);
    $config->get('blacklisted_source_paths')->willReturn(['/admin', '/node'])->shouldBeCalled();
    $this->configFactory->get('regex_redirect.settings')->willReturn($config->reveal())->shouldBeCalled();

    $regex_redirect_repository = new RegexRedirectRepository(
      $this->entityTypeManager->reveal(),
      $this->connection->reveal(),
      $this->requestStack->reveal(),
      $this->configFactory->reveal()
    );
    $result = $regex_redirect_repository->findMatchingRedirect($data[0]['actual']);
    $this->assertNull($result);
  }

  /**
   * @covers ::findMatchingRedirect
   *
   * @throws \Drupal\redirect\Exception\RedirectLoopException
   * @throws \Drupal\Core\TypedData\Exception\MissingDataException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   */
  public function testForNoRedirects() {
    $this->entityTypeManager->getStorage('regex_redirect')->shouldNotBeCalled();
    $this->statement->fetchAll()->willReturn(NULL)->shouldBeCalled();
    $this->connection->query(Argument::any())->willReturn($this->statement->reveal())->shouldBeCalled();
    $this->setConfigDefaults();

    $regex_redirect_repository = new RegexRedirectRepository(
      $this->entityTypeManager->reveal(),
      $this->connection->reveal(),
      $this->requestStack->reveal(),
      $this->configFactory->reveal()
    );
    $result = $regex_redirect_repository->findMatchingRedirect('search/page');
    $this->assertNull($result);
  }

  /**
   * Data provider for test.
   */
  public static function getRedirectsWithoutMatches() {
    return [
      [
        [
          [
            'id' => 1,
            'source' => 'article-with-an-unnecessary-long-name',
            'redirect' => '/article',
            'actual' => 'article-with-but-not-quite-the-same-name',
            'expected' => '/article',

          ],
        ],
      ],
      [
        [
          [
            'id' => 2,
            'source' => 'test\/(?P<alphanumerical>[0-9a-z]+)',
            'redirect' => '/success/<alphanumerical>',
            'actual' => 'testing/abc1',
            'expected' => '/success/abc1',
          ],
        ],
      ],
    ];
  }

  /**
   * @covers ::findMatchingRedirect
   * @dataProvider getRedirectsWithoutMatches
   *
   * @throws \Drupal\redirect\Exception\RedirectLoopException
   * @throws \Drupal\Core\TypedData\Exception\MissingDataException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   */
  public function testWithNoMatching($data) {
    $query_object = self::getQueryObject($data);

    $this->entityTypeManager->getStorage('regex_redirect')->shouldNotBeCalled();
    $this->statement->fetchAll()->willReturn($query_object)->shouldBeCalled();
    $this->connection->query(Argument::any())->willReturn($this->statement->reveal())->shouldBeCalled();
    $this->setConfigDefaults();

    $regex_redirect_repository = new RegexRedirectRepository(
      $this->entityTypeManager->reveal(),
      $this->connection->reveal(),
      $this->requestStack->reveal(),
      $this->configFactory->reveal()
    );
    $result = $regex_redirect_repository->findMatchingRedirect($data[0]['actual']);
    $this->assertNull($result);
  }

  /**
   * Data provider for test.
   */
  public static function getRedirectLoopData() {
    return [
      [
        [
          [
            'id' => 1,
            'source' => 'page',
            'redirect' => '/page',
            'actual' => 'page',
            'expected' => '/page',
          ],
        ],
      ],
      [
        [
          [
            'id' => 1,
            'source' => 'initial-page',
            'redirect' => '/another-page',
            'actual' => 'initial-page',
            'expected' => '/another-page',
          ],
          [
            'id' => 2,
            'source' => 'another-page',
            'redirect' => '/initial-page',
            'actual' => 'another-page',
            'expected' => '/initial-page',
          ],
        ],
      ],
      [
        [
          [
            'id' => 1,
            'source' => 'initial-page',
            'redirect' => '/another-page',
            'actual' => 'initial-page',
            'expected' => '/another-page',
          ],
          [
            'id' => 2,
            'source' => 'another-page',
            'redirect' => '/yet-another-page',
            'actual' => 'another-page',
            'expected' => '/yet-another-page',
          ],
          [
            'id' => 3,
            'source' => 'yet-another-page',
            'redirect' => '/initial-page',
            'actual' => 'yet-another-page',
            'expected' => '/initial-page',
          ],
        ],
      ],
    ];
  }

  /**
   * @covers ::findMatchingRedirect
   * @dataProvider getRedirectLoopData
   *
   * @throws \Drupal\redirect\Exception\RedirectLoopException
   * @throws \Drupal\Core\TypedData\Exception\MissingDataException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   */
  public function testForRedirectLoop($data) {
    $query_object = self::getQueryObject($data);

    $this->url->toUriString()->willReturn($data[0]['redirect'])->shouldBeCalled();
    $this->url->toString()->willReturn($data[0]['redirect'])->shouldBeCalled();
    $this->regexRedirect->getRedirectUrl()->willReturn($this->url->reveal())->shouldBeCalled();
    $this->regexRedirect->setRedirect($data[0]['expected'])->shouldBeCalled();
    $this->regexRedirect->getSourceUrl()->willReturn($data[0]['source']);
    $this->regexRedirect->id()->willReturn($data[0]['id']);
    $this->regexRedirectStorage->load(Argument::any())->willReturn($this->regexRedirect->reveal())->shouldBeCalled();
    $this->entityTypeManager->getStorage('regex_redirect')->willReturn($this->regexRedirectStorage->reveal())->shouldBeCalled();
    $this->statement->fetchAll()->willReturn($query_object)->shouldBeCalled();
    $this->connection->query(Argument::any())->willReturn($this->statement->reveal())->shouldBeCalled();
    $this->request->getBaseUrl()->willReturn(Argument::any())->shouldBeCalled();
    $this->requestStack->getCurrentRequest()->willReturn($this->request->reveal())->shouldBeCalled();
    $this->setConfigDefaults();

    $regex_redirect_repository = new RegexRedirectRepository(
      $this->entityTypeManager->reveal(),
      $this->connection->reveal(),
      $this->requestStack->reveal(),
      $this->configFactory->reveal()
    );
    $this->expectException(RedirectLoopException::class);
    $regex_redirect_repository->findMatchingRedirect($data[0]['actual']);
  }

}
