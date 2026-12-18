<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_general\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that usernames are generated from the email address.
 *
 * @see hel_tpm_general_user_presave()
 */
#[Group('hel_tpm_general')]
#[RunTestsInSeparateProcesses]
final class UsernameGenerationTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'filter',
    'text',
    'options',
    'entity',
    'flexible_permissions',
    'group',
    'inline_entity_form',
    'ief_table_view_mode',
    // Required by the hel_tpm_general.purge.queue.txbufferunique decorator.
    'purge',
    'hel_tpm_general',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installSchema('user', ['users_data']);
  }

  /**
   * Tests the username rules.
   */
  public function testUsernameGeneration(): void {
    $admin = $this->createAccount('admin', 'someone@example.com', 1);
    $this->assertSame('1', (string) $admin->id());
    $this->assertSame('admin', $admin->getAccountName());
    $admin->setUsername('superuser')->save();
    $this->assertSame('superuser', $admin->getAccountName());

    // The name is the part of the email address before "@".
    $account = $this->createAccount('typed-name', 'new-user@example.com');
    $this->assertSame('new-user', $account->getAccountName());

    // Taken names are suffixed with a number starting from 0.
    $account2 = $this->createAccount('typed-name-2', 'new-user@example.org');
    $this->assertSame('new-user-0', $account2->getAccountName());
    $account3 = $this->createAccount('typed-name-3', 'new-user@example.net');
    $this->assertSame('new-user-1', $account3->getAccountName());

    // The account's own name does not count as taken.
    $account->save();
    $this->assertSame('new-user', $account->getAccountName());
    $account2->save();
    $this->assertSame('new-user-0', $account2->getAccountName());

    // A manually changed name is replaced with the generated one.
    $account->setUsername('changed')->save();
    $this->assertSame('new-user', $account->getAccountName());

    // A new email address generates a new name.
    $account->setEmail('another-user@example.com')->save();
    $this->assertSame('another-user', $account->getAccountName());

    // The name is kept when there is no email address.
    $no_mail = $this->createAccount('no-mail', NULL);
    $this->assertSame('no-mail', $no_mail->getAccountName());
  }

  /**
   * Creates and saves an account.
   *
   * @param string $name
   *   The username given before saving.
   * @param string|null $mail
   *   The email address.
   * @param int|null $uid
   *   The user ID, or NULL to use the next free ID.
   *
   * @return \Drupal\user\UserInterface
   *   The saved account.
   */
  private function createAccount(string $name, ?string $mail, ?int $uid = NULL): UserInterface {
    $values = [
      'name' => $name,
      'mail' => $mail,
      'status' => 1,
    ];
    if ($uid !== NULL) {
      $values['uid'] = $uid;
    }
    $account = User::create($values);
    $account->save();
    return $account;
  }

}
