<?php

declare(strict_types=1);

namespace Drupal\Tests\hel_tpm_general\Functional;

use Drupal\Tests\BrowserTestBase;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the user forms work with usernames generated from email.
 *
 * The username rules themselves are tested in UsernameGenerationTest.
 *
 * @see \Drupal\Tests\hel_tpm_general\Kernel\UsernameGenerationTest
 */
#[Group('hel_tpm_general')]
#[RunTestsInSeparateProcesses]
final class UsernameGenerateTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'hel_tpm_general',
    'group',
    'purge',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests creating and editing accounts from the administration pages.
   */
  public function testUsernameGenerationInForms(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer users']));
    $assert_session = $this->assertSession();

    // The username cannot be entered, it is generated from the email address.
    $this->drupalGet('admin/people/create');
    $assert_session->elementAttributeContains('css', 'input[name="name"]', 'type', 'hidden');

    $name = $this->randomMachineName();
    $account = $this->createAccountFromForm($name . '@example.com');
    $this->assertSame($name, $account->getAccountName());

    // Another email address with the same local part gets a taken
    // username, so a number is added to it.
    $account2 = $this->createAccountFromForm($name . '@example.org');
    $this->assertSame($name . '-0', $account2->getAccountName());

    // Saving the edit form keeps the name and changing the email address
    // generates a new name.
    $this->drupalGet('user/' . $account2->id() . '/edit');
    $assert_session->elementExists('css', 'input[name="name"][disabled]');
    $this->submitForm([], 'Save');
    $assert_session->pageTextContains('The changes have been saved.');
    $this->assertSame($name . '-0', $this->reloadAccount($account2)->getAccountName());

    $new_name = $this->randomMachineName();
    $this->submitForm(['mail' => $new_name . '@example.com'], 'Save');
    $assert_session->pageTextContains('The changes have been saved.');
    $this->assertSame($new_name, $this->reloadAccount($account2)->getAccountName());
  }

  /**
   * Creates an account with the administration form.
   *
   * @param string $mailAddress
   *   The email address.
   *
   * @return \Drupal\user\UserInterface
   *   The created account.
   */
  private function createAccountFromForm(string $mailAddress): UserInterface {
    $pass = $this->randomMachineName();
    $this->drupalGet('admin/people/create');
    $this->submitForm([
      'mail' => $mailAddress,
      'pass[pass1]' => $pass,
      'pass[pass2]' => $pass,
      'notify' => FALSE,
    ], 'Create new account');

    // The hidden random name must not cause validation errors.
    $this->assertSession()->pageTextContains('Created a new user account for');
    $this->assertSession()->pageTextNotContains('The username contains');
    $this->assertSession()->pageTextNotContains('is already taken');

    $accounts = $this->container->get('entity_type.manager')
      ->getStorage('user')
      ->loadByProperties(['mail' => $mailAddress]);
    $this->assertCount(1, $accounts);
    return reset($accounts);
  }

  /**
   * Loads the account again from the database.
   */
  private function reloadAccount(UserInterface $account): UserInterface {
    $storage = $this->container->get('entity_type.manager')->getStorage('user');
    $storage->resetCache([$account->id()]);
    return $storage->load($account->id());
  }

}
