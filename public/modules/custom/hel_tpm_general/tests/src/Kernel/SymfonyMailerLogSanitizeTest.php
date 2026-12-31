<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_general\Kernel;

use Drupal\hel_tpm_general\Drush\Commands\sql\SymfonyMailerLogSanitizeCommands;
use Drupal\KernelTests\KernelTestBase;
use Drupal\symfony_mailer_log\EmailRedactor;
use Drupal\symfony_mailer_log\Entity\SymfonyMailerLog;
use Drupal\symfony_mailer_log\RedactionMode;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Symfony Mailer log recipient sanitizer.
 */
#[Group('hel_tpm_general')]
#[RunTestsInSeparateProcesses]
class SymfonyMailerLogSanitizeTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'options',
    'symfony_mailer_log',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('symfony_mailer_log');
  }

  /**
   * Tests that to, cc and bcc are sanitized and other fields are kept.
   */
  public function testSanitizeRecipients(): void {
    $log = SymfonyMailerLog::create([
      'type' => 'test',
      'subject' => 'Hello',
      'from' => ['sender@hel.fi'],
      'to' => ['first@hel.fi', 'second@hel.fi'],
      'cc' => ['copy@hel.fi'],
      'bcc' => ['hidden@hel.fi'],
    ]);
    $log->save();
    $id = $log->id();

    $sanitizer = new SymfonyMailerLogSanitizeCommands(
      $this->container->get('database'),
      $this->container->get('entity_type.manager'),
      $this->container->get('entity_field.manager'),
    );
    $sanitizer->sanitizeRecipients();

    $log = SymfonyMailerLog::load($id);
    $this->assertSame(
      ["mail+$id-0@example.com", "mail+$id-1@example.com"],
      array_column($log->get('to')->getValue(), 'value'),
    );
    $this->assertSame(["mail+$id-0@example.com"], array_column($log->get('cc')->getValue(), 'value'));
    $this->assertSame(["mail+$id-0@example.com"], array_column($log->get('bcc')->getValue(), 'value'));
    $this->assertSame(['sender@hel.fi'], array_column($log->get('from')->getValue(), 'value'));
    $this->assertSame('Hello', $log->getSubject());
  }

  /**
   * Tests that non-empty bodies are redacted and empty ones are kept empty.
   */
  public function testSanitizeBodies(): void {
    $with_bodies = SymfonyMailerLog::create([
      'type' => 'test',
      'html_body' => '<p>Hi Matti Meikäläinen (matti@example.com)</p>',
      'text_body' => 'Hi Matti Meikäläinen (matti@example.com)',
    ]);
    $with_bodies->save();
    $html_only = SymfonyMailerLog::create([
      'type' => 'test',
      'html_body' => '<p>Hi Maija</p>',
    ]);
    $html_only->save();
    $without_bodies = SymfonyMailerLog::create(['type' => 'test']);
    $without_bodies->save();

    $this->assertSame(RedactionMode::None, $with_bodies->getRedaction());

    $sanitizer = new SymfonyMailerLogSanitizeCommands(
      $this->container->get('database'),
      $this->container->get('entity_type.manager'),
      $this->container->get('entity_field.manager'),
    );
    $sanitizer->sanitizeBodies();

    $log = SymfonyMailerLog::load($with_bodies->id());
    $this->assertSame(EmailRedactor::BODY_PLACEHOLDER, $log->getHtmlBody());
    $this->assertSame(EmailRedactor::BODY_PLACEHOLDER, $log->getTextBody());
    $this->assertSame(RedactionMode::Full, $log->getRedaction());

    $log = SymfonyMailerLog::load($html_only->id());
    $this->assertSame(EmailRedactor::BODY_PLACEHOLDER, $log->getHtmlBody());
    $this->assertEmpty($log->getTextBody());
    $this->assertSame(RedactionMode::Full, $log->getRedaction());

    $log = SymfonyMailerLog::load($without_bodies->id());
    $this->assertEmpty($log->getHtmlBody());
    $this->assertEmpty($log->getTextBody());
    $this->assertSame(RedactionMode::None, $log->getRedaction());
  }

}
