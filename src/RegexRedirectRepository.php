<?php

namespace Drupal\regex_redirect;

use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\Language;
use Drupal\regex_redirect\Entity\RegexRedirect;
use Drupal\redirect\Exception\RedirectLoopException;
use Drupal\redirect\RedirectRepository;

/**
 * Class RegexRedirectRepository, extends repository of the redirect module.
 *
 * @package Drupal\regex_redirect
 */
class RegexRedirectRepository extends RedirectRepository {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $manager;

  /**
   * Constructs a RegexRedirectRequestSubscriber object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $manager
   *   The entity manager service.
   * @param \Drupal\Core\Database\Connection $connection
   *   The database connection.
   */
  public function __construct(EntityTypeManagerInterface $manager, Connection $connection) {
    $this->manager = $manager;
    $this->connection = $connection;
  }

  /**
   * Gets a redirect for given path, query and language.
   *
   * The redirect contrib module uses configuration settings for queries,
   * this contrib module will always allow queries. Unlike the redirect
   * module, this function will not be basing queries on hashes since that
   * does not work for regex patterns.
   *
   * @param string $source_path
   *   The redirect source path.
   * @param array $query
   *   The redirect source path query.
   * @param string $language
   *   The language for which is the redirect.
   *
   * @return \Drupal\regex_redirect\Entity\RegexRedirect
   *   The matched redirect entity.
   *
   * @throws \Drupal\redirect\Exception\RedirectLoopException
   */
  public function findMatchingRedirect($source_path, array $query = [], $language = Language::LANGCODE_NOT_SPECIFIED) {
    // Checks whether the current page needs to be redirected.
    if ($this->requiresRedirect($source_path) === FALSE) {
      return NULL;
    }

    // Load all regex redirects by source path. A direct query is used to
    // improve performance.
    $regex_paths = $this->connection->query('SELECT regex_redirect_source FROM {regex_redirect}')->fetchAll();
    if (empty($regex_paths)) {
      return NULL;
    }

    // For each database entry, check whether there is a match with the source
    // path. There should not be too many entries in the database to avoid
    // performance issues. Unfortunately, checking via hashes is impossible
    // in combination with regular expressions.
    $rid = NULL;
    $named_captures = NULL;
    foreach ($regex_paths as $value) {
      $path = $value->regex_redirect_source;

      $delimiter = '/';
      $regex_path = $delimiter . $path . $delimiter;

      // Match the source url with the regex pattern of the database entry
      // and return the matches. The entire source path is matched via regex.
      $regex_match = preg_match($regex_path, $source_path, $matches);

      // Do not run the query if there is no regex match.
      if ($regex_match !== 1) {
        continue;
      }

      // Retrieve the valid named captures.
      $named_captures = [];
      foreach ($matches as $key => $match) {
        if (is_numeric($key)) {
          continue;
        }
        $named_captures[$key] = $match;
      }
      // Retrieve the rid of the entity where the regex matches the source url.
      // This should only be a single value because the create/edit form
      // validates on duplicates and the full source url is checked via regex.
      $rid = $this->connection->query('SELECT rid FROM {regex_redirect} WHERE regex_redirect_source = (:source_path)', [':source_path' => $path])->fetchField();
    }

    if (!empty($rid)) {
      // Check if this is a loop.
      if (in_array($rid, $this->foundRedirects)) {
        throw new RedirectLoopException('/' . $source_path, $rid);
      }

      // Load the redirect.
      $this->foundRedirects[] = $rid;
      $redirect = $this->load($rid);

      // Replaced all the named capture names in the redirect with the
      // matched values from the source.
      $redirect_regex_url = str_replace('base:', '', $redirect->getRedirectUrl()->toUriString());
      if (!empty($named_captures) && !empty($redirect_regex_url)) {
        foreach ($named_captures as $key => $value) {
          $pattern = '/<' . $key . '>/';
          $redirect_regex_url = preg_replace($pattern, $value, $redirect_regex_url);
        }
      }
      // Set the redirect with the specific url.
      $redirect->setRedirect($redirect_regex_url);

      // Find chained redirects.
      if ($recursive = $this->findByRegexRedirect($redirect, $language)) {
        // Reset found redirects.
        $this->foundRedirects = [];
        return $recursive;
      }

      return $redirect;
    }

    return NULL;
  }

  /**
   * Helper function to find regex redirects.
   *
   * @param \Drupal\regex_redirect\Entity\RegexRedirect $redirect
   *   The redirect object.
   * @param string $language
   *   The language to use.
   *
   * @return mixed
   *   Return a redirect object or NULL.
   */
  protected function findByRegexRedirect(RegexRedirect $redirect, $language) {
    $uri = $redirect->getRedirectUrl();
    // A RequestStack dependency injection should be used here, but this has
    // to be implemented in the redirect contrib module first.
    $base_url = \Drupal::request()->getBaseUrl();
    $path = ltrim(substr($uri->toString(), strlen($base_url)), '/');
    // No queries in the regex redirect, so second argument is an empty array.
    return $this->findMatchingRedirect($path, [], $language);
  }

  /**
   * Finds redirects based on the source path.
   *
   * @param string $source_path
   *   The redirect source path (without the query).
   *
   * @return \Drupal\regex_redirect\Entity\RegexRedirect[]
   *   Array of redirect entities.
   */
  public function findBySourcePath($source_path) {
    $ids = $this->manager->getStorage('regex_redirect')->getQuery()
      ->condition('regex_redirect_source.path', $source_path, 'LIKE')
      ->execute();
    return $this->manager->getStorage('regex_redirect')->loadMultiple($ids);
  }

  /**
   * Load redirect entity by id.
   *
   * @param int $redirect_id
   *   The redirect id.
   *
   * @return \Drupal\regex_redirect\Entity\RegexRedirect
   *   The regex redirect entity.
   */
  public function load($redirect_id) {
    return $this->manager->getStorage('regex_redirect')->load($redirect_id);
  }

  /**
   * Loads multiple redirect entities.
   *
   * @param array $redirect_ids
   *   Redirect ids to load.
   *
   * @return \Drupal\regex_redirect\Entity\RegexRedirect[]
   *   List of redirect entities.
   */
  public function loadMultiple(array $redirect_ids = NULL) {
    return $this->manager->getStorage('regex_redirect')->loadMultiple($redirect_ids);
  }

  /**
   * Checks whether the current page needs to be redirected.
   *
   * @param string $source_path
   *   The redirect source path.
   *
   * @return bool
   *   Requires redirect.
   */
  public function requiresRedirect($source_path) {
    // Return NULL on existing nodes and admin pages to avoid queries on
    // all pages.
    if (strpos($source_path, 'node/') === 0) {
      return FALSE;
    }
    elseif (strpos($source_path, 'admin/') === 0) {
      return FALSE;
    }
    else {
      return TRUE;
    }
  }

}
