<?php

namespace Drupal\reference_blocked_users\Plugin\EntityReferenceSelection;

use Drupal\Core\Entity\Attribute\EntityReferenceSelection;
use Drupal\Core\Entity\Plugin\EntityReferenceSelection\DefaultSelection;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\user\Plugin\EntityReferenceSelection\UserSelection;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Reference blocked users in an entity reference field.
 */
#[EntityReferenceSelection(
  id: "default:reference_blocked_users",
  label: new TranslatableMarkup("Reference Blocked Users"),
  entity_types: ["user"],
  group: "default",
  weight: 10
)]
final class ReferenceAllUsers extends UserSelection {

  /**
   * {@inheritdoc}
   *
   * The native `static` return type is declared here deliberately.
   * PluginBase::create() has no return type, and Symfony's DebugClassLoader
   * warns that core "might add static as a native return type declaration in
   * the future", naming this child class. Declaring it now is forward
   * compatible on both supported majors: a parent that later declares the same
   * type still matches, and a parent with no type always matches.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   Plugin configuration.
   * @param string $plugin_id
   *   Plugin ID.
   * @param mixed $plugin_definition
   *   Plugin definition.
   *
   * @return static
   *   The configured plugin instance.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('entity_type.manager'),
      $container->get('module_handler'),
      $container->get('current_user'),
      $container->get('database'),
      $container->get('entity_field.manager'),
      $container->get('entity_type.bundle.info'),
      $container->get('entity.repository'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * Returns QueryInterface natively for the same reason as create() above:
   * DefaultSelection::buildEntityQuery() declares no return type, and
   * DebugClassLoader asks child classes to declare it before core does.
   * Both branches below already return a QueryInterface.
   *
   * @param string|null $match
   *   Text to match the label against.
   * @param string $match_operator
   *   The operator to use for matching.
   *
   * @return \Drupal\Core\Entity\Query\QueryInterface
   *   The query object that can query the given entity type.
   */
  protected function buildEntityQuery($match = NULL, $match_operator = 'CONTAINS'): QueryInterface {
    // For user with the referenced blocked users' permission.
    if (!$this->currentUser->hasPermission('administer users') &&
         $this->currentUser->hasPermission('reference blocked users')) {

      return $this->buildEntityQueryForAllUsers($match, $match_operator);

    }

    return parent::buildEntityQuery($match, $match_operator);
  }

  /**
   * Builds a custom EntityQuery to get referenced blocked users.
   *
   * @param string|null $match
   *   Text to match the label against.
   * @param string $match_operator
   *   The operation the matching should be done with.
   *
   * @return \Drupal\Core\Entity\Query\QueryInterface
   *   The query object that can query the given entity type.
   */
  protected function buildEntityQueryForAllUsers(?string $match = NULL, string $match_operator = 'CONTAINS'): QueryInterface {
    // Start from core's general query, not from UserSelection's, which leaves
    // blocked accounts out. It adds the field's sort setting and the
    // "entity_reference" tag, which other modules use to hide accounts.
    $query = DefaultSelection::buildEntityQuery();
    $configuration = $this->getConfiguration();

    // Filter out the Anonymous user if the selection handler is configured to
    // exclude it.
    if (!$configuration['include_anonymous']) {
      $query->condition('uid', 0, '<>');
    }

    // The user entity doesn't have a label column. Match the typed text against
    // the username and, for accounts that may view email addresses, the email
    // address. Core's UserSelection only matches the username.
    if (isset($match)) {
      $group = $query->orConditionGroup()
        ->condition('name', $match, $match_operator);
      // The same permission as for the "mail" field. Accounts with "administer
      // users" never get here.
      // @see \Drupal\user\UserAccessControlHandler::checkFieldAccess()
      if ($this->currentUser->hasPermission('view user email addresses')) {
        $group->condition('mail', $match, $match_operator);
      }
      $query->condition($group);
    }

    // Filter by role.
    if (!empty($configuration['filter']['role'])) {
      $query->condition('roles', $configuration['filter']['role'], 'IN');
    }

    return $query;
  }

}
