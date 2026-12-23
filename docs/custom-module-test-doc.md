# Custom modules
## hel_tpm_contact_info
Provides a contact info entity.
### Tests written
* none
### Needs tests
* src/Entity/ContactInfo.php
  * entity create
  * entity update
  * entity delete

## hel_tpm_editorial
Editorial workflow customizations
### Tests written
* none
### Needs tests
* src/views/field/ServiceHasUnpublishedChanges.php
  * Test that field returns unpublished changes if 
    node is published but latest revision is not published
* src/Plugin/Validation/Constraint/NotificationMessageExpiryConstraint.php
  * Test validator works as designed
* src/Plugin/Field/FieldWidget/ParagraphsCustomWidget.php
  * Not currently in use
* src/Plugin/Field/FieldWidget/HelTpmEditorialDateRecurCustomWidget.php
  * Find out what needs to be tested.
  
## hel_tpm_forms
Provides paging and steps form service edit form.
### Needs tests
* hel_tpm_forms.module
  * hel_tpm_forms_service_location_generate_title_helper
    * Validate service location gets proper title.
  * Find out if there's more testable use cases.
  
## hel_tpm_general
General customization and tests for different features.
### Tests written
* tests/Functional/UsernameGenerateTest.php
  * Tests user creation and _hel_tpm_general_username function
### Needs tests
* src/Access/GroupNodeCreateAccessService.php
* src/Controller/GroupNodeAddServiceController.php
* src/Controller/ServiceInternalViewController.php
* src/Plugin/Field/FieldFormatter/IconFieldFormatter.php
* src/Plugin/Field/FieldFormatter/LanguageLinkToContentFormatter.php
  * Test that language links are created correctly
* src/Plugin/Field/FieldFormatter/RealUsernameFormatter.php
  * Not in use
* src/Plugin/Field/FieldWidget/InlineEntityFormComplexImproved.php
* src/Plugin/Field/FieldWidget/InlineEntityFormComplexMunicipalitySpecificWidget.php
* src/Plugin/views/area/AddServiceButton.php
* src/Plugin/views/field/GroupContentGroups.php

## hel_tpm_group
Contains group modifications
### Tests written
* tests/src/Kernel/HelTpmGroupSubscriberTest.php
  * src/EventSubscriber/HelTpmGroupSubscriber.php
  * src/Event/GroupSiteWideRoleChanged.php
  * src/Event/GroupMembershipChanged.php
### Needs tests
* src/EventSubscriber/HelTpmGroupRouteSubscriber.php
* src/Plugin/EntityReferenceSelection/GroupUserSelection.php
* src/Plugin/EntityReferenceSelection/ParentGroupSelection.php
* src/Plugin/Field/FieldWidget/GroupSelect2Widget.php
* src/Plugin/Field/FieldWidget/HtgEntityGroupFieldAutocompleteWidget.php
  * 
* src/Plugin/Field/FieldWidget/HtgUserReferenceSelectWidget.php
  * Not currently in use

## hel_tpm_group_invite
Provides invitation workflow for groups
### Tests written
* tests/Functional/GroupBulkInviteTest.php
### Needs tests
* Expand GroupBulkInviteTest to validate users are added with proper roles.

## hel_tpm_print_pdf
Provide a block with entity print link.
### Tests written
### Needs tests

## hel_tpm_migrate_tools (DEPRECATED)
### Tests written
### Needs tests

## hel_tpm_search
Provides search functionalities
### Tests written
### Needs tests
* src/Plugin/better_exposed_filters/filter/DropdownMultiselect.php
* src/Plugin/search_api/processor/ServiceProcessor.php

## hel_tpm_search_autosuggest
Provides custom auto suggestion widget for search
### Tests written
* 
### Needs tests
* Write browser tests for search autosuggest element.

## hel_tpm_service_dates
Custom formatter for service time and location field.
### Tests written
### Needs tests
* src/Plugin/Field/FieldFormatter/ServiceDateFieldFormatter.php
  * 
* src/Plugin/Field/FieldWidget/ServiceTimeAndPlaceWidgetWidget.php
  * Test that widget has working removal button.
## hel_tpm_sharer
Provide a block with sharer functions.
### Tests written
### Needs tests
* src/Plugin/Block/SharerBlock.php
  * Validate share block provides mailto-link for current node.
## hel_tpm_tooltips
Provides alteration for tooltips module
### Tests written
### Needs tests
* ?
## hel_tpm_update_reminder
Provides update reminders for services not updated in while.
### Tests written
### Needs tests
 * Test that update notification logic works as designed
## hel_tpm_url_shortener
Provides short links to search result pages and redirects them to the
original page.
### Tests written
* tests/src/Kernel/ShortenerRedirectSubscriberTest.php
  * src/EventSubscriber/HelTpmUrlShortenerSubscriber.php
    * Short link redirects to its target, records last usage, is not page
      cached; other paths still 404.
* tests/src/Kernel/ShortUrlServiceTest.php
  * src/ShortUrlService.php
    * Links for paths with and without a query, form query parameters
      removed, clashing codes regenerated, code format.
  * src/Entity/Shortenerredirect.php
    * Hash follows the target, so a retargeted link is not reused.
  * hel_tpm_url_shortener.post_update.php (recompute_hashes)
