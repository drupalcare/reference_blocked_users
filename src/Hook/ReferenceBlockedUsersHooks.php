<?php

declare(strict_types=1);

namespace Drupal\reference_blocked_users\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\reference_blocked_users\Plugin\EntityReferenceSelection\ReferenceAllUsers;
use Drupal\user\Plugin\EntityReferenceSelection\UserSelection;

/**
 * Hook implementations for the Reference Blocked Users module.
 */
final class ReferenceBlockedUsersHooks {

  /**
   * Implements hook_entity_reference_selection_alter().
   *
   * Core stores a plugin ID in each field when the field is saved. A field that
   * was saved before this module was installed holds "default:user", so core
   * never looks for this module's own plugin there. A class that another module
   * put in place of core's class is left alone.
   *
   * @param array<string, array<string, mixed>> $plugins
   *   The selection plugin definitions, keyed by plugin ID.
   */
  #[Hook('entity_reference_selection_alter')]
  public function entityReferenceSelectionAlter(array &$plugins): void {
    if (($plugins['default:user']['class'] ?? NULL) === UserSelection::class) {
      $plugins['default:user']['class'] = ReferenceAllUsers::class;
    }
  }

}
