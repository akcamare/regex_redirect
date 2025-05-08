<?php

namespace Drupal\Tests\regex_redirect\Unit;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\StatementInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\regex_redirect\Entity\RegexRedirect;
use Drupal\Tests\UnitTestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Tests regex redirects repository.
 */
class RegexRedirectTestBase extends UnitTestCase {

  use ProphecyTrait;
  use StringTranslationTrait;

  /**
   * The mock container.
   *
   * @var \Drupal\Core\DependencyInjection\ContainerBuilder
   */
  protected $container;

  /**
   * The entity type manager ObjectProphecy.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy|EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The regex redirect entity ObjectProphecy.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy|RegexRedirect
   */
  protected $regexRedirect;

  /**
   * The regex redirect storage ObjectProphecy.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy|EntityStorageInterface
   */
  protected $regexRedirectStorage;

  /**
   * The url ObjectProphecy.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy|Url
   */
  protected $url;

  /**
   * The statement ObjectProphecy.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy|StatementInterface
   */
  protected $statement;

  /**
   * The database connection ObjectProphecy.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy|Connection
   */
  protected $connection;

  /**
   * The request ObjectProphecy.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy|Request
   */
  protected $request;

  /**
   * The request stack ObjectProphecy.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy|RequestStack
   */
  protected $requestStack;

  /**
   * The config factory.
   *
   * @var \Prophecy\Prophecy\ObjectProphecy|ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * {@inheritdoc}
   */
  public function setUp(): void {
    parent::setUp();

    $this->container = new ContainerBuilder();
    $this->container->set('string_translation', $this->getStringTranslationStub());

    $this->entityTypeManager = $this->prophesize(EntityTypeManagerInterface::class);
    $this->regexRedirect = $this->prophesize(RegexRedirect::class);
    $this->regexRedirectStorage = $this->prophesize(EntityStorageInterface::class);
    $this->url = $this->prophesize(Url::class);
    $this->statement = $this->prophesize(StatementInterface::class);
    $this->connection = $this->prophesize(Connection::class);
    $this->request = $this->prophesize(Request::class);
    $this->requestStack = $this->prophesize(RequestStack::class);
    $this->configFactory = $this->prophesize(ConfigFactoryInterface::class);

    \Drupal::setContainer($this->container);
  }

  /**
   * Retrieve 'queried' regex redirect entities.
   *
   * @param array $values
   *   The redirect data.
   *
   * @return array
   *   An array containing regex redirect objects with the necessary values.
   */
  protected static function getQueryObject(array $values) {
    $redirects = [];
    foreach ($values as $value) {
      $redirect_object = new \stdClass();
      $redirect_object->regex_redirect_source = $value['source'];
      $redirect_object->rid = $value['id'];
      $redirects[] = $redirect_object;
    }

    return $redirects;
  }

  /**
   * Set default config.
   */
  protected function setConfigDefaults() {
    $config = $this->prophesize(ImmutableConfig::class);
    $config->get('blacklisted_source_paths')->willReturn(['/admin'])->shouldBeCalled();
    $this->configFactory->get('regex_redirect.settings')->willReturn($config->reveal())->shouldBeCalled();
  }

  /**
   * Data provider for test.
   */
  public function getValidRedirects() {
    return [
      [
        [
          [
            'id' => 1,
            'source' => 'article-with-an-unnecessary-long-name',
            'redirect' => '/article',
            'actual' => 'article-with-an-unnecessary-long-name',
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
            'actual' => 'test/abc1',
            'expected' => '/success/abc1',
          ],
        ],
      ],
      [
        [
          [
            'id' => 3,
            'source' => 'chapter\/(?P<chapternr>[0-9\.]+)\/page\/(?P<pagenr>[0-9\.]+)\/paragraph\/(?P<paragraph>[0-9a-z]+)',
            'redirect' => '/<chapternr>/<pagenr>/<paragraph>',
            'actual' => 'chapter/3/page/623/paragraph/4b',
            'expected' => '/3/623/4b',
          ],
        ],
      ],
      [
        [
          [
            'id' => 4,
            'source' => 'characters\/(?P<char>[0-9a-z#$%^&*()+=-]+)',
            'redirect' => '/c/<char>',
            'actual' => 'characters/%23%24%25%5Easdf%26%2A%28%29%2Bq234%3D-',
            'expected' => '/c/%23%24%25%5Easdf%26%2A%28%29%2Bq234%3D-',
          ],
        ],
      ],
      [
        [
          [
            'id' => 5,
            'source' => 'query_parameters\?query=(?P<char>[0-9a-z#$%^&*()+=-]+)\&param2=(?P<char2>[0-9a-z]+)',
            'redirect' => '/qp?query=<char>&param2=<char2>',
            'actual' => 'query_parameters?query=%23%24%25%5Easdf%26%2A%28%29%2Bq234%3D-&param2=anotherone1',
            'expected' => '/qp?query=%23%24%25%5Easdf%26%2A%28%29%2Bq234%3D-&param2=anotherone1',
          ],
        ],
      ],
    ];
  }

}