* tests/src/Kernel/ShortUrlAjaxControllerTest.php
  * src/Controller/ShortUrlAjaxController.php
    * Returns the short link; invalid, external, unrouted and inaccessible
      paths return 400.
* tests/src/Kernel/ShortUrlAjaxRouteTest.php
  * hel_tpm_url_shortener.routing.yml (shortener_ajax)
    * POST only, CSRF token required, anonymous users denied.
* tests/src/Kernel/ShortenUrlLinkFormTest.php
  * src/Form/ShortenUrlLinkForm.php
  * src/Form/ShortenUrlLinkFormViews.php
    * Block form creates a link from the submitted path; search page form
      keeps current_path out of the search URL; accessible markup (label
      tied to button, hide button, hidden attribute, role="status").
* tests/src/Kernel/ShortenerredirectFormTest.php
  * src/Form/ShortenerredirectForm.php
    * Editing keeps the short path working and the target's search
      filters; the form opens without PHP warnings; existing pages are
      refused; field labels.
* tests/src/Kernel/ShortenedLinkValidationTest.php
  * src/Plugin/Validation/Constraint/ShortenedLinkConstraint.php
  * src/Plugin/Validation/Constraint/ShortenedLinkConstraintValidator.php
    * Short path must be one segment, unused and not an existing page.
  * src/Entity/Shortenerredirect.php (preSave removes 'internal:')
  * hel_tpm_url_shortener.post_update.php (normalize_short_paths)
  * hel_tpm_url_shortener.permissions.yml (restricted admin permission)
* tests/src/Kernel/GarbageCollectorTest.php
  * src/GarbageCollector.php
    * Collects links unused for a year, queues them in batches of 50.
  * src/Plugin/QueueWorker/GarbageQueueWorker.php
    * Deletes queued links, skips missing ones.
  * hel_tpm_url_shortener.module (cron runs collection once a day)
* tests/src/Kernel/SearchFormAlterTest.php
  * hel_tpm_url_shortener.module (form_alter)
    * Copy link button only for logged-in users, varies by login state.
  * hel_tpm_url_shortener.libraries.yml (views library dependency)
* tests/src/Kernel/ShortenerredirectAdminAccessTest.php
  * src/Entity/Shortenerredirect.php (admin_permission, admin routes)
    * Collection, add, view, edit and delete need the
      "access shortenerredirect overview" permission; others are denied.
* tests/src/Kernel/ShortenerredirectListBuilderTest.php
  * src/ShortenerredirectListBuilder.php
    * The collection page lists every short link with its ID linking to
      the link, short path, target page, created and updated dates, edit and delete operations
      that return to the list, and the total count.
* tests/src/Nightwatch/Tests/copyLinkTest.js
  (`lando nightwatch --tag hel_tpm_url_shortener`)
  * js/url_shortener.js, js/url_shortener_views.js
    * One click sends one POST with the current search, also after a
      re-attach; the copied short link opens that search; when copying
      fails the link is shown and focus moves between the copy and hide
      buttons.
  * Test page: tests/modules/hel_tpm_url_shortener_js_test
* tests/src/Kernel/SequenceShortUrlService.php
  * Test helper that returns preset codes, used to force code clashes.
### Needs tests
* Not in use, not tested:
  * src/Plugin/Block/ShortenUrlLinkBlock.php (block is not placed)
  * src/Form/SettingsForm.php (base_url is not read anywhere)
  * src/Plugin/rest/resource/UrlShortenerRestResource.php (not enabled)
## hel_tpm_user_expiry
Provides logic for user expiration
### Tests written
### Needs tests
* Test that user expiration works as designed.
## views_exposed_embed
Embeds a view with preset and optionally exposed filters via an entity field.
### Tests written
* tests/src/Kernel/ExposedEmbedDisplayTest.php
  * src/Plugin/views/display/ExposedEmbed.php (input sanitizing, presets,
    arguments can't override fixed filters, malformed arguments, access)
* tests/src/Kernel/ViewsExposedEmbedFieldFormatterTest.php
  * src/Plugin/Field/FieldFormatter/ViewsExposedEmbedFieldDefaultFormatter.php
* tests/src/Kernel/ViewsExposedEmbedFieldWidgetTest.php
  * src/Plugin/Field/FieldWidget/ViewsExposedEmbedFieldWidget.php
* tests/src/Kernel/ViewsExposedEmbedFieldItemTest.php
  * src/Plugin/Field/FieldType/ViewsExposedEmbedFieldItem.php
  * src/Plugin/Field/FieldType/ViewsExposedEmbedFieldItemList.php
### Needs tests
* Browser test for the AJAX exposed form and infinite scroll pager.
## service_manual_workflow
Provides alterations and features for workflow module.
### Tests written
### Needs tests
* src/Access/ServiceOutdatedAccess.php
* src/Event/ServiceModerationEvent.php
* src/EventSubscriber/ServiceStateChangedNotificationSubscriber.php
* src/Form/ServicePopupConfirmSettingsForm.php
* src/Form/ServicePopupConfirmSettingsForm.php
* src/ContentGroupService.php
* src/ServiceNotificationTrait.php
* service_manual_workflow.module
  * Assess what needs to be tested.
