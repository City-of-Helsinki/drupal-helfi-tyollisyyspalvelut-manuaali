<?php

declare(strict_types=1);

namespace Drupal\hel_tpm_general\Drush\Commands\sql;

use Consolidation\AnnotatedCommand\CommandData;
use Consolidation\AnnotatedCommand\Hooks\HookManager;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Sql\SqlEntityStorageInterface;
use Drupal\symfony_mailer_log\EmailRedactor;
use Drupal\symfony_mailer_log\RedactionMode;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\Console\Input\InputInterface;

/**
 * Sanitizes the recipients and bodies of Symfony Mailer log entries.
 *
 * The to, cc and bcc fields of the symfony_mailer_log entity are multi-value
 * base fields stored in dedicated tables. Every address is replaced with
 * mail+ENTITY_ID-DELTA@example.com.
 *
 * The HTML and text bodies contain user names, email addresses and links, so
 * every non-empty body is replaced with the module's own redaction placeholder
 * and the entry is marked as fully redacted.
 */
final class SymfonyMailerLogSanitizeCommands extends DrushCommands {

  /**
   * The entity type ID of the mailer log.
   */
  public const ENTITY_TYPE_ID = 'symfony_mailer_log';

  /**
   * The recipient fields to sanitize.
   */
  public const FIELDS = ['to', 'cc', 'bcc'];

  /**
   * The body fields to sanitize.
   */
  public const BODY_FIELDS = ['html_body', 'text_body'];

  /**
   * Constructs a SymfonyMailerLogSanitizeCommands object.
   */
  public function __construct(
    protected Connection $database,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected EntityFieldManagerInterface $entityFieldManager,
  ) {
    parent::__construct();
  }

  /**
   * Sanitizes the mailer log recipient addresses.
   */
  #[CLI\Hook(type: HookManager::POST_COMMAND_HOOK, target: 'sql-sanitize')]
  public function sanitize(mixed $result, CommandData $commandData): void {
    if (!$this->entityTypeManager->hasDefinition(self::ENTITY_TYPE_ID)) {
      return;
    }
    $this->sanitizeRecipients();
    $this->logger()?->success(dt('Symfony Mailer log recipients (to, cc, bcc) sanitized.'));
    $this->sanitizeBodies();
    $this->logger()?->success(dt('Symfony Mailer log email bodies sanitized.'));
  }

  /**
   * Replaces the to, cc and bcc addresses of all mailer log entries.
   */
  public function sanitizeRecipients(): void {
    $storage = $this->entityTypeManager->getStorage(self::ENTITY_TYPE_ID);
    if (!$storage instanceof SqlEntityStorageInterface) {
      return;
    }
    /** @var \Drupal\Core\Entity\Sql\DefaultTableMapping $table_mapping */
    $table_mapping = $storage->getTableMapping();
    $definitions = $this->entityFieldManager->getFieldStorageDefinitions(self::ENTITY_TYPE_ID);

    foreach (self::FIELDS as $field_name) {
      if (!isset($definitions[$field_name])) {
        continue;
      }
      $definition = $definitions[$field_name];
      $table = $table_mapping->getDedicatedDataTableName($definition);
      if (!$this->database->schema()->tableExists($table)) {
        continue;
      }
      $column = $table_mapping->getFieldColumnName($definition, 'value');
      // CONCAT() is available on every core database driver (SQLite registers
      // it as a custom function).
      $this->database->update($table)
        ->expression($column, "CONCAT('mail+', entity_id, '-', delta, '@example.com')")
        ->execute();
    }

    $storage->resetCache();
  }

  /**
   * Replaces the HTML and text bodies of all mailer log entries.
   *
   * Empty bodies are left empty, as the module itself does when it redacts a
   * body, so the placeholder never claims that content was removed.
   */
  public function sanitizeBodies(): void {
    $storage = $this->entityTypeManager->getStorage(self::ENTITY_TYPE_ID);
    if (!$storage instanceof SqlEntityStorageInterface) {
      return;
    }
    /** @var \Drupal\Core\Entity\Sql\DefaultTableMapping $table_mapping */
    $table_mapping = $storage->getTableMapping();
    $definitions = $this->entityFieldManager->getFieldStorageDefinitions(self::ENTITY_TYPE_ID);
    $body_columns = [];

    foreach (self::BODY_FIELDS as $field_name) {
      if (!isset($definitions[$field_name])) {
        continue;
      }
      $table = $table_mapping->getFieldTableName($field_name);
      $column = $table_mapping->getFieldColumnName($definitions[$field_name], 'value');
      $body_columns[$table][] = $column;
      $this->database->update($table)
        ->fields([$column => EmailRedactor::BODY_PLACEHOLDER])
        ->isNotNull($column)
        ->condition($column, '', '<>')
        ->execute();
    }

    // Mark every entry with a redacted body as fully redacted, so the log
    // shows that its content was removed.
    if (isset($definitions['redaction'])) {
      $table = $table_mapping->getFieldTableName('redaction');
      $column = $table_mapping->getFieldColumnName($definitions['redaction'], 'value');
      $query = $this->database->update($table)
        ->fields([$column => RedactionMode::Full->value]);
      $redacted = $query->orConditionGroup();
      foreach ($body_columns[$table] ?? [] as $body_column) {
        $redacted->condition($body_column, EmailRedactor::BODY_PLACEHOLDER);
      }
      if ($redacted->count()) {
        $query->condition($redacted)->execute();
      }
    }

    $storage->resetCache();
  }

  /**
   * Adds the confirmation message for the sanitize operation.
   */
  #[CLI\Hook(type: HookManager::ON_EVENT, target: 'sql-sanitize-confirms')]
  public function messages(array &$messages, InputInterface $input): void {
    if ($this->entityTypeManager->hasDefinition(self::ENTITY_TYPE_ID)) {
      $messages[] = dt('Sanitize Symfony Mailer log recipients (to, cc, bcc).');
      $messages[] = dt('Sanitize Symfony Mailer log email bodies (HTML and text).');
    }
  }

}
