# Modules

Documentation of the custom modules in `public/modules/custom`.

## Service lifecycle

A service (`service` node) moves through the `service_moderation` workflow:

| State              | Description                                   |
|--------------------|-----------------------------------------------|
| `draft`            | Work in progress.                             |
| `ready_to_publish` | Waiting for a group administrator to publish. |
| `published`        | Publicly visible.                             |
| `outdated`         | Not checked or updated in time.               |
| `archived`         | No longer in use.                             |

Several modules react to the state changes and to the age of the services:

1. `service_manual_workflow` notifies the group administrators when a service
    is set _ready to publish_, and notifies the service provider when it is
    published.
2. `hel_tpm_update_reminder` reminds the updater of a published service to
    check it. If the service is still not updated, it is set to _outdated_ and
    the updaters are notified.
3. `service_manual_workflow` archives services that have been _outdated_ for
    two months.

## Key modules

This is a non-exhaustive list of custom modules.

### Service manual workflow (service_manual_workflow)

Provides workflow support for services: moderation events, notifications,
outdating and archival.

#### Events

`ServiceModerationEvent` is dispatched whenever the moderation state of a
service changes. Event names follow the template
`service_manual_workflow.{from_state}.to.{to_state}`, e.g.
`service_manual_workflow.draft.to.ready_to_publish`.

#### Event subscribers

| Subscriber                                  | Events                                                   | Description                                                                                                                      |
|---------------------------------------------|----------------------------------------------------------|----------------------------------------------------------------------------------------------------------------------------------|
| `ServiceStateChangedNotificationSubscriber` | `*.to.ready_to_publish`, `ready_to_publish.to.published` | Sends notification messages to the users who can publish the service, and to the service provider when the service is published. |
| `ServiceStateOutdatedSubscriber`            | `published.to.outdated`, `draft.to.outdated`             | Sets service outdated.                                                                                                           |
| `ServiceStateArchivedSubscriber`            | `*.to.archived`                                          | Sets service archived.                                                                                                           |

#### Archival

On cron, services that have been in the _outdated_ state for more than two
months are added to the `service_manual_workflow_service_archival_queue` queue,
which sets them to _archived_.

### Update reminder (hel_tpm_update_reminder)

Reminds the users responsible for a service to periodically check it. Runs on
cron at most once every 24 hours and processes the services in the
`hel_tpm_update_reminder_service` queue. The time limits are defined in
`UpdateReminderUtility`:

1. First reminder to the service provider updater 120 days after the last update.
2. Second reminder 15 days later.
3. 15 days after the second reminder, the service is set to _outdated_ and both
   the service provider updater and the responsible updater are informed.

The reminder counters are reset when the service changes state or is saved by
its updater. It's not reset when admin saves the service.

### User expiry (hel_tpm_user_expiry)

Handles unused user accounts on cron:

- Sends account expiry reminders (`1st_user_account_expiry_reminder`,
  `2nd_user_account_expiry_reminder`) to inactive users, and blocks them when
  the time limit passes.
- Blocks users who never activated their accounts.
- Anonymizes users that have been blocked for more than a month.

The settings can be changed from the module's settings form.

### Group modifications (hel_tpm_group) and group invite (hel_tpm_group_invite)

`hel_tpm_group` contains the customizations of the Group module, including:

- Adds group based grants to give view access for unpublished services.
- Dispatches events when group memberships are changed.
- Allows group admins to reactivate blocked group members.
- Validates that group titles are unique.
- Finds services whose updaters are missing (e.g. removed from the group), and
  lists groups without administrators.
- Provides the group and user selection widgets and many Views plugins used in
  the group admin views.

`hel_tpm_group_invite` provides the invitation workflow for adding new users to
groups.

### Mail tools (hel_tpm_mail_tools)

Utilities for messages and email: a common `MessageSender` service used by the
other modules, mail monitoring, and a way to prevent sending messages.

### File garbage collector (hel_tpm_file_garbage_collector)

Removes old and unused files. Provides Drush commands to check and collect
unused files.

### General (hel_tpm_general)

General customizations, including:

- Field types, widgets and formatters.
- Access handling for group node creation and revision lists.
- Drush `sql:sanitize` plugins for usernames, contact info and group
  relationships.
- Purge queue plugins.

### Editorial customizations (hel_tpm_editorial)

Holds the editorial customizations and mostly changes how editors work with
services and notification messages.

### Forms (hel_tpm_forms)

Implements multistep service edit form and related field widgets.

