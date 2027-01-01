# Changelog

## [2.0.2] — 2027-01-01

### Changed
- Searching for a user by email address needs the core permission "View user email addresses".

### Fixed
- User reference fields that were created before this module was installed now offer blocked users to roles with the "Reference blocked users" permission. Before, each field had to be saved again first.
- Uninstalling the module no longer leaves user reference fields without any users to choose from. Fields that were saved while it was installed go back to core's own user selection.
- The list of users follows the "Sort by" setting of the field, and another module can limit it with `hook_query_entity_reference_alter()`, as in core.
