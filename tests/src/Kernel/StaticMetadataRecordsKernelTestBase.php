<?php

namespace Drupal\Tests\static_metadata_records\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;

/**
 * Shared setup for the Static Metadata Records kernel tests.
 *
 * Provides a Repository Item (islandora_object) and a Basic page (page)
 * content type, the module's default settings, the processing queue and
 * the dblog table, so tests can check what the module logged.
 */
abstract class StaticMetadataRecordsKernelTestBase extends KernelTestBase {

  /**
   * The queue the module fills.
   */
  const QUEUE = 'static_metadata_records_queue';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'text',
    'filter',
    'dblog',
    'static_metadata_records',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig([
      'field',
      'node',
      'filter',
      'static_metadata_records',
    ]);

    NodeType::create([
      'type' => 'islandora_object',
      'name' => 'Repository Item',
    ])->save();
    NodeType::create([
      'type' => 'page',
      'name' => 'Basic page',
    ])->save();

    $this->container->get('queue')->get(self::QUEUE)->createQueue();
  }

  /**
   * Adds a field to a content type.
   *
   * @param string $field_name
   *   The field machine name.
   * @param string $type
   *   The field type.
   * @param string $bundle
   *   The content type.
   * @param array $storage_settings
   *   Field storage settings.
   */
  protected function addField(string $field_name, string $type = 'string_long', string $bundle = 'islandora_object', array $storage_settings = []): void {
    if (!FieldStorageConfig::loadByName('node', $field_name)) {
      FieldStorageConfig::create([
        'field_name' => $field_name,
        'entity_type' => 'node',
        'type' => $type,
        'settings' => $storage_settings,
      ])->save();
    }
    FieldConfig::create([
      'field_name' => $field_name,
      'entity_type' => 'node',
      'bundle' => $bundle,
      'label' => $field_name,
    ])->save();
  }

  /**
   * Creates an active user with a fixed ID.
   *
   * @param int $uid
   *   The user ID.
   * @param bool $active
   *   FALSE to create a blocked user.
   *
   * @return \Drupal\user\UserInterface
   *   The saved user.
   */
  protected function createUserWithId(int $uid, bool $active = TRUE): UserInterface {
    $user = User::create([
      'uid' => $uid,
      'name' => 'user' . $uid,
      'mail' => 'user' . $uid . '@example.com',
      'status' => $active ? 1 : 0,
    ]);
    $user->save();
    return $user;
  }

  /**
   * Returns the data of every item in the module's queue.
   *
   * @return object[]
   *   The queued items' data, oldest first.
   */
  protected function getQueuedData(): array {
    $database = $this->container->get('database');
    // The database queue creates its table on the first item.
    if (!$database->schema()->tableExists('queue')) {
      return [];
    }
    $items = $database
      ->select('queue', 'q')
      ->fields('q', ['data'])
      ->condition('name', self::QUEUE)
      ->orderBy('item_id')
      ->execute()
      ->fetchCol();
    return array_map('unserialize', $items);
  }

  /**
   * Returns the messages the module logged, oldest first.
   *
   * @return string[]
   *   The log messages of the static_metadata_records channel.
   */
  protected function getLogMessages(): array {
    return $this->container->get('database')
      ->select('watchdog', 'w')
      ->fields('w', ['message'])
      ->condition('type', 'static_metadata_records')
      ->orderBy('wid')
      ->execute()
      ->fetchCol();
  }

  /**
   * Asserts the module logged a message containing a string.
   *
   * @param string $needle
   *   The text to look for.
   */
  protected function assertLogged(string $needle): void {
    $messages = $this->getLogMessages();
    foreach ($messages as $message) {
      if (str_contains($message, $needle)) {
        $this->addToAssertionCount(1);
        return;
      }
    }
    $this->fail(sprintf("No log message contains '%s'. Logged:\n%s", $needle, implode("\n", $messages)));
  }

}
