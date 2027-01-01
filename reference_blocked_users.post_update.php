<?php

/**
 * @file
 * Post update functions for Reference Blocked Users.
 */

declare(strict_types=1);

/**
 * Rebuild caches so existing user reference fields use this module.
 */
function reference_blocked_users_post_update_alter_user_selection(): void {
  // Empty on purpose: running any update rebuilds the container, which finds
  // the new hook, and clears the cached selection plugin definitions.
}
